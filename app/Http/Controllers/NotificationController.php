<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * In-app notification center (Module 12): list, mark-as-read and
 * mark-all-read for the logged-in user's own notifications.
 *
 * Notifications are delivered branch-targeted (payment requests to their
 * branch, approvals for their outlet, …). Strict branch isolation is kept
 * on read too: branch-tagged entries only surface for the matching branch,
 * while personal entries without a branch tag always stay visible. Super
 * Admin sees everything.
 */
class NotificationController extends Controller
{
    /**
     * Columns that the list can be sorted by are intentionally fixed:
     * notifications are always listed newest first.
     */
    public function index(Request $request): View
    {
        $perPage = (int) $request->input('per_page', 25);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 25;
        }

        $filter = in_array($request->string('filter')->toString(), ['all', 'unread'], true)
            ? $request->string('filter')->toString()
            : 'all';

        $notifications = NotificationService::scopeFor($request->user()->notifications(), $request->user())
            ->when($filter === 'unread', fn ($query) => $query->whereNull('read_at'))
            ->latest()
            ->paginate($perPage)
            ->withQueryString();

        return view('notifications.index', [
            'notifications' => $notifications,
            'unreadCount' => NotificationService::unreadCountFor($request->user()),
            'filter' => $filter,
            'perPage' => $perPage,
        ]);
    }

    /**
     * Lazy-load the latest 12 notifications for the header bell dropdown.
     */
    public function dropdown(Request $request): JsonResponse
    {
        $user = $request->user();
        $notifications = NotificationService::scopeFor($user->notifications(), $user)
            ->latest()
            ->limit(12)
            ->get();

        return response()->json([
            'unread_count' => NotificationService::unreadCountFor($user),
            'items' => $notifications->map(function ($notification): array {
                $data = is_array($notification->data) ? $notification->data : [];
                $type = (string) ($data['type'] ?? 'info');
                if (! in_array($type, ['warning', 'success', 'error', 'info'], true)) {
                    $type = 'info';
                }

                return [
                    'id' => (string) $notification->id,
                    'title' => (string) ($data['title'] ?? 'Notification'),
                    'body' => Str::limit((string) ($data['body'] ?? ''), 115),
                    'url' => (string) ($data['url'] ?? route('notifications.index', [], false)),
                    'read_url' => route('notifications.read', $notification->id, false),
                    'type' => $type,
                    'read' => $notification->read_at !== null,
                    'created_at_human' => $notification->created_at?->diffForHumans() ?? '',
                ];
            })->values()->all(),
        ]);
    }

    /**
     * Mark one of the user's notifications as read.
     */
    public function read(Request $request, string $id): JsonResponse|RedirectResponse
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();
        NotificationService::forgetUnreadCache($request->user()->id);

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->back()->with('success', 'Notification marked as read.');
    }

    /**
     * Mark every unread notification of the user as read.
     */
    public function readAll(Request $request): JsonResponse|RedirectResponse
    {
        NotificationService::scopeFor($request->user()->unreadNotifications(), $request->user())
            ->update(['read_at' => now()]);

        NotificationService::forgetUnreadCache($request->user()->id);

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->back(fallback: route('notifications.index'))
            ->with('success', 'All notifications marked as read.');
    }
}
