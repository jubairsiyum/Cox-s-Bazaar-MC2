@extends('invoices._base')

@php
    $brand = [
        'key' => 'tecno',
        'label' => 'TECNO',
        'accent' => '#0064FE',
        'accent2' => '#0064FE',
        'logo_height' => 22,
        'doc_title' => 'Cash Memo',
        'show_imei_boxes' => false,
    ];
@endphp

@include('invoices.partials._minimal-brand')
