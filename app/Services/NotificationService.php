<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Supplier;
use App\Models\User;
use App\Notifications\GenericDatabaseNotification;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Testing\Fakes\NotificationFake;

/**
 * Thin wrapper over database notifications so every module sends
 * in-app alerts consistently (bell dropdown + notifications center).
 */
class NotificationService
{
    /**
     * Notify a single user.
     */
    public static function notify(User $user, string $title, string $body = '', ?string $url = null, string $type = 'info', ?int $locationId = null): void
    {
        $user->notify(new GenericDatabaseNotification($title, $body, self::relativeUrl($url), $type, $locationId));
    }

    /**
     * Notify a supplier's profile feed. The notification is addressed to the
     * supplier row and rendered on the supplier profile. When the supplier has
     * a linked Supplier-role login, the same alert also lands in that login's
     * bell. Entries can be tagged with the branch (location) they happened at
     * so strict branch isolation can filter the feed per viewer.
     */
    public static function notifySupplier(Supplier $supplier, string $title, string $body = '', ?string $url = null, string $type = 'info', ?int $locationId = null): void
    {
        $url = self::relativeUrl($url);

        $supplier->notify(new GenericDatabaseNotification($title, $body, $url, $type, $locationId));

        $login = $supplier->user;

        if ($login !== null) {
            $login->notify(new GenericDatabaseNotification($title, $body, $url, $type, $locationId));
        }
    }

    /**
     * Notify several users at once, skipping nulls and duplicates.
     *
     * @param  Collection<int, User>|array<int, User|null>  $users
     */
    public static function notifyMany(iterable $users, string $title, string $body = '', ?string $url = null, string $type = 'info', ?int $locationId = null): void
    {
        $recipients = [];
        $seen = [];

        foreach ($users as $user) {
            if (! $user instanceof User || isset($seen[$user->id])) {
                continue;
            }

            $seen[$user->id] = true;
            $recipients[] = $user;
        }

        if ($recipients === []) {
            return;
        }

        // Preserve Notification::fake() assertions in tests and keep single-recipient path standard.
        if (count($recipients) === 1 || app(Dispatcher::class) instanceof NotificationFake) {
            foreach ($recipients as $user) {
                self::notify($user, $title, $body, $url, $type, $locationId);
            }

            return;
        }

        $now = now();
        $payload = json_encode([
            'title' => $title,
            'body' => $body,
            'url' => self::relativeUrl($url),
            'type' => $type,
            'location_id' => $locationId,
        ], JSON_THROW_ON_ERROR);

        $rows = [];
        foreach ($recipients as $user) {
            $rows[] = [
                'id' => (string) Str::uuid(),
                'type' => GenericDatabaseNotification::class,
                'notifiable_type' => $user->getMorphClass(),
                'notifiable_id' => $user->getKey(),
                'data' => $payload,
                'location_id' => $locationId,
                'read_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('notifications')->insert($rows);

        foreach ($recipients as $user) {
            self::forgetUnreadCache((int) $user->id);
        }
    }

    private const UNREAD_CACHE_TTL_SECONDS = 60;

    /**
     * Strict branch isolation on read: branch-tagged notification entries
     * only surface for users of the matching branch; personal entries
     * without a branch tag stay visible. The Super Admin sees everything.
     * A supplier login reads only alerts addressed to it personally, so its
     * branch-tagged supplier alerts are never filtered out.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function scopeFor($query, ?User $user)
    {
        if ($user === null || BranchScope::isUnrestricted($user)) {
            return $query;
        }

        if ($user->isFieldRepresentative()) {
            return $query->whereNull('location_id');
        }

        return $query->where(function ($q) use ($user): void {
            $q->whereNull('location_id')
                ->orWhere('location_id', BranchScope::locationId($user));
        });
    }

    /**
     * Return the scoped unread notification count, memoized per request
     * and cached for 60s (invalidated on notification mutations).
     */
    public static function unreadCountFor(?User $user): int
    {
        if ($user === null) {
            return 0;
        }

        $attrKey = '_unread_notifications_count_'.$user->id;
        if (app()->bound('request')) {
            $req = request();
            if ($req->attributes->has($attrKey)) {
                return (int) $req->attributes->get($attrKey);
            }
        }

        $scopeKey = self::unreadScopeKey($user);
        $cacheKey = self::unreadCacheKey($user->id);
        $cached = Cache::get($cacheKey);

        if (is_array($cached) && ($cached['scope'] ?? null) === $scopeKey && isset($cached['count'])) {
            $count = (int) $cached['count'];
        } else {
            $count = (int) self::scopeFor($user->unreadNotifications(), $user)->count();
            Cache::put($cacheKey, ['scope' => $scopeKey, 'count' => $count], self::UNREAD_CACHE_TTL_SECONDS);
        }

        if (app()->bound('request')) {
            request()->attributes->set($attrKey, $count);
        }

        return $count;
    }

    /**
     * Invalidate cached unread notification count for a user.
     */
    public static function forgetUnreadCache(int $userId): void
    {
        Cache::forget(self::unreadCacheKey($userId));

        if (app()->bound('request')) {
            request()->attributes->remove('_unread_notifications_count_'.$userId);
        }
    }

    private static function unreadCacheKey(int $userId): string
    {
        return 'notifications:unread:user:'.$userId;
    }

    private static function unreadScopeKey(User $user): string
    {
        if (BranchScope::isUnrestricted($user)) {
            return 'all';
        }

        if ($user->isFieldRepresentative()) {
            return 'rep';
        }

        return 'loc:'.(BranchScope::locationId($user) ?? 'none');
    }

    /**
     * Store notification links as site-relative paths (path + query + fragment)
     * instead of absolute URLs. An absolute URL hard-codes the host the request
     * was generated on (e.g. "localhost" vs "127.0.0.1"), so clicking it can
     * land the user on a different origin where their session cookie does not
     * exist and they are bounced to the login page. Relative links always
     * resolve against the host the user is actually signed in to.
     */
    private static function relativeUrl(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return $url;
        }

        $parsed = parse_url($url);

        if ($parsed === false || ! isset($parsed['path'])) {
            return $url;
        }

        $path = $parsed['path'];

        if (isset($parsed['query'])) {
            $path .= '?'.$parsed['query'];
        }

        if (isset($parsed['fragment'])) {
            $path .= '#'.$parsed['fragment'];
        }

        return $path;
    }
}
