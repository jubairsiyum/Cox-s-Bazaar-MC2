@extends('layouts.app')
@section('content')
<div class="p-6 max-w-3xl space-y-6"><h1 class="text-2xl font-semibold">Create DSR Account</h1>
<form method="POST" action="{{ route('dsrs.store') }}" class="space-y-4">@csrf
<label class="block">Representative<select name="user_id" required class="w-full">@foreach($users as $user)<option value="{{ $user->id }}">{{ $user->name }} ({{ $user->email }})</option>@endforeach</select></label>
<label class="block">Settlement frequency<select name="settlement_frequency" required class="w-full"><option value="weekly">Weekly</option><option value="daily">Daily</option></select></label>
<fieldset><legend class="font-semibold">Assigned retailers</legend><div class="grid gap-2 md:grid-cols-2">@foreach($customers as $customer)<label><input type="checkbox" name="customer_ids[]" value="{{ $customer->id }}"> {{ $customer->name }} ({{ $customer->customer_id }})</label>@endforeach</div></fieldset>
<button class="btn btn-primary" type="submit">Create DSR</button></form></div>
@endsection
