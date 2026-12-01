<table>
    <thead>
        <tr>
            <th class="row-idx">#</th>
            @foreach($columns as $key => $label)
                <th class="{{ $key === 'grand_total' ? 'num' : '' }}">{{ $label }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse($orders as $index => $order)
            <tr>
                <td class="row-idx">{{ $index + 1 }}</td>
                @foreach($columns as $key => $label)
                    <td class="{{ $key === 'grand_total' ? 'num' : '' }}">
                        @switch($key)
                            @case('order_date')
                                {{ $order->order_date->format('d/m/Y H:i') }}
                                @break
                            @case('reference_no')
                                <span class="strong">{{ $order->reference_no }}</span>
                                @break
                            @case('location')
                                {{ $order->location?->name ?? '—' }}
                                @break
                            @case('supplier')
                                {{ $order->supplier?->name ?? '—' }}
                                @break
                            @case('purchase_status')
                                {{ $order->purchase_status->label() }}
                                @break
                            @case('grand_total')
                                <span class="strong">{{ \App\Helpers\Money::format($order->grand_total) }}</span>
                                @break
                            @case('invoicing')
                                {{ $order->invoicingDisplayStatus()[1] }}
                                @break
                            @case('added_by')
                                {{ $order->creator?->name ?? '—' }}
                                @break
                            @default
                                {{ $order->{$key} ?? '—' }}
                        @endswitch
                    </td>
                @endforeach
            </tr>
        @empty
            <tr>
                <td colspan="{{ count($columns) + 1 }}" class="empty-cell">No purchase receipts found.</td>
            </tr>
        @endforelse
    </tbody>
    @if(count($orders) > 0)
        <tfoot>
            <tr>
                <td></td>
                @foreach($columns as $key => $label)
                    @if($loop->first)
                        <td>Totals ({{ count($orders) }} records)</td>
                    @elseif($key === 'grand_total')
                        <td class="num">{{ \App\Helpers\Money::format($reportGrandTotal) }}</td>
                    @else
                        <td></td>
                    @endif
                @endforeach
            </tr>
        </tfoot>
    @endif
</table>
