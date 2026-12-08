@extends('invoices._base')

@php
    $brand = [
        'key' => 'oppo',
        'label' => 'OPPO',
        'accent' => '#008853',
        'accent2' => '#008853',
        'logo_height' => 78,
        'logo_style' => 'margin: -24px 0 -18px;',
        'doc_title' => 'Cash Memo',
        'show_imei_boxes' => true,
    ];
@endphp

@include('invoices.partials._minimal-brand')
