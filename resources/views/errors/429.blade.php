@extends('errors.layout')

@php
    // Server mengirim header Retry-After (detik) pada respons 429; tampilkan bila ada supaya pengguna tahu harus menunggu berapa lama.
    $tunggu = method_exists($exception, 'getHeaders') ? (int) ($exception->getHeaders()['Retry-After'] ?? 0) : 0;
@endphp

@section('kode', '429')
@section('judul', 'Terlalu banyak permintaan')
@section('pesan')
    Permintaan dikirim terlalu cepat. Tunggu
    @if ($tunggu > 0)
        sekitar {{ $tunggu }} detik
    @else
        sebentar
    @endif
    lalu coba lagi.
@endsection
