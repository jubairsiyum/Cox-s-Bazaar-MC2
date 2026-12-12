<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ProductUnitStatus;
use App\Models\Brand;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Unit;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Turns the lines of a purchase order into catalog products and stock when the
 * goods are received, and reverses that when the receipt is undone.
 *
 * A line can name a brand and model that do not exist in the catalog yet. On
 * receipt the brand is found (or created), the product is found by its
 * identity (brand, model, storage, color) or created, and the quantity lands
 * on the product's stock row as pending IMEI units. The IMEIs are entered
 * later from the Products section.
 *
 * Both methods run inside the caller's transaction.
 */
class PurchaseReceiptService
{
    /**
     * Post the receipt of every line of the order: catalog products, stock and
     * one unit per received piece (InStock with IMEI 1 for scanned units,
     * PendingImei for remaining unscanned pieces).
     *
     * @param  array<int, list<string>>  $imeisByItemId
     */
    public static function receive(PurchaseOrder $order, array $imeisByItemId = []): void
    {
        $order->load('items');

        foreach ($order->items as $item) {
            $quantity = (int) $item->quantity;

            if ($quantity < 1) {
                continue;
            }

            $product = self::resolveProduct($order, $item);
            $stockRow = $product->stockRow ?? $product->stockRow()->create([
                'quantity' => 0,
                'unit' => 'Pcs',
                'created_by' => self::actorId($order),
            ]);

            $item->forceFill([
                'product_id' => $product->id,
                'unit_id' => $stockRow->id,
            ])->save();

            $locationId = self::locationId($order);

            StockService::restock($stockRow, $quantity, $order, self::note($order, 'received'), $locationId);

            $scannedImeis = array_values(array_filter(array_map(
                static fn (string $raw): ?string => ProductUnit::normalizeImei($raw),
                array_slice($imeisByItemId[$item->id] ?? [], 0, $quantity)
            )));

            $unitPayloads = [];

            foreach ($scannedImeis as $imei1) {
                $unitPayloads[] = [
                    'product_id' => $product->id,
                    'location_id' => $locationId,
                    'status' => ProductUnitStatus::InStock,
                    'imei_1' => $imei1,
                    'imei_2' => null,
                    'created_by' => self::actorId($order),
                ];
            }

            $pendingCount = max(0, $quantity - count($scannedImeis));
            for ($i = 0; $i < $pendingCount; $i++) {
                $unitPayloads[] = [
                    'product_id' => $product->id,
                    'location_id' => $locationId,
                    'status' => ProductUnitStatus::PendingImei,
                    'created_by' => self::actorId($order),
                ];
            }

            $item->productUnits()->createMany($unitPayloads);
        }
    }

    /**
     * Undo the receipt of every line: the pending IMEI units are removed and
     * the stock is taken back. Refused when any unit already has an IMEI or has
     * left the pending state, because that stock has been identified or sold.
     *
     * @throws RuntimeException when a received unit already has its IMEI entered.
     */
    public static function reverse(PurchaseOrder $order): void
    {
        $order->load('items.productUnits');

        foreach ($order->items as $item) {
            if ($item->productUnits->contains(fn ($unit): bool => $unit->status !== ProductUnitStatus::PendingImei)) {
                throw new RuntimeException(
                    "Some units of purchase order {$order->reference_no} already have IMEIs entered and are in stock, so the receipt cannot be reversed."
                );
            }
        }

        foreach ($order->items as $item) {
            $quantity = (int) $item->quantity;

            if ($quantity < 1 || $item->unit_id === null) {
                continue;
            }

            $item->productUnits()->pendingImei()->delete();

            if ($item->unit !== null) {
                StockService::purchaseReturn($item->unit, $quantity, $order, self::note($order, 'receipt reversed'), self::locationId($order));
            }
        }
    }

    /**
     * The catalog product a line stands for: the product already linked to it,
     * the product of the stock row it was restocked from, the product matching
     * its identity, or a newly created product.
     */
    private static function resolveProduct(PurchaseOrder $order, PurchaseOrderItem $item): Product
    {
        if ($item->product_id !== null) {
            return Product::query()->findOrFail($item->product_id);
        }

        if ($item->unit?->product !== null) {
            return $item->unit->product;
        }

        $brandId = self::resolveBrandId($order, $item);
        $model = trim((string) $item->model);

        $existing = Product::query()
            ->matchingIdentity($brandId, $model, $item->storage, $item->color)
            ->whereNull('deleted_at')
            ->first();

        if ($existing !== null) {
            $updates = [];
            if ((float) ($existing->purchase_price ?? 0) <= 0.0 && (float) $item->unit_price > 0.0) {
                $updates['purchase_price'] = $item->unit_price;
            }
            if ($existing->status !== 'active') {
                $updates['status'] = 'active';
            }
            if ($updates !== []) {
                $existing->update($updates);
            }

            return $existing;
        }

        return ProductService::create([
            'brand_id' => $brandId,
            'model' => $model,
            'storage' => $item->storage,
            'color' => $item->color,
            'purchase_price' => $item->unit_price,
            'location_id' => self::locationId($order),
            'created_by' => self::actorId($order),
            'status' => 'active',
        ], 0, 'Pcs');
    }

    /**
     * The brand a line refers to: the brand linked on the line, or the brand
     * with the same name (case-insensitive), created when missing. A trashed
     * brand with the same name is restored, because brand names are unique.
     */
    private static function resolveBrandId(PurchaseOrder $order, PurchaseOrderItem $item): ?int
    {
        if ($item->brand_id !== null) {
            return (int) $item->brand_id;
        }

        $name = trim((string) $item->brand_name);

        if ($name === '') {
            return null;
        }

        $brand = Brand::query()
            ->withTrashed()
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])
            ->first();

        if ($brand === null) {
            $brand = Brand::query()->create([
                'name' => $name,
                'created_by' => self::actorId($order),
            ]);

            AuditService::created($brand, "Brand '{$brand->name}' created from a purchase order.");
        } elseif ($brand->trashed()) {
            $brand->restore();
        }

        return (int) $brand->id;
    }

    private static function locationId(PurchaseOrder $order): ?int
    {
        return $order->location_id !== null
            ? (int) $order->location_id
            : Location::mainWarehouse()?->id;
    }

    private static function actorId(PurchaseOrder $order): ?int
    {
        return $order->created_by ?? Auth::id();
    }

    private static function note(PurchaseOrder $order, string $event): string
    {
        return "Purchase order {$order->reference_no} {$event}.";
    }
}
