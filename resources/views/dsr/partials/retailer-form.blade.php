<form method="POST" action="{{ route('dsrs.customers.quick-create', $dsr) }}" class="rounded-2xl border p-5 space-y-4">
    @csrf
    <div><h2 class="text-lg font-semibold">New retailer encountered</h2><p class="text-sm text-muted">Creates a provisional retailer. The office must verify it before future credit sales.</p></div>
    <input name="name" placeholder="Shop / retailer name" required><input name="mobile" placeholder="Mobile number" required><input name="address" placeholder="Address"><textarea name="note" placeholder="Notes from field visit"></textarea><button class="btn btn-primary">Create provisional retailer</button>
</form>
