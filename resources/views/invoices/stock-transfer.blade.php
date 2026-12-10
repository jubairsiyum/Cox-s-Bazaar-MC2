@extends('invoices._base')

@section('title', 'Transfer Memo '.($invoice_no ?? ''))
@section('page', '148mm 210mm')

@section('body')
@include('invoices.partials._stock-transfer-document')
@endsection
