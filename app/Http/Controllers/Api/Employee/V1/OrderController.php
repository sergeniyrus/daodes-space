<?php
namespace App\Http\Controllers\Api\Employee\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Support\OrderNotificationService;
use App\Support\OrderTransitionPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $employee = $request->user();
        $membership = $request->attributes->get('employee_membership');
        $statuses = $membership->role === 'cook'
            ? [Order::STATUS_NEW, Order::STATUS_CONFIRMED, Order::STATUS_PREPARING, Order::STATUS_READY]
            : [Order::STATUS_READY, Order::STATUS_HANDED_TO_COURIER, Order::STATUS_IN_TRANSIT, Order::STATUS_DELIVERED];
        $query = Order::query()->where('organization_id', $membership->organization_id)->whereIn('status', $statuses)
            ->with(['items', 'assignments.employee:id,name']);
        if ($membership->role === 'courier') {
            $query->where('fulfillment_type', Order::FULFILLMENT_DELIVERY)->where(function ($q) use ($employee) {
                $q->whereHas('assignments', fn ($a) => $a->where('employee_id', $employee->id)->where('role', 'courier')->whereNull('unassigned_at'))
                    ->orWhere(fn ($a) => $a->where('status', Order::STATUS_READY)->whereDoesntHave('assignments', fn ($b) => $b->where('role', 'courier')->whereNull('unassigned_at')));
            });
        }
        return response()->json(['data' => $query->latest()->paginate(30), 'role' => $membership->role]);
    }

    public function show(Request $request, int $organization, int $order)
    {
        $employee = $request->user();
        $membership = $request->attributes->get('employee_membership');
        $query = Order::query()->where('organization_id', $organization)->whereKey($order);
        if ($membership->role === 'courier') {
            $query->where('fulfillment_type', Order::FULFILLMENT_DELIVERY)->where(function ($q) use ($employee) {
                $q->whereHas('assignments', fn ($a) => $a->where('employee_id', $employee->id)->where('role', 'courier')->whereNull('unassigned_at'))
                    ->orWhere(fn ($a) => $a->where('status', Order::STATUS_READY)->whereDoesntHave('assignments', fn ($b) => $b->where('role', 'courier')->whereNull('unassigned_at')));
            });
        } elseif ($membership->role !== 'cook') abort(403);
        return response()->json(['data' => $query->with(['items', 'assignments.employee:id,name', 'statusHistory', 'payments'])->firstOrFail()]);
    }

    public function claim(Request $request, int $organization, int $order)
    {
        $employee = $request->user();
        abort_unless($request->attributes->get('employee_membership')->role === 'courier', 403);
        $claimed = DB::transaction(function () use ($employee, $organization, $order) {
            $locked = Order::query()->where('organization_id', $organization)->whereKey($order)->lockForUpdate()->firstOrFail();
            if ($locked->fulfillment_type !== Order::FULFILLMENT_DELIVERY || $locked->status !== Order::STATUS_READY)
                throw ValidationException::withMessages(['order' => 'Забрать можно только готовый заказ с доставкой.']);
            if ($locked->assignments()->where('role', 'courier')->whereNull('unassigned_at')->exists())
                throw ValidationException::withMessages(['order' => 'Этот заказ уже забрал другой курьер.']);
            $locked->assignments()->create(['employee_id' => $employee->id, 'role' => 'courier', 'assigned_by_user_id' => null, 'assigned_at' => now()]);
            $from = $locked->status;
            $locked->update(['status' => Order::STATUS_HANDED_TO_COURIER]);
            $locked->statusHistory()->create(['from_status' => $from, 'to_status' => Order::STATUS_HANDED_TO_COURIER, 'actor_type' => 'employee', 'actor_id' => $employee->id, 'comment' => 'Курьер самостоятельно забрал готовый заказ из общей очереди.', 'created_at' => now()]);
            app(OrderNotificationService::class)->notifyCustomerAboutStatusChange($locked, Order::STATUS_HANDED_TO_COURIER);
            return $locked->fresh(['items', 'assignments']);
        }, 3);
        return response()->json(['message' => 'Заказ закреплён за вами.', 'data' => $claimed]);
    }

    public function updateStatus(Request $request, int $organization, int $order)
    {
        $data = $request->validate(['status' => ['required', 'in:preparing,ready,in_transit,delivered,completed']]);
        $employee = $request->user();
        $membership = $request->attributes->get('employee_membership');
        $updated = DB::transaction(function () use ($organization, $order, $data, $employee, $membership) {
            $locked = Order::query()->where('organization_id', $organization)->whereKey($order)->lockForUpdate()->firstOrFail();
            if ($membership->role === 'courier') {
                $assignment = $locked->assignments()->where('employee_id', $employee->id)->where('role', 'courier')->whereNull('unassigned_at')->lockForUpdate()->first();
                abort_unless($assignment, 403);
            } elseif ($membership->role !== 'cook') abort(403);
            $from = $locked->status;
            $to = $data['status'];
            $error = OrderTransitionPolicy::employeeError($membership->role, $from, $to, $locked->fulfillment_type, false, $locked->payment_status);
            if ($error) throw ValidationException::withMessages(['status' => $error]);
            $changes = ['status' => $to];
            if ($to === Order::STATUS_PREPARING && $from === Order::STATUS_NEW) $changes['confirmed_at'] = now();
            if ($to === Order::STATUS_READY) $changes['ready_at'] = now();
            if ($to === Order::STATUS_COMPLETED) $changes['completed_at'] = now();
            $locked->update($changes);
            if ($to === Order::STATUS_COMPLETED && $membership->role === 'courier')
                $locked->assignments()->where('employee_id', $employee->id)->where('role', 'courier')->whereNull('unassigned_at')->update(['unassigned_at' => now()]);
            $locked->statusHistory()->create(['from_status' => $from, 'to_status' => $to, 'actor_type' => 'employee', 'actor_id' => $employee->id, 'comment' => $this->statusComment($to), 'created_at' => now()]);
            app(OrderNotificationService::class)->notifyCustomerAboutStatusChange($locked, $to);
            return $locked->fresh(['items', 'assignments']);
        }, 3);
        return response()->json(['message' => 'Статус заказа обновлён.', 'data' => $updated]);
    }

    public function receivePayment(Request $request, int $organization, int $order)
    {
        $employee = $request->user();
        abort_unless($request->attributes->get('employee_membership')->role === 'courier', 403);
        DB::transaction(function () use ($organization, $order, $employee) {
            $locked = Order::query()->where('organization_id', $organization)->whereKey($order)->lockForUpdate()->firstOrFail();
            $assignment = $locked->assignments()->where('employee_id', $employee->id)->where('role', 'courier')->whereNull('unassigned_at')->lockForUpdate()->first();
            abort_unless($assignment, 403);
            if ($locked->fulfillment_type !== Order::FULFILLMENT_DELIVERY || $locked->status !== Order::STATUS_DELIVERED)
                throw ValidationException::withMessages(['payment' => 'Подтвердить оплату можно только после вручения заказа.']);
            if (!in_array($locked->payment_method, [Order::PAYMENT_CASH_ON_RECEIPT, Order::PAYMENT_CARD_ON_RECEIPT], true))
                throw ValidationException::withMessages(['payment' => 'Курьер может подтвердить только оплату при получении.']);
            if ($locked->payment_status === Order::PAYMENT_SUCCEEDED) return;
            if ($locked->payment_status !== Order::PAYMENT_PENDING)
                throw ValidationException::withMessages(['payment' => 'Оплата уже находится в конечном состоянии.']);
            $payments = $locked->payments()->where('status', Order::PAYMENT_PENDING)->lockForUpdate()->get();
            if ($payments->isEmpty()) throw ValidationException::withMessages(['payment' => 'Не найдена ожидающая попытка платежа.']);
            $paidAt = now();
            foreach ($payments as $payment) {
                $metadata = $payment->metadata ?? [];
                $metadata['received_by_employee_id'] = $employee->id;
                $metadata['received_by_role'] = 'courier';
                $metadata['received_at'] = $paidAt->toIso8601String();
                $payment->update(['status' => Order::PAYMENT_SUCCEEDED, 'paid_at' => $paidAt, 'metadata' => $metadata]);
            }
            $locked->update(['payment_status' => Order::PAYMENT_SUCCEEDED]);
        }, 3);
        return response()->json(['message' => 'Получение оплаты подтверждено.']);
    }

    private function statusComment(string $status): string
    {
        return match ($status) {
            Order::STATUS_PREPARING => 'Повар начал приготовление заказа.',
            Order::STATUS_READY => 'Заказ приготовлен и готов к выдаче.',
            Order::STATUS_IN_TRANSIT => 'Курьер принял заказ и начал доставку.',
            Order::STATUS_DELIVERED => 'Курьер отметил заказ как доставленный.',
            Order::STATUS_COMPLETED => 'Курьер закрыл заказ после подтверждения оплаты.',
            default => 'Статус обновлён сотрудником.',
        };
    }
}
