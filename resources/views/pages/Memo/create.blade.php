@extends('layouts.app')
@section('title', 'Buat ' . strtolower($label))
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    @include('pages.Documenttype._styles')
@endpush

@section('main')
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>Dokumen</li><li><a href="{{ route('memo.index', $type) }}">{{ $label }}</a></li><li aria-current="page">Buat</li></ol>
                    <h1 class="pr-title">{{ 'Buat ' . strtolower($label) }}</h1>
                    <p class="pr-lede">Isi memo, pilih approver sesuai urutan persetujuan, lalu tentukan penerimanya.</p>
                </div>
            </header>
            @include('pages.Memo._form', ['returned' => $returned ?? null])
        </section>
    </div>
@endsection
