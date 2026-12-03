<?php

namespace App\Http\Controllers;

use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    protected $notificationService;

    public function __construct(NotificationService $notificationService)
    {
        $this->notificationService = $notificationService;
    }

    /**
     * Get all notifications for the authenticated user.
     */
    public function index(Request $request)
    {
        $perPage = $request->input('per_page', 10);
        $notifications = $this->notificationService->getNotifications(Auth::id(), $perPage);

        return response()->json([
            'data' => $notifications->items(),
            'pagination' => [
                'total' => $notifications->total(),
                'per_page' => $notifications->perPage(),
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
            ],
        ]);
    }

    public function recent(Request $request)
    {
        $limit = $request->input('limit', 5);
        $notifications = $this->notificationService->getRecentNotifications(Auth::id());
        $unreadCount = $this->notificationService->getUnreadNotifications(Auth::id())->count();

        return response()->json([
            'data' => $notifications,
            'unread_count' => $unreadCount
        ]);
    }

    /**
     * Get unread notifications count for the authenticated user.
     */
    public function unreadCount()
    {
        $count = $this->notificationService->getUnreadNotifications(Auth::id())->count();

        return response()->json([
            'count' => $count
        ]);
    }

    /**
     * Mark a notification as read.
     */
    public function markAsRead($id)
    {
        $notification = $this->notificationService->markAsRead($id, Auth::id());

        event(new \App\Events\MarkAsRead($notification));
        
        return response()->json([
            'message' => 'Notification marked as read',
            'data' => $notification
        ]);
    }

    /**
     * Mark all notifications as read.
     */
    public function markAllAsRead()
    {
        $userId = Auth::id();
        // Ambil semua notifikasi yang belum dibaca
        $unreadNotifications = $this->notificationService->getUnreadNotifications($userId);

        // Broadcast event untuk setiap notifikasi yang belum dibaca
        foreach ($unreadNotifications as $notification) {
            event(new \App\Events\MarkAsRead($notification));
        }

        // Tandai semua sebagai sudah dibaca
        $this->notificationService->markAllAsRead($userId);

        return response()->json([
            'message' => 'All notifications marked as read'
        ]);
    }

    /**
     * Delete a notification.
     */
    public function destroy($id)
    {
        $this->notificationService->delete($id, Auth::id());
        
        $unreadCount = $this->notificationService->getUnreadNotifications(Auth::id())->count();
        
        return response()->json([
            'message' => 'Notification deleted successfully',
            'unread_count' => $unreadCount
        ]);
    }

    public function bulkDestroy(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'required|integer|exists:notifications,id',
        ]);
        
        $ids = $request->input('ids');
        $count = $this->notificationService->bulkDelete($ids, Auth::id());
        
        $unreadCount = $this->notificationService->getUnreadNotifications(Auth::id())->count();
        
        return response()->json([
            'message' => $count . ' notifications deleted successfully',
            'unread_count' => $unreadCount
        ]);
    }
}