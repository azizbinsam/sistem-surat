@extends('errors.layout')

{{-- Cadangan untuk kode 5xx lain yang tidak punya halaman sendiri (mis. 502, 504). --}}
@section('kode', $exception->getStatusCode())
@section('judul', 'Layanan sedang bermasalah')
@section('pesan', 'Server sedang tidak dapat merespons. Coba muat ulang beberapa saat lagi.')
@section('aksi')
    <button type="button" class="btn btn-primary" onclick="location.reload()">Muat ulang</button>
    <a class="btn btn-outline" href="{{ url('/') }}">Kembali ke beranda</a>
@endsection
@section('bantuan', '1')
