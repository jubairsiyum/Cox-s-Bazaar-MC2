<?php

namespace App\Http\Controllers;

use App\Enums\SalesInvoiceStatus;
use App\Models\Brand;
use App\Models\CustomerCollection;
use App\Models\DsrCashDeposit;
use App\Models\DsrProfile;
use App\Models\DsrSettlement;
use App\Models\DsrStockMovement;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Support\SpreadsheetSanitizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FieldRepresentativeReportController extends Controller
{
    private const REPORTS = [
        'sales' => 'Representative sales',
        'brand_sales' => 'Brand-wise representative sales',
        'collections' => 'Representative collections',
        'stock' => 'SR / DSR stock movements',
        'retailer_due' => 'Retailer due invoices',
        'due_aging' => 'Outstanding due aging',
        'cash_in_hand' => 'Cash-in-hand by representative',
        'settlements' => 'Daily / weekly settlements',
        'deposits' => 'Office deposit register',
    ];

    public function index(Request $request): View|StreamedResponse
    {
        $filters = $request->validate([
            'report' => ['nullable', 'in:sales,brand_sales,collections,stock,retailer_due,due_aging,cash_in_hand,settlements,deposits'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'representative_id' => ['nullable', 'integer', 'exists:dsr_profiles,id'],
            'search' => ['nullable', 'string', 'max:100'],
            'territory' => ['nullable', 'string', 'max:150'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'export' => ['nullable', 'in:csv'],
        ]);
        $report = $filters['report'] ?? 'sales';
        $from = $filters['from'] ?? now()->startOfMonth()->toDateString();
        $to = $filters['to'] ?? today()->toDateString();
        $profileScope = DsrProfile::query()
            ->when(! $request->user()->isSuperAdmin() && ! $request->user()->can('dsr.manage'), fn ($query) => $query->where('user_id', $request->user()->id))
            ->when(isset($filters['representative_id']), fn ($query) => $query->whereKey($filters['representative_id']))
            ->when(isset($filters['territory']), fn ($query) => $query->where('territory', $filters['territory']));
        $profileIds = (clone $profileScope)->select('id');
        $query = $this->queryForReport($report, $profileIds, $from, $to, $filters['search'] ?? null, isset($filters['brand_id']) ? (int) $filters['brand_id'] : null);

        if (($filters['export'] ?? null) === 'csv') {
            $headers = $this->headings($report);

            return response()->streamDownload(function () use ($query, $report, $headers): void {
                $stream = fopen('php://output', 'w');
                fputcsv($stream, $headers);

                for ($page = 1; ; $page++) {
                    $results = (clone $query)->paginate(500, ['*'], 'page', $page);
                    foreach ($results as $record) {
                        fputcsv($stream, SpreadsheetSanitizer::sanitizeRow($this->row($report, $record, $to)));
                    }
                    if ($page >= $results->lastPage()) {
                        break;
                    }
                }

                fclose($stream);
            }, "field-{$report}-{$from}-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $records = $query->paginate(25)->withQueryString();
        $rows = $records->getCollection()->map(fn ($record): array => $this->row($report, $record, $to));
        $representatives = $profileScope->with('user')->orderBy('dsr_no')->get();

        return view('field-reports.index', [
            'report' => $report,
            'reportLabel' => self::REPORTS[$report],
            'reports' => self::REPORTS,
            'from' => $from,
            'to' => $to,
            'rows' => $rows,
            'records' => $records,
            'representatives' => $representatives,
            'territories' => DsrProfile::query()->whereIn('id', $profileIds)->whereNotNull('territory')->distinct()->orderBy('territory')->pluck('territory'),
            'brands' => Brand::query()->orderBy('name')->get(['id', 'name']),
            'headings' => $this->headings($report),
        ]);
    }

    /**
     * @param  Builder<DsrProfile>  $profileIds
     * @return Builder<Model>
     */
    private function queryForReport(string $report, Builder $profileIds, string $from, string $to, ?string $search, ?int $brandId): Builder
    {
        return match ($report) {
            'sales' => SalesInvoice::query()->with(['customer', 'representative.user'])
                ->whereIn('dsr_profile_id', $profileIds)->where('status', SalesInvoiceStatus::Posted)
                ->whereBetween('invoice_date', [$from.' 00:00:00', $to.' 23:59:59'])
                ->when($search, fn ($query) => $query->search($search))->orderByDesc('invoice_date'),
            'brand_sales' => SalesInvoiceItem::query()->with(['salesInvoice.customer', 'salesInvoice.representative.user', 'unit.product.brand'])
                ->whereHas('salesInvoice', fn ($invoice) => $invoice->whereIn('dsr_profile_id', $profileIds)->where('status', SalesInvoiceStatus::Posted)->whereBetween('invoice_date', [$from.' 00:00:00', $to.' 23:59:59']))
                ->whereHas('unit.product', fn ($product) => $product->when($brandId, fn ($query) => $query->where('brand_id', $brandId)))
                ->when($search, fn ($query) => $query->where(fn ($filter) => $filter->whereHas('unit.product.brand', fn ($brand) => $brand->where('name', 'like', "%{$search}%"))->orWhereHas('salesInvoice.customer', fn ($customer) => $customer->where('name', 'like', "%{$search}%"))))
                ->orderByDesc('id'),
            'collections' => CustomerCollection::query()->with(['customer', 'dsr.user'])
                ->whereIn('dsr_profile_id', $profileIds)
                ->whereBetween('collection_date', [$from.' 00:00:00', $to.' 23:59:59'])
                ->when($search, fn ($query) => $query->search($search))->orderByDesc('collection_date'),
            'stock' => DsrStockMovement::query()->with(['dsr.user', 'unit.product', 'location'])
                ->whereIn('dsr_profile_id', $profileIds)
                ->whereBetween('movement_date', [$from.' 00:00:00', $to.' 23:59:59'])
                ->when($search, fn ($query) => $query->where(fn ($filter) => $filter->where('issue_reference', 'like', "%{$search}%")->orWhereHas('unit.product', fn ($product) => $product->where('name', 'like', "%{$search}%"))))
                ->orderByDesc('movement_date'),
            'retailer_due' => SalesInvoice::query()->with(['customer', 'representative.user'])
                ->whereIn('dsr_profile_id', $profileIds)->where('status', SalesInvoiceStatus::Posted)->where('due_amount', '>', 0)
                ->whereBetween('invoice_date', [$from.' 00:00:00', $to.' 23:59:59'])
                ->when($search, fn ($query) => $query->whereHas('customer', fn ($customer) => $customer->search($search)))
                ->orderByDesc('due_amount'),
            'due_aging' => SalesInvoice::query()->with(['customer', 'representative.user'])
                ->whereIn('dsr_profile_id', $profileIds)->where('status', SalesInvoiceStatus::Posted)->where('due_amount', '>', 0)
                ->where('invoice_date', '<=', $to.' 23:59:59')
                ->when($search, fn ($query) => $query->whereHas('customer', fn ($customer) => $customer->search($search)))
                ->orderBy('invoice_date'),
            'cash_in_hand' => DsrProfile::query()->with('user')->withSum('cashMovements as cash_held', 'amount')
                ->whereIn('id', $profileIds)
                ->when($search, fn ($query) => $query->whereHas('user', fn ($user) => $user->where('name', 'like', "%{$search}%")))
                ->orderBy('dsr_no'),
            'settlements' => DsrSettlement::query()->with('dsr.user')->whereIn('dsr_profile_id', $profileIds)
                ->whereBetween('period_from', [$from, $to])->orderByDesc('period_from'),
            'deposits' => DsrCashDeposit::query()->with(['dsr.user', 'account'])->whereIn('dsr_profile_id', $profileIds)
                ->whereBetween('deposit_date', [$from.' 00:00:00', $to.' 23:59:59'])
                ->when($search, fn ($query) => $query->where('reference_no', 'like', "%{$search}%"))->orderByDesc('deposit_date'),
        };
    }

    /**
     * @return list<string>
     */
    private function headings(string $report): array
    {
        return match ($report) {
            'sales' => ['Date', 'Representative', 'Territory', 'Retailer', 'Invoice', 'Sale channel', 'Sales value', 'Collected', 'Due'],
            'brand_sales' => ['Date', 'Brand', 'Representative', 'Territory', 'Retailer', 'Invoice', 'Product', 'Quantity', 'Sales value'],
            'collections' => ['Date', 'Representative', 'Territory', 'Retailer', 'Collection', 'Method', 'Reference', 'Amount'],
            'stock' => ['Date', 'Representative', 'Territory', 'Product', 'Movement', 'Quantity', 'Location', 'Issue reference'],
            'retailer_due' => ['Retailer', 'Representative', 'Territory', 'Invoice', 'Date', 'Total', 'Collected', 'Due'],
            'due_aging' => ['Retailer', 'Representative', 'Territory', 'Invoice', 'Invoice date', 'Age days', 'Aging bucket', 'Due'],
            'cash_in_hand' => ['Representative', 'Representative ID', 'Territory', 'Settlement frequency', 'Cash in hand'],
            'settlements' => ['Representative', 'Territory', 'Period', 'Status', 'Issued', 'Sales', 'Collections', 'Deposits', 'Cash held'],
            'deposits' => ['Date', 'Representative', 'Territory', 'Reference', 'Account', 'Amount', 'Status'],
        };
    }

    /**
     * @return list<string|int|null>
     */
    private function row(string $report, object $record, string $asOfDate): array
    {
        return match ($report) {
            'sales' => [$record->invoice_date?->format('Y-m-d H:i'), $record->representative?->user?->name, $record->representative?->territory, $record->customer?->name, $record->invoice_no, $record->sale_channel, $record->grand_total, $record->paid_amount, $record->due_amount],
            'brand_sales' => [$record->salesInvoice?->invoice_date?->format('Y-m-d H:i'), $record->unit?->product?->brand?->name, $record->salesInvoice?->representative?->user?->name, $record->salesInvoice?->representative?->territory, $record->salesInvoice?->customer?->name, $record->salesInvoice?->invoice_no, $record->unit?->product?->name, $record->quantity, $record->subtotal],
            'collections' => [$record->collection_date?->format('Y-m-d H:i'), $record->dsr?->user?->name, $record->dsr?->territory, $record->customer?->name, $record->collection_no, $record->method?->label(), $record->reference_no, $record->amount],
            'stock' => [$record->movement_date?->format('Y-m-d H:i'), $record->dsr?->user?->name, $record->dsr?->territory, $record->unit?->product?->name, $record->type, $record->quantity, $record->location?->name, $record->issue_reference],
            'retailer_due' => [$record->customer?->name, $record->representative?->user?->name, $record->representative?->territory, $record->invoice_no, $record->invoice_date?->format('Y-m-d H:i'), $record->grand_total, $record->paid_amount, $record->due_amount],
            'due_aging' => $this->agingRow($record, $asOfDate),
            'cash_in_hand' => [$record->user?->name, $record->dsr_no, $record->territory, $record->settlement_frequency_label, $record->cash_held ?? '0.00'],
            'settlements' => [$record->dsr?->user?->name, $record->dsr?->territory, $record->period_from?->toDateString().' — '.$record->period_to?->toDateString(), $record->status, $record->issued_value, $record->sold_value, $record->collected_value, $record->deposited_value, $record->cash_held_value],
            'deposits' => [$record->deposit_date?->format('Y-m-d H:i'), $record->dsr?->user?->name, $record->dsr?->territory, $record->reference_no, $record->account?->name, $record->amount, $record->status],
        };
    }

    /**
     * @return list<string|int|null>
     */
    private function agingRow(SalesInvoice $invoice, string $asOfDate): array
    {
        $ageDays = max(0, (int) $invoice->invoice_date->startOfDay()->diffInDays(Carbon::parse($asOfDate)->startOfDay(), false));
        $bucket = match (true) {
            $ageDays <= 30 => '0–30 days',
            $ageDays <= 60 => '31–60 days',
            $ageDays <= 90 => '61–90 days',
            default => '90+ days',
        };

        return [$invoice->customer?->name, $invoice->representative?->user?->name, $invoice->representative?->territory, $invoice->invoice_no, $invoice->invoice_date?->format('Y-m-d'), $ageDays, $bucket, $invoice->due_amount];
    }
}
