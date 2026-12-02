@extends('errors.layout')

@section('kode', '419')
@section('judul', 'Halaman kedaluwarsa')
@section('pesan', 'Sesi kamu berakhir karena terlalu lama tidak aktif. Masuk kembali lalu ulangi langkah terakhir. Data yang belum tersimpan perlu diisi ulang.')
@section('aksi')
    <a class="btn btn-primary" href="{{ url('/login') }}">Masuk kembali</a>
    <a class="btn btn-outline" href="{{ url('/') }}">Kembali ke beranda</a>
@endsection
