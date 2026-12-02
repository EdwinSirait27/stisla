@extends('layouts.app')
@section('title', 'Ubah ' . $sop->code)
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    @include('pages.Documenttype._styles')
    @include('pages.BeritaAcara._list_styles')
    @include('pages.Sop._styles')
@endpush

@section('main')
    @include('pages.Sop._protect', ['guardVersion' => $version])
    <div class="main-content pr sp-guarded">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>Dokumen</li><li><a href="{{ route('sop.index') }}">SOP</a></li><li><a href="{{ route('sop.show', [$sop->id, 'versi' => $version->id]) }}">{{ $sop->code }}</a></li><li aria-current="page">Ubah {{ $version->revision_label }}</li></ol>
                    <h1 class="pr-title">{{ $sop->title }}</h1>
                    <p class="pr-lede"><span class="sp-st is-{{ $version->status }}">{{ $version->status_label }}</span> {{ $sop->code }} {{ $version->revision_label }}{{ $version->status === 'revision' ? '. Perbaiki sesuai catatan approver, lalu ajukan ulang.' : '.' }}</p>
                </div>
            </header>
            @include('pages.Sop._form')
        </section>
    </div>
@endsection
