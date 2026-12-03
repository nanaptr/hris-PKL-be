<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use App\Events\NotificationCreated;
use App\Events\NotificationDeleted;

class NotificationService
{
    /**
     * Create a new notification.
     * 
     * @param int $userId
     * @param string $title
     * @param string $message
     * @param string $type
     * @param string|null $icon
     * @param array|null $details
     * @param Model|null $reference
     * @return Notification
     */
    public function create($userId, $title, $message, $type, $details = null, $reference = null)
    {
        try {
            $notification = Notification::create([
                'user_id' => $userId,
                'title' => $title,
                'message' => $message,
                'type' => $type,
                'read' => false,
                'details' => $details,
                'reference_id' => $reference ? $reference->id : null,
                'reference_type' => $reference ? get_class($reference) : null,
            ]);

            // Broadcast notification in real-time if configured to use websockets
            event(new NotificationCreated($notification));

            return $notification;
        } catch (\Exception $e) {
            Log::error('Failed to create notification: ' . $e->getMessage());
            throw $e;
        }
    }

    public function getRecentNotifications($userId)
    {
        return Notification::with('lemburan')->where('user_id', $userId)
            ->where('read', false)
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();
    }

    public function markAsRead($id, $userId = null)
    {
        $notification = Notification::when($userId, fn ($q) => $q->where('user_id', $userId))->findOrFail($id);
        $notification->update(['read' => true]);
        
        return $notification;
    }

    /**
     * Mark all notifications for a user as read.
     * 
     * @param int $userId
     * @return bool
     */
    public function markAllAsRead($userId)
    {
        return Notification::where('user_id', $userId)
            ->where('read', false)
            ->update(['read' => true]);
    }

    /**
     * Get unread notifications for a user.
     * 
     * @param int $userId
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getUnreadNotifications($userId)
    {
        return Notification::where('user_id', $userId)
            ->where('read', false)
            ->orderBy('created_at', 'desc')
            ->get();
    }

    /**
     * Get all notifications for a user.
     * 
     * @param int $userId
     * @param int $perPage
     * @return \Illuminate\Pagination\LengthAwarePaginator
     */
    public function getNotifications($userId, $perPage = 10)
    {
        return Notification::with('lemburan')->where('user_id', $userId)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Delete a notification.
     * 
     * @param int $id
     * @return bool
     */
    public function delete($id, $userId = null)
    {
        $notification = Notification::when($userId, fn ($q) => $q->where('user_id', $userId))->findOrFail($id);
        $userId = $notification->user_id;
        $deleted = $notification->delete();
        
        if ($deleted) {
            event(new NotificationDeleted($notification, $userId));
        }
        
        return $deleted;
    }

    public function bulkDelete($ids, $userId = null)
    {
        $scope = fn () => Notification::whereIn('id', $ids)->when($userId, fn ($q) => $q->where('user_id', $userId));
        $notifications = $scope()->get();
        
        $notificationsByUser = $notifications->groupBy('user_id');
        
        $count = $scope()->delete();
        
        foreach ($notificationsByUser as $userId => $userNotifications) {
            event(new NotificationDeleted(null, $userId));
        }
        
        return $count;
    }
}