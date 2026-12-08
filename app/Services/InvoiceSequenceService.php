<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Location;
use Illuminate\Support\Facades\DB;

class InvoiceSequenceService
{
    /**
     * Next gap-free document number for a shop, e.g. RLM-000042.
     *
     * The shop's sequence row is created on demand, then locked with
     * lockForUpdate() inside a transaction so concurrent requests serialise.
     */
    public function next(Location $shop, int $padLength = 6): string
    {
        $prefix = trim((string) $shop->invoice_prefix);

        if ($prefix === '') {
            throw new \InvalidArgumentException("Shop [{$shop->name}] has no invoice_prefix.");
        }

        $number = DB::transaction(function () use ($shop): int {
            $now = now();

            DB::table('invoice_sequences')->insertOrIgnore([
                'shop_id' => $shop->id,
                'last_number' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $last = (int) DB::table('invoice_sequences')
                ->where('shop_id', $shop->id)
                ->lockForUpdate()
                ->value('last_number');

            $next = $last + 1;

            DB::table('invoice_sequences')
                ->where('shop_id', $shop->id)
                ->update(['last_number' => $next, 'updated_at' => $now]);

            return $next;
        });

        return $prefix.'-'.str_pad((string) $number, $padLength, '0', STR_PAD_LEFT);
    }
}
