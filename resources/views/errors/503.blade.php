@extends('errors.layout')

@section('kode', '503')
@section('judul', 'Sedang dalam pemeliharaan')
@section('pesan', 'Kami sedang melakukan pemeliharaan singkat. Silakan kembali beberapa saat lagi.')
@section('aksi')
    <button type="button" class="btn btn-primary" onclick="location.reload()">Muat ulang</button>
@endsection
