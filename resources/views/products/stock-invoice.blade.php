@php
    $totalUnits = $units->count();
    $unitsWithImei = $units->filter(fn ($unit) => $unit->hasImei())->count();
    $unitsByProduct = $units->groupBy('product_id');
@endphp

<x-report-document
    title="Stock Invoice"
    mode="print"
    :landscape="true"
    :compact="true"
    record-label="IMEI Stock Intake Record"
    footer-right="Confidential · Stock Intake Invoice"
>
    <x-slot:summary>
        Period: <strong>{{ $from->format('d M Y, h:i A') }}</strong> to <strong>{{ $to->format('d M Y, h:i A') }}</strong>
        &middot; Units: <strong>{{ number_format($totalUnits) }}</strong>
        @if($location)
            &middot; Branch: <strong>{{ $location->name }}</strong>
        @endif
        @if($product)
            &middot; Product: <strong>{{ $product->displayName() }}</strong>
        @endif
    </x-slot:summary>

    <table>
        <thead>
            <tr>
                <th class="row-idx">#</th>
                <th>Product</th>
                <th>Brand</th>
                <th>Model</th>
                <th>Variant</th>
                <th>IMEI 1</th>
                <th>IMEI 2</th>
                <th>Status</th>
                <th>Added On</th>
            </tr>
        </thead>
        <tbody>
            @forelse($units as $index => $unit)
                @php $unitProduct = $unit->product; @endphp
                <tr>
                    <td class="row-idx">{{ $index + 1 }}</td>
                    <td><span class="strong">{{ $unitProduct?->name ?? '—' }}</span></td>
                    <td>{{ $unitProduct?->brand?->name ?? '—' }}</td>
                    <td>{{ $unitProduct?->model ?? '—' }}</td>
                    <td>{{ collect([$unitProduct?->storage, $unitProduct?->color])->filter()->implode(' / ') ?: '—' }}</td>
                    <td>
                        @if($unit->imei_1)
                            <span class="code-pill">{{ $unit->imei_1 }}</span>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td>
                        @if($unit->imei_2)
                            <span class="code-pill">{{ $unit->imei_2 }}</span>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td>{{ $unit->status->label() }}</td>
                    <td>{{ $unit->created_at->format('d M Y, h:i A') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="empty-cell">No IMEI units were added to stock in this period.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @if($unitsByProduct->isNotEmpty())
        <p class="strong" style="margin: 18px 0 6px;">Totals by product</p>

        <table>
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Brand</th>
                    <th>Model</th>
                    <th>Variant</th>
                    <th class="num">Units</th>
                    <th class="num">With IMEI</th>
                </tr>
            </thead>
            <tbody>
                @foreach($unitsByProduct as $productUnits)
                    @php $summaryProduct = $productUnits->first()->product; @endphp
                    <tr>
                        <td><span class="strong">{{ $summaryProduct?->name ?? '—' }}</span></td>
                        <td>{{ $summaryProduct?->brand?->name ?? '—' }}</td>
                        <td>{{ $summaryProduct?->model ?? '—' }}</td>
                        <td>{{ collect([$summaryProduct?->storage, $summaryProduct?->color])->filter()->implode(' / ') ?: '—' }}</td>
                        <td class="num">{{ number_format($productUnits->count()) }}</td>
                        <td class="num">{{ number_format($productUnits->filter(fn ($unit) => $unit->hasImei())->count()) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="4">Grand Total</td>
                    <td class="num">{{ number_format($totalUnits) }}</td>
                    <td class="num">{{ number_format($unitsWithImei) }}</td>
                </tr>
            </tfoot>
        </table>
    @endif
</x-report-document>
