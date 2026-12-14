<?php

namespace App\Http\Controllers\Api\Employee\V1;

use App\Http\Controllers\Controller;
use App\Models\OrderNotification;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $organization = $request->attributes->get('employee_organization');
        $employee = $request->user();

        $query = OrderNotification::query()
            ->where('organization_id', $organization->id)
            ->where('recipient_type', 'employee')
            ->where('recipient_id', $employee->id);

        $unreadCount = (clone $query)->whereNull('read_at')->count();
        $notifications = (clone $query)->latest('id')->limit(30)->get()->map(fn (OrderNotification $item) => [
            'id' => $item->id,
            'order_id' => $item->order_id,
            'feedback_id' => $item->feedback_id,
            'event_type' => $item->event_type,
            'title' => $item->title,
            'message' => $item->message,
            'read_at' => $item->read_at?->toIso8601String(),
            'created_at' => $item->created_at?->toIso8601String(),
        ])->values();

        return response()->json(['unread_count' => $unreadCount, 'notifications' => $notifications])
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function markRead(Request $request, int $organization, int $notification)
    {
        $owned = OrderNotification::query()
            ->whereKey($notification)
            ->where('organization_id', $organization)
            ->where('recipient_type', 'employee')
            ->where('recipient_id', $request->user()->id)
            ->firstOrFail();

        if ($owned->read_at === null) $owned->update(['read_at' => now()]);

        return response()->json(['marked_read' => true]);
    }
}
