@extends('invoices._base')

@php
    $brand = [
        'key' => 'realme',
        'label' => 'realme',
        'accent' => '#FFC915',
        'accent2' => '#18181B',
        'logo_height' => 28,
        'doc_title' => 'Cash Memo',
        'show_imei_boxes' => false,
    ];
@endphp

@include('invoices.partials._minimal-brand')
