<?php

declare(strict_types=1);

namespace App\Exports;

use App\Helpers\Money;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\LocationScope;
use App\Support\SpreadsheetSanitizer;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class PurchaseOrderExport implements FromCollection, WithHeadings, WithMapping
{
    /**
     * @var array<string, string>
     */
    protected const COLUMN_DEFINITIONS = [
        'order_date' => 'Date',
        'reference_no' => 'Reference No',
        'location' => 'Location',
        'supplier' => 'Supplier',
        'products' => 'Products',
        'purchase_status' => 'Purchase Status',
        'invoicing' => 'Invoicing',
        'grand_total' => 'Grand Total',
        'added_by' => 'Added By',
    ];

    /**
     * @var array<string>
     */
    protected array $activeColumns;

    public function __construct(
        protected ?string $search = null,
        ?string $columns = null,
        protected ?User $user = null,
    ) {
        if (! empty($columns)) {
            $requested = array_filter(array_map('trim', explode(',', $columns)));
            $this->activeColumns = array_values(array_intersect($requested, array_keys(self::COLUMN_DEFINITIONS)));
        }

        if (empty($this->activeColumns)) {
            $this->activeColumns = array_keys(self::COLUMN_DEFINITIONS);
        }
    }

    public function collection(): Collection
    {
        $query = PurchaseOrder::query()
            ->with(['supplier', 'location', 'creator', 'items.brand', 'items.product', 'items.unit.product'])
            ->when($this->search, fn ($q) => $q->search($this->search));

        // Strict branch isolation: exports honour the user's scope too.
        if ($this->user !== null) {
            $query = LocationScope::scopeQuery($query, $this->user);
        }

        return $query
            ->orderBy('order_date', 'desc')
            ->get();
    }

    public function headings(): array
    {
        return array_map(fn ($col) => self::COLUMN_DEFINITIONS[$col], $this->activeColumns);
    }

    /**
     * @param  PurchaseOrder  $order
     */
    public function map($order): array
    {
        $mapped = [];
        foreach ($this->activeColumns as $col) {
            $mapped[] = match ($col) {
                'order_date' => $order->order_date->format('d/m/Y H:i'),
                'location' => $order->location?->name ?? '—',
                'supplier' => $order->supplier?->name ?? '—',
                'products' => $order->items->map(fn ($item) => $item->displayName())->implode(', ') ?: '—',
                'purchase_status' => $order->purchase_status->label(),
                'invoicing' => $order->invoicingDisplayStatus()[1],
                'grand_total' => Money::format($order->grand_total),
                'added_by' => $order->creator?->name ?? '—',
                default => $order->{$col} ?? '',
            };
        }

        return SpreadsheetSanitizer::sanitizeRow($mapped);
    }
}
