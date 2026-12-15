<?php
namespace App\Http\Controllers\Api\Employee\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Support\OrderNotificationService;
use App\Support\OrderTransitionPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminController extends Controller
{
    public function overview(Request $request)
    {
        $organization = $request->attributes->get('employee_organization');
        $timezone = $organization->orderSettings?->timezoneName() ?? 'Asia/Krasnoyarsk';
        $localStart = now($timezone)->startOfDay();
        $start = $localStart->copy()->utc();
        $end = $localStart->copy()->addDay()->utc();
        $orders = $organization->orders();
        $current = (clone $orders)->whereIn('status', [Order::STATUS_NEW, Order::STATUS_CONFIRMED, Order::STATUS_PREPARING, Order::STATUS_READY, Order::STATUS_HANDED_TO_COURIER, Order::STATUS_IN_TRANSIT]);
        $stats = [
            'orders_today' => (clone $orders)->where('created_at', '>=', $start)->where('created_at', '<', $end)->count(),
            'new_orders' => (clone $current)->where('status', Order::STATUS_NEW)->count(),
            'kitchen_orders' => (clone $current)->whereIn('status', [Order::STATUS_CONFIRMED, Order::STATUS_PREPARING])->count(),
            'ready_orders' => (clone $current)->where('status', Order::STATUS_READY)->count(),
            'delivery_orders' => (clone $current)->whereIn('status', [Order::STATUS_HANDED_TO_COURIER, Order::STATUS_IN_TRANSIT])->count(),
            'completed_today' => (clone $orders)->where('status', Order::STATUS_COMPLETED)->where('completed_at', '>=', $start)->where('completed_at', '<', $end)->count(),
            'cancelled_today' => (clone $orders)->where('status', Order::STATUS_CANCELLED)->where('cancelled_at', '>=', $start)->where('cancelled_at', '<', $end)->count(),
        ];
        $paidToday = DB::table('payments')->join('orders', 'orders.id', '=', 'payments.order_id')->where('orders.organization_id', $organization->id)
            ->where('payments.status', Order::PAYMENT_SUCCEEDED)->whereNotNull('payments.paid_at')->where('payments.paid_at', '>=', $start)->where('payments.paid_at', '<', $end)->sum('payments.amount');
        return response()->json(['organization' => ['id' => $organization->id, 'name' => $organization->name], 'stats' => $stats, 'paid_today' => $paidToday]);
    }

    public function team(Request $request)
    {
        $organization = $request->attributes->get('employee_organization');
        $memberships = $organization->employeeMemberships()->with('employee:id,name,phone,last_seen_at')
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'pending' THEN 1 WHEN 'blocked' THEN 2 ELSE 3 END")
            ->orderBy('id')->get();
        return response()->json(['data' => $memberships->map(fn ($m) => [
            'id' => $m->id, 'employee_id' => $m->employee_id, 'name' => $m->employee?->name,
            'phone' => $m->employee?->phone, 'role' => $m->role, 'status' => $m->status,
            'last_seen_at' => $m->employee?->last_seen_at,
        ])->values()]);
    }

    public function orders(Request $request)
    {
        $organization = $request->attributes->get('employee_organization');
        $filters = $request->validate([
            'status' => ['nullable', 'in:new,awaiting_payment,confirmed,preparing,ready,handed_to_courier,in_transit,issued,served,delivered,completed,cancelled'],
            'payment_status' => ['nullable', 'in:pending,succeeded,failed,cancelled,refunded'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $query = $organization->orders()->with(['items', 'assignments.employee:id,name'])
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['payment_status'] ?? null, fn ($q, $v) => $q->where('payment_status', $v))
            ->when($filters['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('order_number', 'like', "%{$v}%")->orWhere('customer_name', 'like', "%{$v}%")->orWhere('customer_phone', 'like', "%{$v}%")));
        return response()->json(['data' => $query->latest()->paginate(25)->withQueryString()]);
    }

    public function updateOrderStatus(Request $request, int $organization, int $order)
    {
        $data = $request->validate([
            'status' => ['required', 'in:served,completed,cancelled'],
        ]);
        $employee = $request->user();
        $updated = DB::transaction(function () use ($request, $organization, $order, $data, $employee) {
            $org = $request->attributes->get('employee_organization');
            $locked = Order::query()->where('organization_id', $org->id)
                ->whereKey($order)->lockForUpdate()->firstOrFail();
            $from = $locked->status;
            $to = $data['status'];
            $error = OrderTransitionPolicy::managerError(
                $from,
                $to,
                $locked->fulfillment_type,
                $locked->payment_status
            );
            if ($error) {
                throw ValidationException::withMessages(['status' => $error]);
            }

            $changes = ['status' => $to];
            if ($to === Order::STATUS_COMPLETED) {
                $changes['completed_at'] = now();
            }
            if ($to === Order::STATUS_CANCELLED) {
                $changes['cancelled_at'] = now();
                $changes['payment_status'] = Order::PAYMENT_CANCELLED;
                $locked->payments()->where('status', Order::PAYMENT_PENDING)
                    ->update(['status' => Order::PAYMENT_CANCELLED]);
            }
            $locked->update($changes);

            if (in_array($to, [
                Order::STATUS_CANCELLED,
                Order::STATUS_ISSUED,
                Order::STATUS_SERVED,
                Order::STATUS_COMPLETED,
            ], true)) {
                $locked->assignments()->whereNull('unassigned_at')
                    ->update(['unassigned_at' => now()]);
            }

            $locked->statusHistory()->create([
                'from_status' => $from,
                'to_status' => $to,
                'actor_type' => 'employee',
                'actor_id' => $employee->id,
                'comment' => 'Действие выполнено администратором организации через мобильное приложение.',
                'created_at' => now(),
            ]);
            app(OrderNotificationService::class)->notifyCustomerAboutStatusChange($locked, $to);

            return $locked->fresh(['items', 'assignments.employee:id,name']);
        }, 3);

        return response()->json([
            'message' => 'Статус заказа обновлён.',
            'data' => $updated,
        ]);
    }

    public function receiveOrderPayment(Request $request, int $organization, int $order)
    {
        $employee = $request->user();
        DB::transaction(function () use ($request, $organization, $order, $employee) {
            $org = $request->attributes->get('employee_organization');
            $locked = Order::query()->where('organization_id', $org->id)
                ->whereKey($order)->lockForUpdate()->firstOrFail();

            if (
                $locked->status === Order::STATUS_CANCELLED ||
                in_array($locked->payment_method, [Order::PAYMENT_ONLINE, Order::PAYMENT_GUEST_ACCOUNT], true)
            ) {
                throw ValidationException::withMessages([
                    'payment' => 'Для этого заказа нельзя подтвердить оплату вручную.',
                ]);
            }
            if ($locked->payment_status === Order::PAYMENT_SUCCEEDED) {
                return;
            }
            if ($locked->payment_status !== Order::PAYMENT_PENDING) {
                throw ValidationException::withMessages([
                    'payment' => 'Оплата уже находится в конечном состоянии.',
                ]);
            }

            $requiredStatus = match ($locked->fulfillment_type) {
                Order::FULFILLMENT_DELIVERY => Order::STATUS_DELIVERED,
                Order::FULFILLMENT_PICKUP => Order::STATUS_ISSUED,
                Order::FULFILLMENT_DINE_IN => Order::STATUS_SERVED,
                default => null,
            };
            if ($locked->status !== $requiredStatus) {
                throw ValidationException::withMessages([
                    'payment' => 'Подтвердить оплату можно только после фактической передачи заказа клиенту.',
                ]);
            }

            $payments = $locked->payments()->where('status', Order::PAYMENT_PENDING)
                ->lockForUpdate()->get();
            if ($payments->isEmpty()) {
                throw ValidationException::withMessages([
                    'payment' => 'Не найдена ожидающая оплаты попытка платежа.',
                ]);
            }

            $paidAt = now();
            foreach ($payments as $payment) {
                $metadata = $payment->metadata ?? [];
                $metadata['received_by_employee_id'] = $employee->id;
                $metadata['received_by_role'] = 'admin';
                $metadata['received_at'] = $paidAt->toIso8601String();
                $payment->update([
                    'status' => Order::PAYMENT_SUCCEEDED,
                    'paid_at' => $paidAt,
                    'metadata' => $metadata,
                ]);
            }
            $locked->update(['payment_status' => Order::PAYMENT_SUCCEEDED]);
        }, 3);

        return response()->json(['message' => 'Получение оплаты подтверждено.']);
    }

}
