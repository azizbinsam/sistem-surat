@extends('errors.layout')

@section('kode', '401')
@section('judul', 'Perlu masuk dulu')
@section('pesan', 'Silakan masuk ke akun kamu untuk melanjutkan.')
@section('aksi')
    <a class="btn btn-primary" href="{{ url('/login') }}">Masuk</a>
    <a class="btn btn-outline" href="{{ url('/') }}">Kembali ke beranda</a>
@endsection
