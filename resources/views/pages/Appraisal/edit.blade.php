@extends('layouts.app')
@section('title', 'Revisi appraisal')
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    @include('pages.Documenttype._styles')
    @include('pages.BeritaAcara._list_styles')
    @include('pages.Appraisal._styles')
@endpush

@section('main')
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>People</li><li><a href="{{ route('appraisal.index') }}">Appraisal</a></li><li aria-current="page">Revisi</li></ol>
                    <h1 class="pr-title">Revisi appraisal</h1>
                    <p class="pr-lede">Perbaiki lalu ajukan ulang. Nomor revisi sudah naik dan persetujuan dimulai lagi dari langkah pertama.</p>
                </div>
            </header>
            @include('pages.Appraisal._form', ['returned' => $returned ?? null])
        </section>
    </div>
@endsection
