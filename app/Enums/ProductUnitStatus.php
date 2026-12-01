<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Lifecycle of one physical, IMEI-identified unit.
 *
 * - PendingImei: received into stock, IMEI not entered yet.
 * - InStock:     IMEI recorded, the unit sits at a location.
 * - InTransit:   dispatched by a stock transfer, not yet received.
 * - Sold:        sold to a customer.
 */
enum ProductUnitStatus: string
{
    case PendingImei = 'pending_imei';
    case InStock = 'in_stock';
    case InTransit = 'in_transit';
    case Sold = 'sold';

    public function label(): string
    {
        return match ($this) {
            self::PendingImei => 'Pending IMEI',
            self::InStock => 'In Stock',
            self::InTransit => 'In Transit',
            self::Sold => 'Sold',
        };
    }
}
