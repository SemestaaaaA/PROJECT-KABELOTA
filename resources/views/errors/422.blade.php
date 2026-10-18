@extends('errors.shell')
@section('code', '422')
@section('heading', 'Permintaan tidak bisa diproses')
@section('message', ($exception ?? null)?->getMessage() ?: 'Data yang dikirim tidak bisa diproses. Muat ulang halaman lalu coba lagi.')
@section('actions')
    <a class="btn btn-accent" href="{{ url()->previous() !== url()->current() ? url()->previous() : '/' }}">Kembali</a>
    <a class="btn btn-line" href="/">Ke beranda</a>
@endsection
