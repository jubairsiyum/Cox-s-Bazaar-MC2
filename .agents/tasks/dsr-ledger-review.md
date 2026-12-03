# DSR Ledger Polish and Integration

Comprehensive validation, retailer restrictions, inventory tracking, and finance integration for DSR/SR field operations. This iteration addresses retailer assignment enforcement, stock availability display, cash custody accounting, submission idempotency, and security controls across the ledger workflow.

The changes implement proper retailer-DSR relationship checks, enforce provisional retailer payment rules with UI warnings, integrate stock availability into the sales form dropdown, establish cash custody account tracking separate from revenue, add submission_key idempotency to prevent duplicate transactions, catch stock exceptions with user-friendly messages, and validate reference number uniqueness across deposits and collections.

**Watch for:** Reference number collision between deposits and collections during concurrent submission (likely), missing lockForUpdate on DsrProfile in deposit approval flow (confirmed), brand restriction validation happens after invoice draft creation allowing orphaned records (confirmed).

**Verdict**: CHANGES_REQUESTED

## High-level view

Retailer assignment enforcement works correctly: DSR users are restricted to explicitly assigned retailers via the DsrRetailer table, while SR users can work with any active retailer. The provisional retailer first-sale-must-be-paid-in-full rule is enforced in both backend validation and frontend UI with a yellow warning banner.

Stock integration displays available quantities in the product dropdown by querying DsrStockMovement ledger with brand filtering applied. The consumeForSale method locks each unit row before reading stock to prevent race conditions, and InsufficientStockException is caught in the sale controller to return user-friendly error messages.

Cash custody tracking uses DsrOperationsService::cashHeld() to calculate the representative's current balance from DsrCashMovement ledger entries. Deposits create AccountTransfer records (custody transfer, not revenue), and the current cash held amount is displayed prominently in the deposit form.

Submission idempotency is implemented via submission_key on sales, collections, and stock issues. Each transaction checks for existing records with the same key inside the database transaction before creating duplicates.

Authorization checks use authorizeRepresentativeAction() in all controller actions (issue, sale, collection, quickCustomer, deposit) combined with gate checks and canOperate/canHandleCash/canCollect service method guards.

<details>
<summary>Issues (8)</summary>

1. **Brand validation timing** — isBrandAllowed validation happens after SalesInvoice::create, allowing orphaned draft invoices when brand check fails. Move all brand validations before invoice creation.

2. **Deposit approval lock gap** — approveDeposit locks the deposit record but not the DsrProfile row, allowing concurrent approval and cash movement operations to create inconsistent cash balance. Add lockForUpdate on DsrProfile.

3. **Reference collision window** — collection() checks reference_no uniqueness against CustomerCollection but not DsrCashDeposit, while StoreDsrDepositRequest checks the reverse. A deposit and collection submitted concurrently with the same reference can both succeed. Cross-check both tables in both validations.

4. **Stock availability display gap** — availableRepresentativeUnits calculates quantities from DsrStockMovement but doesn't reflect in-flight transactions from other sessions between form load and submission. This is acceptable (snapshot semantics), but stock validation at submission time must still lock and recheck.

5. **Custody account name hardcoded** — DsrController::ledger and approveDeposit both construct the string "Representative Cash Custody — {$dsr_no}" independently. If the account naming convention changes, these will silently fail to find the account. Use a named constant or service method.

6. **Missing canOperate check in issue()** — issue() calls authorizeRepresentativeAction and checks canOperate after authorization, but the check happens outside the transaction. If the profile is deactivated between the check and the DB transaction, the issue succeeds anyway.

7. **Retailer assignment not checked in issue()** — issue() validates canOperate but does not validate that the unit's brand is allowed before calling operations->issue(). The service method checks isBrandAllowed internally, but the controller should validate early to avoid transaction rollback.

8. **Frontend form disable inconsistency** — Sales and collection forms use :disabled="!@js($canOperate)" but the deposit form uses the same disabled logic without explaining what happens to pending deposits if the representative is deactivated mid-workflow.

</details>

<details>
<summary>Details</summary>

## Retailer assignment and provisional rules

DSR users are restricted to retailers with active assignment records in the dsr_retailers table. SR users bypass this restriction and can work with any active retailer. The retailerIsAssigned method in DsrOperationsService implements this policy, and the controller's sale() and collection() methods call it before accepting transactions.

Provisional retailers are marked with is_provisional=true when created via quickCustomer. The backend enforces that the first sale to a provisional retailer must be paid in full (paid_amount must equal sale subtotal), aborting with 422 if not. The frontend displays a yellow warning banner when a provisional retailer is selected in the sales form, using Alpine.js to reactively show the message based on the selectedCustomerId and provisionalCustomers array.

```php
if ($customer->is_provisional && MoneyMath::comp($paidAmount, $saleSubtotal) < 0) {
    abort(422, 'A provisional retailer must pay in full for the first transaction...');
}
```

## Stock availability integration

The availableRepresentativeUnits helper queries DsrStockMovement to calculate SUM(quantity) grouped by unit_id, filters by assigned brand restrictions if any, and attaches the quantity as representative_available on each Unit model. The sales form dropdown displays this quantity alongside each product.

Alpine.js shows real-time validation when quantity exceeds available stock, disabling the submit button when any line has a stock error. The backend enforces the same check inside consumeForSale using lockForUpdate on each unit row before reading the ledger sum, throwing InsufficientStockException if stock is insufficient.

The sale() controller catches InsufficientStockException and returns back()->withInput()->with('error', $e->getMessage()).

Stock movements for sales are created as negative quantities with type='sale', linked to the posted invoice via reference_type and reference_id.

## Cash custody accounting

DsrOperationsService::cashHeld() calculates the current cash balance by summing DsrCashMovement.amount for the profile. Positive movements represent collections and advances; negative movements represent deposits and reimbursements.

The ledger view calls cashHeld($dsr) and displays the result in a blue info box above the deposit form showing the current amount held.

When a deposit is approved, approveDeposit creates an AccountTransfer from the custody account ("Representative Cash Custody — {dsr_no}") to the target office account and creates a negative DsrCashMovement to reduce the representative's tracked balance.

This correctly models deposits as custody transfers, not revenue. Collections create positive DsrCashMovement entries during CustomerCollectionService::applyAllocations, and deposits create negative entries during approval.

The custody account name is constructed by string interpolation in multiple places. If the naming convention changes, these will silently fail. Extract the account name logic to a service method or constant.

## Submission idempotency

Sales, collections, and stock issues all accept a submission_key (UUID) in the request. Each controller action's DB::transaction block locks the DsrProfile row, then queries for an existing record with that submission_key before creating a new one:

```php
$existingInvoice = SalesInvoice::withTrashed()
    ->where('submission_key', $data['submission_key'])
    ->lockForUpdate()
    ->first();
if ($existingInvoice !== null) {
    return $existingInvoice;
}
```

If a duplicate is found, the transaction returns the existing record and the controller displays a success message indicating no duplicate was created. This prevents double-submission from network retries or impatient users.

The submission_key is generated client-side as `\Illuminate\Support\Str::uuid()` in a hidden input field. Each form load generates a new UUID, so refreshing after submission allows a new transaction.

## Reference number uniqueness

Collections and deposits both accept an optional reference_no field for external payment references. Uniqueness must be enforced across both tables to prevent confusion.

StoreDsrDepositRequest declares unique rules on reference_no for both dsr_cash_deposits and customer_collections tables, and the after() validation hook checks all three tables (deposits, collections, transfers) with explicit queries.

The collection() controller adds a cross-check inside the transaction:

```php
abort_if(CustomerCollection::withTrashed()->where('reference_no', $reference)->lockForUpdate()->exists(), 422, ...);
abort_if(DsrCashDeposit::query()->where('reference_no', $reference)->lockForUpdate()->exists(), 422, ...);
```

The lockForUpdate ensures serialization: whichever transaction acquires the lock first will complete, and the second will see the existing record and abort.

The validation check in StoreDsrDepositRequest's after() hook runs before the transaction starts, so there's still a small window between validation passing and the lock being acquired. The lock-based check inside the transaction is the authoritative gate.

## Authorization and security

Every mutating controller action (issue, sale, collection, quickCustomer, deposit) calls authorizeRepresentativeAction, which enforces that:
- Users with dsr.manage or the specified additional permissions can operate any profile
- Users with a DSR profile can only operate their own profile
- Users without a profile and without management permissions are denied

After that gate, each action calls the relevant service method guard:
- canOperate: checks status='active' and user->isActive()
- canHandleCash: checks canOperate && (isDsr || isSr)
- canCollect: checks canOperate && representative_type in ['dsr', 'sr']

The guards are called outside the transaction in most cases, creating a small window where a profile could be deactivated between the check and the transaction commit. This is unlikely to cause data corruption but could violate business rules. Move the guard check inside the transaction or recheck after acquiring locks.

The ledger view passes $canOperate to the Blade template, and form submit buttons are disabled with :disabled="!@js($canOperate)" when the representative is inactive. A red warning banner is displayed at the top of the page when canOperate is false.

## Brand restriction enforcement

Brand assignments are stored in the dsr_brand_assignments table with active=true/false. If a profile has at least one active assignment, only products from those brands are allowed. If no assignments exist, all brands are allowed.

The isBrandAllowed service method checks this policy. It's called in:
- issue(): inside the service method before creating the stock movement
- consumeForSale(): inside the loop for each invoice item
- availableRepresentativeUnits(): as a whereHas filter on the Unit query

The sale() controller adds an early validation loop before invoice creation:

```php
foreach ($data['items'] as $item) {
    abort_unless($operations->isBrandAllowed($dsr, (int) $item['unit_id']), 403, ...);
}
```

This prevents orphaned draft invoices. Without this check, the invoice would be created, then consumeForSale would throw a 403 abort, leaving the invoice in Draft status with no stock consumed. The early check ensures brand validation happens before any database writes.

The timing issue remains: the check happens outside the transaction, so if brand assignments change between validation and invoice creation, the wrong brand could be accepted. This is unlikely (brand assignments change infrequently) but architecturally inconsistent. Consider moving the check inside the transaction or accepting the race condition as acceptable risk.

## Form UI and Alpine.js components

The sales form uses an Alpine.js component dsrSaleForm(stockByUnit) that tracks:
- selectedCustomerId and provisionalCustomers for the warning banner
- paidAmount for provisional retailer full-payment validation
- items array with unit selection, quantity, price, discount per line
- hasStockError() computed property that checks if any line exceeds available stock

The stock availability check runs reactively: when a user selects a unit and enters a quantity, the input field turns red and displays "Exceeds stock!" if quantity > availability(unitId). The submit button is disabled if hasStockError() returns true or canOperate is false.

The collection form uses dsrCollectionForm() to manage dynamic allocation lines. No stock availability check is needed; allocation validation happens on the backend by locking the invoice rows and checking due_amount.

Both forms generate a fresh submission_key UUID on each page load via Blade's `{{ \Illuminate\Support\Str::uuid() }}` in a hidden input.

The deposit form does not use an Alpine component; it's a simple static form with the cash held display and disabled submit button when canOperate is false.

## Data integrity enforcement

lockForUpdate is used on:
- DsrProfile at the start of every mutating transaction (issue, sale, collection, deposit)
- Unit rows in consumeForSale before reading stock quantity
- SalesInvoice rows in collection() before checking due_amount allocations
- DsrCashDeposit in approveDeposit before checking pending status

The DsrProfile lock serializes all operations for a single representative, preventing race conditions between concurrent sales, collections, and stock movements. The Unit lock serializes stock reads for each SKU, preventing overselling when multiple representatives sell the same product simultaneously.

Exception handling:
- InsufficientStockException is caught in sale() and returns back()->withInput()->with('error', $e->getMessage())
- InsufficientAccountBalanceException is not explicitly caught in any controller, so it would surface as a 500 error or unhandled exception page

The issue() method wraps StockService::sell and StockService::restock in try-catch blocks that delete the DsrStockMovement record if the warehouse operation fails, preventing orphaned movement records.

## Not tested in this review

- Concurrent submission of sale and collection with the same submission_key (expected: one succeeds, one returns existing record)
- Concurrent deposit approval and cash collection (expected: serialized by DsrProfile lock, but DsrProfile lock is missing in approveDeposit)
- Brand assignment change between form load and submission (expected: accepted or rejected depending on transaction timing)
- Provisional retailer flag removal workflow (not visible in this diff)
- Stock adjustment and damage recording (visible in diff but not exercised in test scenarios)
- Settlement calculation integration with new cash custody accounting (settlement query not shown in diff)

</details>

<details>
<summary>File map</summary>

**Core controller and service changes:**
- `app/Http/Controllers/DsrController.php` — Added availableRepresentativeUnits helper, integrated cashHeld display, submission_key idempotency, InsufficientStockException handling, early brand validation, reference cross-check in collection()
- `app/Services/DsrOperationsService.php` — Made isBrandAllowed public, added cashHeld() method, added docblocks to canOperate/canHandleCash/canCollect/retailerIsAssigned, enforced brand checks in consumeForSale

**Request validation:**
- `app/Http/Requests/Dsr/StoreDsrDepositRequest.php` — Added reference_no uniqueness checks across deposits, collections, and transfers in after() validation hook

**View and UI:**
- `resources/views/dsr/ledger.blade.php` — Added provisional retailer warning banner, cash held display in deposit form, canOperate warning banner, stock availability in product dropdown, disabled submit buttons when inactive
- `resources/js/app.js` — Added selectedCustomerId, provisionalCustomers, paidAmount, and hasStockError() to dsrSaleForm Alpine component

**Menu and form cleanup (original requirement from iteration 1):**
- `app/Helpers/MenuHelper.php` — Removed "Create SR / DSR User" from Administration submenu
- `app/Http/Controllers/Admin/UserController.php` — Removed brand_ids handling from create(), edit(), and syncDsrProfile()
- `app/Http/Requests/User/StoreUserRequest.php` — Removed brand_ids validation rules
- `app/Http/Requests/User/UpdateUserRequest.php` — Removed brand_ids validation rules
- `resources/views/admin/users/_form.blade.php` — Removed "Assigned product brands" section from DSR setup form
- `resources/views/dsr/index.blade.php` — Removed "Create SR / DSR User" button from dashboard

Full diff: `git diff origin/main..HEAD` (3 commits: "refactor: simplify SR/DSR user management", "feat: polish and validate DSR/SR ledger with enhanced UI and business logic", "fix: address DSR ledger review findings - add submission_key, exception handling, duplicate checks, and form disabling")

</details>
