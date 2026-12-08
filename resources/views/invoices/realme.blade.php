@extends('invoices._base')

@php
    $theme = [
        'brand' => 'realme',
        'addr_width' => '215px',
        'vars' => [
            'bg' => 'linear-gradient(118deg, #f2dff1 0%, #f7f4ee 28%, #f2f6dc 62%, #f4e4f2 100%)',
            // ASSUMPTION: printed multi-colour swooshes approximated with gradient bands.
            'art' => 'linear-gradient(160deg, transparent 0 14%, rgba(150,200,90,.5) 14% 17%, rgba(70,130,200,.45) 17% 20%, rgba(244,176,30,.45) 20% 23%, transparent 23%), linear-gradient(20deg, transparent 0 82%, rgba(150,200,90,.5) 82% 87%, rgba(244,176,30,.4) 87% 93%, transparent 93%), radial-gradient(ellipse at 25% 110%, rgba(205,225,150,.7), transparent 55%)',
            'corner' => '#f2ad1f',
            'band' => '#f4b01e',
            'logobd' => '#ffffff',
            'logoc' => '#1b1b1b',
            'logobg' => '#fdf3d6',
            'ttl' => '#1b1b1b',
            'blk' => '#2c56b8',
            'blkc' => '#ffffff',
            'blkst' => '#0e2a6b',
            'ink' => '#4a3a12',
            'mid' => 'linear-gradient(#e8ebc9, #eceed0)',
            'field' => '#eef3c8',
            'fieldbd' => '#9aa56a',
            'head' => '#f2ad1f',
            'headc' => '#1b1b1b',
            'tint' => 'rgba(243,216,241,.85)',
            'accent' => '#f2ad1f',
            'accentc' => '#1b1b1b',
        ],
    ];
@endphp

@section('title', 'Cash Memo '.$invoice_no)
@section('page', '148mm 210mm')

@section('body')
    @include('invoices.partials._store-memo')
@endsection
