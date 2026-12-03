# Implementation Plan: DSR/SR Ledger Polish & Validation

## Project Context
- **Framework**: Laravel 13.17 with PHP 8.3+
- **Build**: Vite + Tailwind CSS 4.0, Alpine.js 3.17
- **Testing**: Pest (via `php artisan test --compact`)
- **Code Style**: Laravel Pint (run `vendor/bin/pint --dirty --format agent` after PHP changes)
- **Frontend**: Run `npm run build` after any JS/Blade changes
- **Verification**: `php artisan test --filter DsrWorkflowTest --compact` covers DSR operations

---

## 1. RETAILER INTEGRATION

### Issue 1.1: Missing UI warning for provisional retailer payment rule
**Priority**: CRITICAL (business logic enforcement)

**Location**: `resources/views/dsr/ledger.blade.php`, line 61
**Problem**: The sales form shows "(Provisional — full payment required)" in the retailer dropdown, but there's no prominent warning BEFORE submission that explains the first-sale-must-be-paid-in-full rule. Users may miss the inline text.

**Fix**: 
- Add an Alpine.js-reactive warning banner in the sales form that:
  - Monitors the selected `customer_id`
  - Shows a yellow warning box when a provisional retailer is selected
  - Displays: "⚠️ This retailer is PROVISIONAL. The first sale MUST be paid in full. Admin verification is required before extending credit on future sales."
  - Shows above the payment section (Step 3)

**Files**: 
- `resources/views/dsr/ledger.blade.php` (or `resources/views/dsr/partials/sale-form.blade.php` if it exists)
- `resources/js/app.js` (update `dsrSaleForm` Alpine component to track `selectedCustomerId` and check provisional status)

**Verification**: 
1. Run `npm run build`
2. Load `/dsrs/{id}/ledger` in browser with developer tools
3. Select a provisional retailer in the sales form
4. Confirm the warning banner appears
5. Run `php artisan test --filter DsrWorkflowTest --compact` to ensure no regressions

---

### Issue 1.2: retailerIsAssigned validation is correct but not obvious in UI
**Priority**: POLISH (clarity improvement)

**Location**: `app/Services/DsrOperationsService.php`, line 339
**Current State**: `retailerIsAssigned()` correctly validates:
- DSR users: only retailers with active assignments in `dsr_retailers` table
- SR users: ANY active retailer (no assignment restriction)

**Problem**: The ledger view doesn't clearly indicate which retailers are "assigned" vs "any active" for the user. The filter dropdown shows all active retailers regardless of DSR/SR type.

**Fix**:
- Update `app/Http/Controllers/DsrController.php`, `ledger()` method (line 141) to add a visual indicator:
  - For DSR profiles: Mark assigned retailers in the dropdown with a visual badge (✓ Assigned)
  - For SR profiles: Show a small info box stating "As an SR, you may work with any active retailer"
- Update the form description text to clarify this distinction

**Files**:
- `app/Http/Controllers/DsrController.php` (lines 141-150, modify customer query to include assignment flag)
- `resources/views/dsr/ledger.blade.php` (lines 61-63, update retailer dropdown to show assignment badge)

**Verification**:
1. Run `npm run build`
2. Test with a DSR profile: confirm only assigned retailers are shown
3. Test with an SR profile: confirm all active retailers are shown with SR info banner
4. Run `php artisan test --filter DsrWorkflowTest --compact`

---

## 2. INVENTORY/STOCK INTEGRATION

### Issue 2.1: Available hand stock IS shown in sale form but NOT in ledger.blade.php
**Priority**: CRITICAL (data consistency)

**Location**: `resources/views/dsr/ledger.blade.php`, lines 61-66
**Problem**: The simple ledger form uses `$units` without the `representative_available` attribute. The detailed form at `resources/views/dsr/partials/sale-form.blade.php` line 46 correctly shows "{{ $unit->representative_available ?? '—' }} available", but the ledger.blade.php version does NOT pass stock data to the Alpine component.

**Current**: 
```blade
<form ... x-data="dsrSaleForm()">
```

**Should be**:
```blade
<form ... x-data="dsrSaleForm(@js($units->mapWithKeys(fn ($unit) => [$unit->id => $unit->representative_available ?? 0])->all()))">
```

**Fix**:
1. In `app/Http/Controllers/DsrController.php`, `ledger()` method (line 141), replace the `Unit::query()->with('product')->orderBy('id')->get()` with the same call used in `operation()` method (line 162): `$this->availableRepresentativeUnits($dsr)`
2. Update the ledger form to pass stock data to Alpine component
3. Update the product dropdown to show available quantity inline

**Files**:
- `app/Http/Controllers/DsrController.php` (line 141, replace units query)
- `resources/views/dsr/ledger.blade.php` (lines 61-66, update Alpine initialization and product dropdown template)

**Verification**:
1. Issue 5 units of a product to a DSR
2. Load `/dsrs/{id}/ledger`
3. Open the sales form
4. Confirm the product dropdown shows "ProductName / UnitID · 5 available"
5. Confirm the quantity input shows "Available: 5" below it when product is selected
6. Run `php artisan test --filter DsrWorkflowTest --compact`

---

### Issue 2.2: Brand restriction enforcement is implemented but not surfaced in UI
**Priority**: POLISH (user experience)

**Location**: `app/Services/DsrOperationsService.php`, line 356
**Current State**: `isBrandAllowed()` correctly enforces brand restrictions when `DsrBrandAssignment` records exist. However, the UI shows ALL units, allowing users to select restricted products and only see the error AFTER submission.

**Fix**:
1. In `app/Http/Controllers/DsrController.php`, `availableRepresentativeUnits()` method (line 584), the brand filtering is already correctly implemented with `whereHas('product', fn ($product) => $product->whereIn('brand_id', $assignedBrandIds))`.
2. The issue is in `ledger()` method: it calls `Unit::query()->with('product')->orderBy('id')->get()` which bypasses brand filtering.
3. Solution: Use `availableRepresentativeUnits()` in the ledger method (same fix as 2.1)

**Files**: Same as Issue 2.1

**Verification**: Same as Issue 2.1, plus test with brand assignments

---

### Issue 2.3: Stock movement locks exist but could be optimized
**Priority**: POLISH (performance optimization)

**Location**: `app/Services/DsrOperationsService.php`, line 219
**Current State**: `consumeForSale()` correctly locks each unit with `Unit::query()->whereKey($item->unit_id)->lockForUpdate()->firstOrFail()` before consuming stock. This prevents race conditions.

**Analysis**: The locking strategy is correct. Each DSR issue/sale locks the unit row, then reads the latest sum from `dsr_stock_movements`. This is the right serialization point.

**No action required** - implementation is correct.

---

### Issue 2.4: StockService integration is correct
**Priority**: ANALYSIS COMPLETE

**Location**: `app/Services/DsrOperationsService.php`, lines 73-74
**Current State**: 
- `StockService::sell()` is called when issuing stock from warehouse to DSR (line 73)
- `StockService::restock()` is called when returning stock to warehouse (line 118)
- Warehouse stock is properly decremented/incremented

**No action required** - integration is correct.

---

## 3. FINANCE INTEGRATION

### Issue 3.1: Cash custody account creation is automatic but naming could be validated
**Priority**: CRITICAL (data integrity)

**Location**: `app/Services/CustomerCollectionService.php`, line 86
**Current State**: Custody account is created with `firstOrCreate(['name' => "Representative Cash Custody — {$profile->dsr_no}"])`. The naming convention is consistent.

**Issue**: If a DSR number is reused (e.g., after deletion and recreation), the same custody account name would be reused. This could cause audit trail confusion.

**Fix**: Add a database constraint and service-level validation:
1. Add a unique database column `dsr_profile_id` to `accounts` table with a unique index for custody accounts
2. Update `CustomerCollectionService::applyAllocations()` to use `firstOrCreate(['name' => ..., 'dsr_profile_id' => $profile->id])`
3. Update `DsrOperationsService::approveDeposit()` to query by `dsr_profile_id` instead of name

**Files**:
- Create migration: `database/migrations/YYYY_MM_DD_add_dsr_profile_id_to_accounts.php`
- `app/Services/CustomerCollectionService.php` (line 86-89)
- `app/Services/DsrOperationsService.php` (line 393)
- `app/Http/Controllers/DsrController.php` (lines 54-55, 180, 489)

**Verification**:
1. Run `php artisan migrate`
2. Create a new DSR, record a sale with payment
3. Confirm the custody account has `dsr_profile_id` populated
4. Run `php artisan test --filter DsrWorkflowTest --compact`

---

### Issue 3.2: Deposits correctly do NOT create revenue transactions
**Priority**: ANALYSIS COMPLETE

**Location**: `app/Services/DsrOperationsService.php`, line 395
**Current State**: `approveDeposit()` creates an `AccountTransfer` from custody account to office account with status `Completed`. No income/revenue transaction is created. This is correct — deposits are custody transfers, not sales.

**No action required** - implementation is correct.

---

### Issue 3.3: SalesInvoice and CustomerCollection allocations are correct
**Priority**: ANALYSIS COMPLETE

**Location**: `app/Http/Controllers/DsrController.php`, line 273
**Current State**: 
- Sales create invoices with `SalesInvoiceService::post()` (line 273)
- Collections create allocations via `CustomerCollectionService::applyAllocations()` (line 338)
- Allocation validation checks invoice due amounts (line 316)

**No action required** - implementation is correct.

---

### Issue 3.4: Missing UI display of current cash held before deposit
**Priority**: CRITICAL (user experience)

**Location**: `resources/views/dsr/ledger.blade.php`, line 85
**Problem**: The deposit form does NOT show the current cash held before submission. Users must calculate manually from collections and previous deposits.

**Current**:
```blade
<form id="cash-actions" method="POST" action="{{ route('dsrs.deposits.store', $dsr) }}" ...>
    <select name="account_id" required>...</select>
    <input name="amount" type="number" min="0.01" step="0.01" placeholder="Amount" required>
```

**Should show**: 
```blade
<div class="rounded bg-blue-50 p-3 mb-3">
    <strong>Current cash held:</strong> @bdt($cashHeld)
    <p class="text-xs text-muted">From sales and collections minus deposits</p>
</div>
```

**Fix**:
1. In `app/Http/Controllers/DsrController.php`, `ledger()` method, add:
   ```php
   $cashHeld = MoneyMath::max('0.00', (string) Account::query()
       ->where('name', "Representative Cash Custody — {$dsr->dsr_no}")
       ->value('current_balance'));
   ```
2. Pass `$cashHeld` to the view
3. Display it in the deposit form

**Files**:
- `app/Http/Controllers/DsrController.php` (line 141, add $cashHeld calculation)
- `resources/views/dsr/ledger.blade.php` (line 85, add cash held display)

**Verification**:
1. Record a sale with payment for a DSR
2. Load `/dsrs/{id}/ledger`
3. Scroll to deposit form
4. Confirm "Current cash held: 100.00" is displayed
5. Run `npm run build` and test in browser

---

## 4. DATA INTEGRITY & VALIDATION

### Issue 4.1: submission_key idempotency is correctly implemented
**Priority**: ANALYSIS COMPLETE

**Location**: Multiple controllers and services
**Current State**:
- Sales: `app/Http/Controllers/DsrController.php`, line 243 - checks `SalesInvoice::withTrashed()->where('submission_key', ...)->lockForUpdate()->first()`
- Collections: line 310 - checks `CustomerCollection::withTrashed()->where('submission_key', ...)->lockForUpdate()->first()`
- Stock issues: line 211 - checks `DsrStockMovement::query()->where('submission_key', ...)->lockForUpdate()->first()`

**Analysis**: All operations correctly check for existing submission_key WITHIN a database transaction WITH row locks. If duplicate found, the existing record is returned without creating a new one.

**No action required** - idempotency is correctly implemented.

---

### Issue 4.2: canOperate() guard is used but not consistently in UI
**Priority**: POLISH (UI consistency)

**Location**: `app/Services/DsrOperationsService.php`, line 329
**Current State**: `canOperate()` checks if DSR status is 'active' and user is active. This is enforced in:
- Sales: line 236 (controller)
- Collections: line 285 (controller)
- Stock issues: line 198 (controller)
- Deposits: line 356 (service)
- Quick customer: line 348 (controller)

**Issue**: The ledger view does NOT show a warning banner when the DSR is inactive. Users see forms but get errors on submission.

**Fix**:
1. In `app/Http/Controllers/DsrController.php`, `ledger()` method, add:
   ```php
   $canOperate = app(DsrOperationsService::class)->canOperate($dsr);
   ```
2. Pass to view
3. Add a dismissible warning banner at the top of the ledger when `!$canOperate`

**Files**:
- `app/Http/Controllers/DsrController.php` (line 141, add canOperate check)
- `resources/views/dsr/ledger.blade.php` (after line 23, add inactive warning banner)

**Verification**:
1. Set a DSR profile status to 'inactive'
2. Load `/dsrs/{id}/ledger`
3. Confirm a red warning banner displays: "⚠️ This representative is inactive. No operations can be performed until reactivated."
4. Run `npm run build` and test

---

### Issue 4.3: Branch/location enforcement is correct
**Priority**: ANALYSIS COMPLETE

**Location**: `app/Http/Controllers/DsrController.php`, line 238
**Current State**: For DSR/SR sales, the code enforces `(int) $data['location_id'] === (int) Location::mainWarehouse()?->id` with a 422 abort if violated.

**Analysis**: This is correctly enforced. Main Warehouse is the only allowed location for field representative sales.

**No action required** - enforcement is correct.

---

### Issue 4.4: Missing validation - duplicate payment reference_no check
**Priority**: CRITICAL (data integrity)

**Location**: `app/Http/Controllers/DsrController.php`, line 319
**Current State**: Collections check for duplicate `reference_no`:
```php
$reference = trim((string) ($data['reference_no'] ?? ''));
if ($reference !== '') {
    abort_if(CustomerCollection::query()->where('reference_no', $reference)->exists(), 422, 'This payment reference has already been used.');
}
```

**Issue**: This check is OUTSIDE the transaction and NOT locked. Two concurrent requests with the same reference could both pass the check and create duplicates.

**Fix**: Move the check INSIDE the transaction after locking:
```php
\DB::transaction(function () use ($data, $dsr, $request): CustomerCollection {
    DsrProfile::query()->whereKey($dsr->id)->lockForUpdate()->firstOrFail();
    
    $reference = trim((string) ($data['reference_no'] ?? ''));
    if ($reference !== '') {
        abort_if(CustomerCollection::withTrashed()->where('reference_no', $reference)->lockForUpdate()->exists(), 422, 'This payment reference has already been used.');
    }
    
    // ... rest of the transaction
});
```

**Files**:
- `app/Http/Controllers/DsrController.php` (lines 310-340, move reference check inside transaction)

**Verification**:
1. Run `php artisan test --filter DsrWorkflowTest --compact`
2. Add a new test case that attempts concurrent collections with the same reference_no
3. Confirm only one succeeds

---

## 5. UI/UX IMPROVEMENTS

### Issue 5.1: Alpine.js components are defined but stock data not passed in ledger
**Priority**: CRITICAL (functional bug)

**Location**: `resources/views/dsr/ledger.blade.php`, line 61
**Problem**: Already covered in Issue 2.1

**Fix**: Same as Issue 2.1

---

### Issue 5.2: Invoice due amounts ARE shown in collection form
**Priority**: ANALYSIS COMPLETE

**Location**: `resources/views/dsr/ledger.blade.php`, line 76
**Current State**: The collection form shows:
```blade
<option value="{{ $invoice->id }}">{{ $invoice->invoice_no }} — {{ $invoice->customer?->name }} — {{ number_format((float) $invoice->due_amount, 2) }} due</option>
```

**No action required** - due amounts are correctly displayed.

---

### Issue 5.3: Layout improvements - information hierarchy
**Priority**: POLISH (user experience)

**Location**: `resources/views/dsr/ledger.blade.php`, entire file
**Problem**: The ledger is a dense, single-column layout mixing:
- Stock status (line 32)
- Stock issue form (line 36)
- Sales form (line 44)
- Deposits (line 68)
- Collections (line 72)
- Retailer onboarding (line 83)
- Sales ledger (line 90)
- Collection ledger (line 97)
- Stock movements (line 104)

**Recommendation**: Group related operations into tabbed sections:
1. **Operations** tab: Sales, Collections, Retailer onboarding
2. **Stock** tab: Current stock, Issue form, Movement history
3. **Cash** tab: Cash held, Deposits, Recent deposits
4. **History** tab: Sales ledger, Collection ledger

**Fix**: 
1. Wrap the content in an Alpine.js tabs component
2. Create 4 tabs with clear labels
3. Move each section into the appropriate tab

**Files**:
- `resources/views/dsr/ledger.blade.php` (entire file restructure)
- `resources/js/app.js` (add tabs Alpine component if not exists)

**Verification**:
1. Run `npm run build`
2. Load `/dsrs/{id}/ledger`
3. Confirm tabs are visible and functional
4. Confirm all operations work in their respective tabs

**Note**: This is a MAJOR refactor. Consider deferring to a separate task if the current layout is acceptable.

---

### Issue 5.4: Missing validation feedback - real-time stock availability
**Priority**: POLISH (user experience)

**Location**: `resources/js/app.js`, line 290
**Current State**: The `dsrSaleForm` Alpine component has `availability(unitId)` method and shows available quantity. However, there's no visual feedback when quantity exceeds available stock BEFORE submission.

**Fix**: 
1. Update the quantity input to show red border when quantity > availability
2. Add a small error message below the input
3. Disable the submit button when any line exceeds available stock

**Files**:
- `resources/js/app.js` (lines 290-312, add validation method)
- `resources/views/dsr/partials/sale-form.blade.php` (line 46, add conditional styling)

**Verification**:
1. Run `npm run build`
2. Issue 5 units to a DSR
3. Load the sales form
4. Select the product and enter quantity 10
5. Confirm red border and "Exceeds available stock (5)" message appears
6. Confirm submit button is disabled

---

## 6. SECURITY & PERMISSIONS

### Issue 6.1: Authorization gates are correct but could be more granular
**Priority**: ANALYSIS COMPLETE

**Location**: `app/Policies/DsrProfilePolicy.php`, lines 17-19
**Current State**: The `view()` policy allows:
- Super admin
- Users with 'dsr.manage' permission
- Users with 'dsr-settlements.manage' permission
- The DSR's own user

**Analysis**: This is correct. The policy is appropriately permissive for viewing while restrictive for modifications.

**No action required** - authorization is correct.

---

### Issue 6.2: authorizeRepresentativeAction is correct
**Priority**: ANALYSIS COMPLETE

**Location**: `app/Http/Controllers/DsrController.php`, line 561
**Current State**: `authorizeRepresentativeAction()` ensures:
- Representatives can only operate their own profile
- Users with management permissions can operate any profile
- Throws 403 otherwise

**No action required** - authorization is correct.

---

### Issue 6.3: Missing audit log for stock adjustments
**Priority**: POLISH (audit trail completeness)

**Location**: `app/Http/Controllers/DsrController.php`, line 230
**Current State**: Stock adjustments (adjustment_in, adjustment_out) are logged with:
```php
AuditService::log('approved', $dsr, [], ['movement' => $validated['movement'], 'items' => $validated['items']], 'Authorized representative stock adjustment recorded.');
```

**Analysis**: This is correct and comprehensive. The audit log captures the adjustment type, items, and reason.

**No action required** - audit logging is correct.

---

## Summary of Critical Issues

1. **Issue 2.1** - Available stock not shown in ledger sales form (CRITICAL)
2. **Issue 3.1** - Custody account naming could be validated with dsr_profile_id (CRITICAL)
3. **Issue 3.4** - Current cash held not displayed before deposit (CRITICAL)
4. **Issue 4.2** - No UI warning when DSR is inactive (POLISH but important)
5. **Issue 4.4** - Duplicate reference_no check not properly locked (CRITICAL)
6. **Issue 1.1** - Missing prominent provisional retailer warning (CRITICAL)

## Implementation Order (by dependency)

1. **Issue 3.1** - Add dsr_profile_id to accounts (database migration, affects multiple files)
2. **Issue 4.4** - Fix reference_no duplicate check race condition (backend only)
3. **Issue 2.1** - Fix available stock display in ledger (backend + frontend)
4. **Issue 3.4** - Add cash held display (backend + frontend)
5. **Issue 4.2** - Add inactive DSR warning banner (backend + frontend)
6. **Issue 1.1** - Add provisional retailer payment warning (frontend only)
7. **Issue 5.4** - Add real-time stock validation feedback (frontend only)
8. **Issue 5.3** - Tabbed layout refactor (frontend only, OPTIONAL)

---

## Verification Commands

After each change:
```bash
# Format PHP code
vendor/bin/pint --dirty --format agent

# Build frontend assets
npm run build

# Run tests
php artisan test --filter DsrWorkflowTest --compact

# Full test suite (if time permits)
php artisan test --compact
```

---

**End of Plan**
