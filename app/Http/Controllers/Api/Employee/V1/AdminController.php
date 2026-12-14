<?php
namespace App\Http\Controllers\Api\Employee\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
}
