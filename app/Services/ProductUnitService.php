<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ProductUnitStatus;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registers the physical, IMEI-identified units of a product. Stock quantity
 * is driven by these units: every new unit adds one to the product's stock
 * through the StockService ledger, while a pending unit (received without an
 * IMEI) is simply given its IMEI, because its stock was already counted.
 */
class ProductUnitService
{
    /**
     * Normalise submitted IMEI rows into a list of [imei_1, imei_2] pairs with
     * spaces and dashes removed. Empty values become null.
     *
     * @return array<int, array{imei_1: ?string, imei_2: ?string}>
     */
    public static function normalizeRows(mixed $rows): array
    {
        if (! is_array($rows)) {
            return [];
        }

        return array_values(array_map(fn (mixed $row): array => [
            'imei_1' => self::normalizedValue($row, 'imei_1'),
            'imei_2' => self::normalizedValue($row, 'imei_2'),
        ], $rows));
    }

    /**
     * Record one unit per IMEI row for a product at a location, in one transaction.
     *
     * Pending units at the location are filled first (stock unchanged); each
     * remaining row creates an in-stock unit and adds one to stock.
     *
     * @param  array<int, array{imei_1?: mixed, imei_2?: mixed}>  $rows
     * @return array{added: int, filled: int, stock: int}
     *
     * @throws ValidationException when a row has no IMEI, an IMEI is malformed, repeated or already registered.
     */
    public static function registerImeis(Product $product, ?int $locationId, array $rows, int $userId): array
    {
        $rows = self::normalizeRows($rows);
        $locationId ??= Location::mainWarehouse()?->id;

        return DB::transaction(function () use ($product, $locationId, $rows, $userId): array {
            self::assertValidRows($rows);

            $stockRow = $product->stockRow()->first() ?? $product->stockRow()->create([
                'quantity' => 0,
                'unit' => 'Pcs',
                'created_by' => $userId,
            ]);

            $pendingUnits = ProductUnit::query()
                ->where('product_id', $product->id)
                ->atLocation($locationId)
                ->pendingImei()
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $filled = 0;
            $added = 0;

            foreach ($rows as $row) {
                $pendingUnit = $pendingUnits->shift();

                if ($pendingUnit !== null) {
                    $pendingUnit->update([
                        'imei_1' => $row['imei_1'],
                        'imei_2' => $row['imei_2'],
                        'status' => ProductUnitStatus::InStock,
                    ]);
                    $filled++;

                    continue;
                }

                ProductUnit::query()->create([
                    'product_id' => $product->id,
                    'location_id' => $locationId,
                    'status' => ProductUnitStatus::InStock,
                    'imei_1' => $row['imei_1'],
                    'imei_2' => $row['imei_2'],
                    'created_by' => $userId,
                ]);
                $added++;
            }

            if ($added > 0) {
                StockService::restock($stockRow, $added, $product, "{$added} IMEI unit(s) registered.", $locationId);
            }

            return [
                'added' => $added,
                'filled' => $filled,
                'stock' => (int) $stockRow->refresh()->quantity,
            ];
        });
    }

    /**
     * @param  array<int, array{imei_1: ?string, imei_2: ?string}>  $rows
     *
     * @throws ValidationException
     */
    private static function assertValidRows(array $rows): void
    {
        $errors = [];
        $fieldByImei = [];
        $imeis = [];

        foreach ($rows as $index => $row) {
            if ($row['imei_1'] === null && $row['imei_2'] === null) {
                $errors["imeis.{$index}.imei_1"] = ['Enter IMEI 1 or IMEI 2 for this unit.'];

                continue;
            }

            foreach (['imei_1', 'imei_2'] as $field) {
                $imei = $row[$field];

                if ($imei === null) {
                    continue;
                }

                $key = "imeis.{$index}.{$field}";

                if (preg_match('/^\d{8,20}$/', $imei) !== 1) {
                    $errors[$key] = ['An IMEI must be 8 to 20 digits.'];
                } elseif (isset($fieldByImei[$imei])) {
                    $errors[$key] = ['This IMEI is listed more than once.'];
                } else {
                    $fieldByImei[$imei] = $key;
                    $imeis[] = $imei;
                }
            }
        }

        if ($imeis !== []) {
            $taken = ProductUnit::query()
                ->where(fn (Builder $query) => $query->whereIn('imei_1', $imeis)->orWhereIn('imei_2', $imeis))
                ->get(['imei_1', 'imei_2'])
                ->flatMap(fn (ProductUnit $unit): array => [$unit->imei_1, $unit->imei_2])
                ->filter()
                ->all();

            foreach (array_intersect($imeis, $taken) as $imei) {
                $errors[$fieldByImei[$imei]] = ['This IMEI is already registered to a unit.'];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private static function normalizedValue(mixed $row, string $field): ?string
    {
        $value = is_array($row) ? ($row[$field] ?? null) : null;

        return is_scalar($value) ? ProductUnit::normalizeImei((string) $value) : null;
    }
}
