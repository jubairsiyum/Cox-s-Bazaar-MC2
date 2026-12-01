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
}
