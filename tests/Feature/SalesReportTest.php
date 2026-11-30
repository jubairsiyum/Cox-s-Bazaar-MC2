<?php

declare(strict_types=1);

use App\Enums\SalesInvoiceStatus;
use App\Models\Customer;
use App\Models\Location;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

/**
 * A posted invoice for the report fixtures.
 */
function reportInvoice(float $total, float $paid, array $attributes = []): SalesInvoice
{
    $invoice = SalesInvoice::factory()->posted()->create(array_merge([
        'location_id' => Location::factory()->create()->id,
    ], $attributes));

    $invoice->update([
        'subtotal' => $total,
        'grand_total' => $total,
        'paid_amount' => $paid,
    ]);

    return $invoice->fresh();
}

it('renders the sales report with totals and the payment breakdown', function () {
    actingAsSuperAdmin();

    reportInvoice(1000, 1000);
    $dueInvoice = reportInvoice(500, 0);

    $this->get(route('reports.sales'))
        ->assertOk()
        ->assertSee('Sales Report')
        ->assertSee('Payment Status Breakdown')
        ->assertSee('Document Status Breakdown')
        ->assertSee($dueInvoice->invoice_no);
});

it('filters the report by date range and payment status', function () {
    actingAsSuperAdmin();

    $paid = reportInvoice(1000, 1000);
    $due = reportInvoice(500, 0);

    $this->get(route('reports.sales', ['payment_status' => 'paid']))
        ->assertOk()
        ->assertSee($paid->invoice_no)
        ->assertDontSee($due->invoice_no);

    $this->get(route('reports.sales', ['date_from' => now()->addDay()->toDateString()]))
        ->assertOk()
        ->assertDontSee($paid->invoice_no)
        ->assertDontSee($due->invoice_no);
});

it('filters the report by outlet location', function () {
    actingAsSuperAdmin();

    $mine = reportInvoice(1000, 500, ['branch_id' => null]);
    $other = reportInvoice(700, 700, ['branch_id' => null]);

    $this->get(route('reports.sales', ['location_id' => 999]))
        ->assertOk()
        ->assertDontSee($mine->invoice_no);

    $this->get(route('reports.sales', ['search' => $other->invoice_no]))
        ->assertOk()
        ->assertSee($other->invoice_no);
});

it('scopes the report to the assigned location for outlet managers', function () {
    $mine = Location::factory()->create();
    $other = Location::factory()->create();

    $myInvoice = reportInvoice(1000, 0, ['location_id' => $mine->id]);
    $otherInvoice = reportInvoice(800, 0, ['location_id' => $other->id]);

    $manager = User::factory()->create(['email_verified_at' => now(), 'branch_id' => $mine->id]);
    $manager->assignRole('Outlet Manager');
    $manager->givePermissionTo(['reports.view', 'sales-invoices.view']);

    $this->actingAs($manager)
        ->get(route('reports.sales'))
        ->assertOk()
        ->assertSee($myInvoice->invoice_no)
        ->assertDontSee($otherInvoice->invoice_no);
});

it('blocks users without report permissions', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole('Storekeeper');

    $this->actingAs($user)->get(route('reports.sales'))->assertForbidden();
});

it('filters the sales report by source, status, and walk-in customer', function () {
    actingAsSuperAdmin();

    $posWalkin = reportInvoice(1200, 1200, [
        'customer_id' => null,
        'sales_order_id' => null,
    ]);
    $orderInvoice = reportInvoice(800, 800, [
        'customer_id' => Customer::factory()->create()->id,
        'sales_order_id' => SalesOrder::factory()->create()->id,
        'status' => SalesInvoiceStatus::Voided,
    ]);

    $this->get(route('reports.sales', ['source' => 'pos', 'customer_id' => 'walkin']))
        ->assertOk()
        ->assertSee($posWalkin->invoice_no)
        ->assertDontSee($orderInvoice->invoice_no);

    $this->get(route('reports.sales', ['source' => 'order', 'status' => 'voided']))
        ->assertOk()
        ->assertSee($orderInvoice->invoice_no)
        ->assertDontSee($posWalkin->invoice_no);
});

it('excludes voided invoices from sales report summary totals', function () {
    actingAsSuperAdmin();

    reportInvoice(1200, 1200);
    reportInvoice(800, 800, ['status' => SalesInvoiceStatus::Voided]);

    $this->get(route('reports.sales'))
        ->assertOk()
        ->assertViewHas('totals', fn (array $totals): bool => $totals['count'] === 2
            && $totals['grand_total'] === 1200.0
            && $totals['paid_amount'] === 1200.0
            && $totals['due_amount'] === 0.0);
});
