@extends('invoices._base')

@php
    $brand = [
        'key' => 'walton',
        'label' => 'WALTON',
        'accent' => '#253289',
        'accent2' => '#E01A27',
        'logo_height' => 38,
        'doc_title' => 'Sales Invoice',
        'show_imei_boxes' => false,
    ];
@endphp

@include('invoices.partials._minimal-brand')
