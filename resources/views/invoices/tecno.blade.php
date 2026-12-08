@extends('invoices._base')

@php
    $theme = [
        'brand' => 'tecno',
        'addr_width' => '100%',
        'vars' => [
            'bg' => 'linear-gradient(#ffffff, #f7fbe9 55%, #e9f3c9)',
            // ASSUMPTION: printed green/yellow swooshes approximated with gradient bands.
            'art' => 'linear-gradient(162deg, transparent 0 18%, rgba(140,198,63,.55) 18% 21%, rgba(255,226,102,.5) 21% 24%, transparent 24%), linear-gradient(18deg, transparent 0 80%, rgba(140,198,63,.55) 80% 86%, rgba(255,226,102,.45) 86% 92%, transparent 92%), radial-gradient(ellipse at 20% 110%, rgba(150,205,80,.55), transparent 55%)',
            'corner' => '#2459c3',
            'band' => '#1d4fae',
            'logobd' => '#ffffff',
            'logoc' => '#ffffff',
            'logobg' => 'transparent',
            'ttl' => '#ffffff',
            'blk' => '#e9a91b',
            'blkc' => '#1b1b1b',
            'blkst' => '#ffffff',
            'ink' => '#1b2a6b',
            'mid' => 'linear-gradient(#d9c8a0, #e3d6b2)',
            'field' => '#e1efb0',
            'fieldbd' => '#9bb05a',
            'head' => '#1f4ba5',
            'headc' => '#ffffff',
            'tint' => 'rgba(240,216,238,.85)',
            'accent' => '#1f4ba5',
            'accentc' => '#ffffff',
        ],
    ];
@endphp

@section('title', 'Cash Memo '.$invoice_no)
@section('page', '148mm 210mm')

@section('body')
    @include('invoices.partials._store-memo')
@endsection
