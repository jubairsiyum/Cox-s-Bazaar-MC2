<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\AccountTransaction;
use App\Models\AccountTransfer;
use App\Models\BranchTarget;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\CustomerCollection;
use App\Models\DayClosing;
use App\Models\DsrProfile;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductRequest;
use App\Models\SalesInvoice;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\Unit;
use App\Models\User;
use App\Policies\DsrProfilePolicy;
use App\Policies\RolePolicy;
use App\Services\DashboardMetricsService;
use App\Services\InventoryRequestService;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ini_set('default_charset', 'UTF-8');
        DB::prohibitDestructiveCommands($this->app->isProduction());
        Model::preventLazyLoading($this->app->environment('local'));
        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation): void {
            Log::warning(sprintf('Attempted to lazy load [%s] on model [%s].', $relation, $model::class));
        });
        $this->ensureStorageLinkExists();
        $this->registerSuperAdminGateBypass();
        $this->registerPasswordDefaults();
        $this->registerPolicies();
        $this->registerNotificationHooks();
        $this->registerDashboardCacheInvalidation();
        $this->enforceHttpsInProduction();
        Blade::directive('bdt', fn (string $expression): string => "<?php echo \App\Helpers\Money::format({$expression}); ?>");
    }

    /**
     * Create the public/storage symlink when it is missing so uploaded files
     * (brand logos, product photos, purchase documents) render right after a
     * fresh clone, without requiring a manual `php artisan storage:link`.
     */
    private function ensureStorageLinkExists(): void
    {
        if (file_exists(public_path('storage')) || ! is_dir(storage_path('app/public'))) {
            return;
        }

        // Only attempt occasionally: environments that forbid symlinks must
        // never pay the cost on every request.
        if (! Cache::add('storage_link_attempted', true, 21600)) {
            return;
        }

        try {
            Artisan::call('storage:link');
        } catch (Throwable) {
            // A missing link degrades gracefully (thumbnails fall back to
            // initials), so never let it break the application.
        }
    }

    /**
     * Force HTTPS in production so all generated URLs and assets are secure.
     */
    private function enforceHttpsInProduction(): void
    {
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }
    }

    /**
     * Register policies for models Laravel cannot auto-discover (those living
     * outside the App\Models namespace, such as Spatie's Role model).
     */
    private function registerPolicies(): void
    {
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(DsrProfile::class, DsrProfilePolicy::class);
    }

    /**
     * Grant the Super Admin role every ability without needing to keep its
     * permission set in sync as new modules are introduced.
     */
    private function registerSuperAdminGateBypass(): void
    {
        Gate::before(function ($user, string $ability) {
            return $user->hasRole('Super Admin') ? true : null;
        });
    }

    /**
     * Enforce a consistent minimum password policy for all password changes,
     * resets, and user provisioning.
     */
    private function registerPasswordDefaults(): void
    {
        Password::defaults(fn () => Password::min(8)->letters()->numbers()->symbols());
    }

    /**
     * Keep indexed notifications.location_id in sync and bust cached unread counts.
     */
    private function registerNotificationHooks(): void
    {
        DatabaseNotification::creating(function (DatabaseNotification $notification): void {
            if ($notification->getAttribute('location_id') !== null) {
                return;
            }

            $data = $notification->data;
            if (is_array($data) && isset($data['location_id']) && is_numeric($data['location_id'])) {
                $notification->setAttribute('location_id', (int) $data['location_id']);
            }
        });

        $forget = static function (DatabaseNotification $notification): void {
            if ($notification->notifiable_type === User::class && $notification->notifiable_id !== null) {
                NotificationService::forgetUnreadCache((int) $notification->notifiable_id);
            }
        };

        DatabaseNotification::saved($forget);
        DatabaseNotification::deleted($forget);
    }

    /**
     * Invalidate cached dashboard snapshots whenever metrics-backing models mutate.
     */
    private function registerDashboardCacheInvalidation(): void
    {
        $flush = static function (): void {
            DashboardMetricsService::scheduleInvalidation();
        };

        $flushInventoryBadges = static function (): void {
            InventoryRequestService::scheduleBadgeCacheInvalidation();
        };

        foreach ([
            AccountTransaction::class,
            AccountTransfer::class,
            BranchTarget::class,
            Brand::class,
            Customer::class,
            CustomerCollection::class,
            DayClosing::class,
            Location::class,
            Product::class,
            SalesInvoice::class,
            StockMovement::class,
            StockTransfer::class,
            Unit::class,
        ] as $modelClass) {
            $modelClass::saved($flush);
            $modelClass::deleted($flush);

            if (in_array(SoftDeletes::class, class_uses_recursive($modelClass), true)) {
                $modelClass::restored($flush);
            }
        }

        foreach ([StockTransfer::class, ProductRequest::class] as $requestModel) {
            $requestModel::saved($flushInventoryBadges);
            $requestModel::deleted($flushInventoryBadges);

            if (in_array(SoftDeletes::class, class_uses_recursive($requestModel), true)) {
                $requestModel::restored($flushInventoryBadges);
            }
        }
    }
}
