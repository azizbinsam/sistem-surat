@extends('errors.layout')

@section('kode', '500')
@section('judul', 'Terjadi kesalahan di server')
@section('pesan', 'Maaf, ada masalah di sisi kami. Coba muat ulang beberapa saat lagi. Kalau masih terjadi, hubungi admin.')
@section('aksi')
    <button type="button" class="btn btn-primary" onclick="location.reload()">Muat ulang</button>
    <a class="btn btn-outline" href="{{ url('/') }}">Kembali ke beranda</a>
@endsection
@section('bantuan', '1')
