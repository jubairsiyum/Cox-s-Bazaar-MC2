<?php

declare(strict_types=1);

use App\Enums\AccountType;
use App\Enums\LocationType;
use App\Models\Location;
use App\Models\User;
use App\Services\DashboardMetricsService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    /**
     * Replace placeholder/demo branch names with the client's real branch
     * names, align cash till accounts, and ensure every outlet has an active
     * Outlet Manager login without altering existing login credentials.
     */
    public function up(): void
    {
        if (DB::table('locations')->count() === 0) {
            return;
        }

        $now = now();
        $sadarBranchId = DB::table('branches')->where('name', 'Sadar Outlet')->value('id');

        DB::transaction(function () use ($now, $sadarBranchId): void {
            $mappings = [
                [
                    'match_names' => ['Main Warehouse', Location::MAIN_WAREHOUSE_NAME],
                    'match_codes' => ['WH01'],
                    'name' => Location::MAIN_WAREHOUSE_NAME,
                    'code' => 'WH01',
                    'type' => LocationType::Warehouse->value,
                    'note' => 'Central warehouse and distribution hub',
                    'branch_id' => null,
                ],
                [
                    'match_names' => ["Brand Shop - Cox's Bazar", 'Realme Store'],
                    'match_codes' => ['BS01'],
                    'name' => 'Realme Store',
                    'code' => 'BS01',
                    'type' => LocationType::BrandShop->value,
                    'note' => 'Realme brand shop outlet',
                    'branch_id' => $sadarBranchId,
                ],
                [
                    'match_names' => ['SR Placement Store', 'Tecno Store'],
                    'match_codes' => ['SR01', 'BS02'],
                    'name' => 'Tecno Store',
                    'code' => 'BS02',
                    'type' => LocationType::BrandShop->value,
                    'note' => 'Tecno brand shop outlet',
                    'branch_id' => $sadarBranchId,
                ],
                [
                    'match_names' => ['Chottogram', 'OPPO Store'],
                    'match_codes' => ['WH05', 'BS03'],
                    'name' => 'OPPO Store',
                    'code' => 'BS03',
                    'type' => LocationType::BrandShop->value,
                    'note' => 'OPPO brand shop outlet',
                    'branch_id' => $sadarBranchId,
                ],
                [
                    'match_names' => ['Bandarban', 'S.A Mobile World'],
                    'match_codes' => ['BS04'],
                    'name' => 'S.A Mobile World',
                    'code' => 'BS04',
                    'type' => LocationType::BrandShop->value,
                    'note' => 'S.A Mobile World outlet',
                    'branch_id' => $sadarBranchId,
                ],
            ];

            $locationIdsByCode = [];

            foreach ($mappings as $item) {
                $existing = DB::table('locations')
                    ->where(function ($q) use ($item): void {
                        $q->whereIn('name', $item['match_names'])
                            ->orWhereIn('code', $item['match_codes']);
                    })
                    ->orderBy('id')
                    ->first();

                if ($existing !== null) {
                    $updateData = [
                        'name' => $item['name'],
                        'code' => $item['code'],
                        'type' => $item['type'],
                        'status' => 'active',
                        'note' => $item['note'],
                        'deleted_at' => null,
                        'updated_at' => $now,
                    ];

                    if ($existing->branch_id === null && $item['branch_id'] !== null) {
                        $updateData['branch_id'] = $item['branch_id'];
                    }

                    DB::table('locations')->where('id', $existing->id)->update($updateData);
                    $locationIdsByCode[$item['code']] = (int) $existing->id;
                } else {
                    $locationIdsByCode[$item['code']] = (int) DB::table('locations')->insertGetId([
                        'name' => $item['name'],
                        'code' => $item['code'],
                        'type' => $item['type'],
                        'branch_id' => $item['branch_id'],
                        'status' => 'active',
                        'note' => $item['note'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                $this->syncLocationCashTill($locationIdsByCode[$item['code']], $item['name'], $item['type'] !== LocationType::Warehouse->value, $now);
            }

            // 6) Bismillah Telecom (new Brand Shop)
            $bismillah = DB::table('locations')
                ->where(function ($q): void {
                    $q->where('code', 'BS05')
                        ->orWhere('name', 'Bismillah Telecom');
                })
                ->first();

            if ($bismillah !== null) {
                DB::table('locations')->where('id', $bismillah->id)->update([
                    'name' => 'Bismillah Telecom',
                    'code' => 'BS05',
                    'type' => LocationType::BrandShop->value,
                    'branch_id' => $bismillah->branch_id ?? $sadarBranchId,
                    'status' => 'active',
                    'note' => 'Bismillah Telecom outlet',
                    'deleted_at' => null,
                    'updated_at' => $now,
                ]);
                $locationIdsByCode['BS05'] = (int) $bismillah->id;
            } else {
                $locationIdsByCode['BS05'] = (int) DB::table('locations')->insertGetId([
                    'name' => 'Bismillah Telecom',
                    'code' => 'BS05',
                    'type' => LocationType::BrandShop->value,
                    'branch_id' => $sadarBranchId,
                    'status' => 'active',
                    'note' => 'Bismillah Telecom outlet',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $this->syncLocationCashTill($locationIdsByCode['BS05'], 'Bismillah Telecom', true, $now);

            $outletManagers = [
                'BS01' => ['email' => 'outletmanager1@cberp.local', 'name' => 'Outlet Manager - Realme Store'],
                'BS02' => ['email' => 'outletmanager2@cberp.local', 'name' => 'Outlet Manager - Tecno Store'],
                'BS03' => ['email' => 'outletmanager4@cberp.local', 'name' => 'Outlet Manager - OPPO Store'],
                'BS04' => ['email' => 'outletmanager3@cberp.local', 'name' => 'Outlet Manager - S.A Mobile World'],
                'BS05' => ['email' => 'outletmanager5@cberp.local', 'name' => 'Outlet Manager - Bismillah Telecom'],
            ];

            $outletManagerRoleExists = Role::query()->where('name', 'Outlet Manager')->exists();

            foreach ($outletManagers as $code => $details) {
                $locId = $locationIdsByCode[$code] ?? null;
                if ($locId === null) {
                    continue;
                }

                $user = User::withTrashed()->where('email', $details['email'])->first();

                if ($user !== null) {
                    if ($user->trashed()) {
                        $user->restore();
                    }

                    // Keep existing credentials (email/password) untouched; update display name and branch link.
                    $user->forceFill([
                        'name' => $details['name'],
                        'branch_id' => $locId,
                    ])->save();
                } else {
                    $user = User::create([
                        'name' => $details['name'],
                        'email' => $details['email'],
                        'password' => 'Password@123',
                        'status' => 'active',
                        'branch_id' => $locId,
                    ]);
                }

                if ($outletManagerRoleExists && ! $user->hasRole('Outlet Manager')) {
                    $user->assignRole('Outlet Manager');
                }
            }
        });

        DashboardMetricsService::flushCache();
    }

    /**
     * Keep Cash Till account names in sync with updated branch names.
     */
    private function syncLocationCashTill(int $locationId, string $locationName, bool $createIfMissing, mixed $now): void
    {
        $cashTill = DB::table('accounts')
            ->where('location_id', $locationId)
            ->where('type', AccountType::Cash->value)
            ->where('name', 'like', 'Cash Till - %')
            ->first();

        if ($cashTill !== null) {
            DB::table('accounts')->where('id', $cashTill->id)->update([
                'name' => 'Cash Till - '.$locationName,
                'note' => 'Primary cash till for '.$locationName,
                'updated_at' => $now,
            ]);

            return;
        }

        if ($createIfMissing) {
            DB::table('accounts')->insert([
                'location_id' => $locationId,
                'name' => 'Cash Till - '.$locationName,
                'type' => AccountType::Cash->value,
                'account_number' => null,
                'bank_name' => null,
                'bank_branch' => null,
                'opening_balance' => 0,
                'current_balance' => 0,
                'status' => 'active',
                'note' => 'Primary cash till for '.$locationName,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Reverse the branch name migration where safe.
     */
    public function down(): void
    {
        // Forward-only data migration; existing transactions and newly created
        // outlet users remain intact to avoid breaking operational records.
    }
};
