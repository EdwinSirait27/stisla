@extends('layouts.app')
@section('title', 'Tambah titik absen')
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    @include('pages.AttendancePoint._styles')
@endpush

@section('main')
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li><a href="{{ route('attendancepoint.index') }}">Attendance Mobile Setting</a></li><li aria-current="page">Tambah</li></ol>
                    <h1 class="pr-title">Tambah titik absen</h1>
                    <p class="pr-lede">Pilih titik di peta, atur radius, lalu pilih karyawan yang boleh absen di sini.</p>
                </div>
            </header>
            @include('pages.AttendancePoint._form')
        </section>
    </div>
@endsection
