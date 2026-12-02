@extends('errors.layout')

{{-- Cadangan untuk kode 4xx lain yang tidak punya halaman sendiri (mis. 405, 410, 413, 422). --}}
@section('kode', $exception->getStatusCode())
@section('judul', 'Permintaan tidak dapat diproses')
@section('pesan', 'Ada yang salah dengan permintaan yang dikirim. Coba kembali ke beranda lalu ulangi dari awal.')
@section('bantuan', '1')
