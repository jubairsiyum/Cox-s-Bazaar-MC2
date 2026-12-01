<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SalesInvoiceStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\DsrProfile;
use App\Models\DsrStockMovement;
use App\Models\Location;
use App\Models\SalesInvoice;
use App\Models\Unit;
use App\Models\DsrCashDeposit;
use App\Models\DsrSettlement;
use App\Models\AccountTransaction;
use App\Models\Account;
use App\Enums\AccountEntryStatus;
use App\Enums\AccountTransactionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Owns the inventory boundary between the main warehouse and DSR hand stock.
 * A DSR issue is never a sale or a retailer receivable.
 */
class DsrOperationsService
{
    public function issue(DsrProfile $dsr, Unit $unit, int $quantity, float $unitValue, ?int $locationId = null, ?Model $reference = null): DsrStockMovement
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException('Issue quantity must be at least 1.');
        }

        return DB::transaction(function () use ($dsr, $unit, $quantity, $unitValue, $locationId, $reference): DsrStockMovement {
            $warehouse = $locationId ?? Location::mainWarehouse()?->id;
            if ($warehouse === null) {
                throw new InvalidArgumentException('A main warehouse is required for DSR issues.');
            }

            StockService::sell($unit, $quantity, $reference, "Issued to DSR {$dsr->dsr_no}.", $warehouse);

            return DsrStockMovement::create([
                'dsr_profile_id' => $dsr->id,
                'unit_id' => $unit->id,
                'type' => 'issue',
                'quantity' => $quantity,
                'unit_value' => $unitValue,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'movement_date' => now(),
                'created_by' => Auth::id(),
            ]);
        });
    }

    public function consumeForSale(SalesInvoice $invoice): void
    {
        if ($invoice->dsr_profile_id === null) {
            return;
        }

        $invoice->loadMissing('items');
        foreach ($invoice->items->sortBy('unit_id') as $item) {
            $available = $this->quantity($invoice->dsr_profile_id, (int) $item->unit_id);
            if ($available < (int) $item->quantity) {
                throw InsufficientStockException::for('DSR hand stock', $available, (int) $item->quantity);
            }

            DsrStockMovement::create([
                'dsr_profile_id' => $invoice->dsr_profile_id,
                'unit_id' => $item->unit_id,
                'type' => 'sale',
                'quantity' => -(int) $item->quantity,
                'unit_value' => (float) $item->unit_price,
                'reference_type' => $invoice->getMorphClass(),
                'reference_id' => $invoice->id,
                'movement_date' => $invoice->invoice_date ?? now(),
                'created_by' => Auth::id(),
            ]);
        }
    }

    public function reverseSale(SalesInvoice $invoice): void
    {
        if ($invoice->dsr_profile_id === null) {
            return;
        }

        DsrStockMovement::query()
            ->where('dsr_profile_id', $invoice->dsr_profile_id)
            ->where('reference_type', $invoice->getMorphClass())
            ->where('reference_id', $invoice->id)
            ->where('type', 'sale')
            ->get()
            ->each(function (DsrStockMovement $movement) use ($invoice): void {
                DsrStockMovement::create([
                    'dsr_profile_id' => $movement->dsr_profile_id,
                    'unit_id' => $movement->unit_id,
                    'type' => 'sale_return',
                    'quantity' => abs((int) $movement->quantity),
                    'unit_value' => $movement->unit_value,
                    'reference_type' => $invoice->getMorphClass(),
                    'reference_id' => $invoice->id,
                    'movement_date' => now(),
                    'note' => "Reversal of voided invoice {$invoice->invoice_no}.",
                    'created_by' => Auth::id(),
                ]);
            });
    }

    public function quantity(int $dsrId, int $unitId): int
    {
        return (int) DsrStockMovement::query()
            ->where('dsr_profile_id', $dsrId)
            ->where('unit_id', $unitId)
            ->sum('quantity');
    }

    public function remainingValue(int $dsrId): float
    {
        return round((float) DsrStockMovement::query()
            ->where('dsr_profile_id', $dsrId)
            ->selectRaw('COALESCE(SUM(quantity * unit_value), 0) as value')
            ->value('value'), 2);
    }

    public function canOperate(DsrProfile $dsr): bool
    {
        return $dsr->status === 'active'
            && $dsr->user?->isActive();
    }

    public function canHandleCash(DsrProfile $dsr): bool
    {
        return $this->canOperate($dsr) && $dsr->isDsr();
    }

    public function canCollect(DsrProfile $profile): bool
    {
        return $this->canOperate($profile) && in_array($profile->representative_type, ['dsr', 'sr'], true);
    }

    public function recordDeposit(DsrProfile $dsr, array $data, int $userId): DsrCashDeposit
    {
        return DB::transaction(function () use ($dsr, $data, $userId): DsrCashDeposit {
            return DsrCashDeposit::create([
                ...$data,
                'dsr_profile_id' => $dsr->id,
                'status' => 'pending',
                'created_by' => $userId,
            ]);
        });
    }

    public function approveDeposit(DsrCashDeposit $deposit, int $userId): void
    {
        DB::transaction(function () use ($deposit, $userId): void {
            $locked = DsrCashDeposit::query()->lockForUpdate()->findOrFail($deposit->id);
            if ($locked->status !== 'pending') {
                return;
            }

            $transaction = AccountTransaction::create([
                'account_id' => $locked->account_id,
                'type' => AccountTransactionType::Income,
                'category' => 'DSR Deposit',
                'amount' => $locked->amount,
                'transaction_date' => $locked->deposit_date,
                'method' => 'cash',
                'reference_no' => $locked->reference_no,
                'note' => $locked->note ?? "Deposit from DSR {$locked->dsr?->dsr_no}",
                'status' => AccountEntryStatus::Completed,
                'created_by' => $locked->created_by,
                'approved_by' => $userId,
                'approved_at' => now(),
            ]);

            app(AccountBalanceService::class)->applyTransaction($transaction);
            $locked->update(['status' => 'approved', 'approved_by' => $userId, 'approved_at' => now()]);
        });
    }

    public function buildSettlement(DsrProfile $dsr, string $from, string $to): DsrSettlement
    {
        $issued = DsrStockMovement::query()->where('dsr_profile_id', $dsr->id)->where('type', 'issue')->whereBetween('movement_date', [$from.' 00:00:00', $to.' 23:59:59'])->sum(DB::raw('quantity * unit_value'));
        $sold = SalesInvoice::query()->where('dsr_profile_id', $dsr->id)->where('status', SalesInvoiceStatus::Posted)->whereBetween('invoice_date', [$from.' 00:00:00', $to.' 23:59:59'])->sum('grand_total');
        $collected = $dsr->collections()->whereBetween('collection_date', [$from.' 00:00:00', $to.' 23:59:59'])->sum('amount');
        $deposited = $dsr->cashDeposits()->where('status', 'approved')->whereBetween('deposit_date', [$from.' 00:00:00', $to.' 23:59:59'])->sum('amount');

        return DsrSettlement::updateOrCreate(
            ['dsr_profile_id' => $dsr->id, 'period_from' => $from, 'period_to' => $to],
            ['issued_value' => $issued, 'sold_value' => $sold, 'collected_value' => $collected, 'deposited_value' => $deposited, 'cash_held_value' => max(0, (float) $collected - (float) $deposited), 'status' => 'draft']
        );
    }
}
