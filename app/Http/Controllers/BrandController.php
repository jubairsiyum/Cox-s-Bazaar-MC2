<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exports\BrandExport;
use App\Http\Requests\Brand\StoreBrandRequest;
use App\Http\Requests\Brand\UpdateBrandRequest;
use App\Models\Brand;
use App\Services\AuditService;
use App\Services\DuplicateCheckService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BrandController extends Controller
{
    /**
     * Columns that the list can be sorted by.
     *
     * @var array<string>
     */
    protected const SORTABLE = ['name', 'note', 'status'];

    /**
     * Display a listing of brands.
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Brand::class);

        $perPage = (int) $request->input('per_page', 25);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 25;
        }

        $sort = in_array($request->string('sort')->toString(), self::SORTABLE, true)
            ? $request->string('sort')->toString()
            : 'name';
        $direction = $request->string('direction')->toString() === 'desc' ? 'desc' : 'asc';

        $brands = Brand::query()
            ->when($request->filled('search'), fn ($q) => $q->search($request->string('search')->toString()))
            ->orderBy($sort, $direction)
            ->paginate($perPage)
            ->withQueryString();

        return view('brands.index', [
            'brands' => $brands,
            'perPage' => $perPage,
            'sort' => $sort,
            'direction' => $direction,
        ]);
    }

    /**
     * Store a newly created brand in storage.
     */
    public function store(StoreBrandRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $validated['created_by'] = $request->user()->id;
        $validated['status'] = $validated['status'] ?? 'active';

        // Re-using the name of an archived brand restores that record instead
        // of failing on the unique name (products relink to it automatically).
        $reusable = DuplicateCheckService::reusableRecord(Brand::class, $validated);

        if ($reusable instanceof Brand) {
            DuplicateCheckService::purgeTrashConflicts(Brand::class, $validated, $reusable->id);

            $replacedLogo = $reusable->logo;
            $validated['logo'] = $this->storeLogo($request) ?? $replacedLogo;

            $reusable->fill($validated);
            $reusable->restore();

            $this->deleteReplacedLogo($request, ['logo' => $replacedLogo]);

            AuditService::created($reusable, "Brand '{$reusable->name}' restored and updated.");

            return redirect()->route('brands.index')
                ->with('success', "Brand '{$reusable->name}' restored and updated successfully.");
        }

        $validated['logo'] = $this->storeLogo($request);

        $brand = Brand::create($validated);

        AuditService::created($brand, "Brand '{$brand->name}' created.");

        return redirect()->route('brands.index')
            ->with('success', "Brand '{$brand->name}' created successfully.");
    }

    /**
     * Update the specified brand in storage.
     */
    public function update(UpdateBrandRequest $request, Brand $brand): RedirectResponse
    {
        $original = $brand->getOriginal();
        $validated = $request->validated();

        DuplicateCheckService::purgeTrashConflicts(Brand::class, $validated, $brand->id);

        $validated['logo'] = $this->storeLogo($request) ?? $brand->logo;

        $brand->update($validated);

        $this->deleteReplacedLogo($request, $original);

        AuditService::updated($brand, $original, "Brand '{$brand->name}' updated.");

        return redirect()->route('brands.index')
            ->with('success', "Brand '{$brand->name}' updated successfully.");
    }

    /**
     * Remove the specified brand from storage.
     */
    public function destroy(Brand $brand): RedirectResponse
    {
        $this->authorize('delete', $brand);

        $brand->delete();

        AuditService::deleted($brand, "Brand '{$brand->name}' deleted.");

        return redirect()->route('brands.index')
            ->with('success', "Brand '{$brand->name}' deleted successfully.");
    }

    /**
     * Toggle active/inactive status of the specified brand.
     */
    public function toggleStatus(Brand $brand): RedirectResponse
    {
        $this->authorize('toggleStatus', $brand);

        $oldStatus = $brand->status ?? 'active';
        $newStatus = $oldStatus === 'active' ? 'inactive' : 'active';

        $brand->update(['status' => $newStatus]);

        AuditService::log(
            'updated',
            $brand,
            ['status' => $oldStatus],
            ['status' => $newStatus],
            "Brand '{$brand->name}' status changed to {$newStatus}."
        );

        return back()->with('success', "Brand '{$brand->name}' status updated to ".ucfirst($newStatus).'.');
    }

    /**
     * Show clean PDF preview matching the reference layout.
     */
    public function pdfView(Request $request): View
    {
        $this->authorize('viewAny', Brand::class);

        [$columns, $brands] = $this->exportData($request);

        return view('brands.pdf', [
            'brands' => $brands,
            'columns' => $columns,
        ]);
    }

    /**
     * Show clean print layout matching the reference layout.
     */
    public function printView(Request $request): View
    {
        $this->authorize('viewAny', Brand::class);

        [$columns, $brands] = $this->exportData($request);

        return view('brands.print', [
            'brands' => $brands,
            'columns' => $columns,
        ]);
    }

    /**
     * Export brands to Excel or CSV.
     */
    public function export(Request $request, string $format = 'xlsx'): BinaryFileResponse
    {
        $this->authorize('viewAny', Brand::class);

        $search = $request->string('search')->toString();
        $columns = $request->string('columns')->toString();

        $filename = 'brands_'.now()->format('Y-m-d_His').'.'.($format === 'csv' ? 'csv' : 'xlsx');

        return Excel::download(
            new BrandExport($search ?: null, $columns ?: null),
            $filename
        );
    }

    /**
     * Resolve the visible columns and matching brands for PDF / print views.
     *
     * @return array{0: array<string, string>, 1: Collection<int, Brand>}
     */
    private function exportData(Request $request): array
    {
        $search = $request->string('search')->toString();
        $columnsParam = $request->string('columns')->toString();

        $availableColumns = [
            'name' => 'Brands',
            'note' => 'Note',
        ];

        if ($columnsParam !== '') {
            $requested = array_filter(array_map('trim', explode(',', $columnsParam)));
            $columns = [];
            foreach ($requested as $col) {
                if (isset($availableColumns[$col])) {
                    $columns[$col] = $availableColumns[$col];
                }
            }
            if (empty($columns)) {
                $columns = $availableColumns;
            }
        } else {
            $columns = $availableColumns;
        }

        $brands = Brand::query()
            ->when($search !== '', fn ($q) => $q->search($search))
            ->orderBy('name')
            ->get();

        return [$columns, $brands];
    }

    /**
     * Store the uploaded logo and return its public path.
     */
    private function storeLogo(Request $request): ?string
    {
        return $request->hasFile('logo')
            ? $request->file('logo')->store('brand-logos', 'public')
            : null;
    }

    /**
     * Remove the previous logo when a replacement was uploaded.
     *
     * @param  array<string, mixed>  $original
     */
    private function deleteReplacedLogo(Request $request, array $original): void
    {
        $previous = $original['logo'] ?? null;

        if ($previous && $request->hasFile('logo')) {
            Storage::disk('public')->delete($previous);
        }
    }
}
