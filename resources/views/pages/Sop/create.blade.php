@extends('layouts.app')
@section('title', 'Buat SOP')
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    @include('pages.Documenttype._styles')
    @include('pages.BeritaAcara._list_styles')
    @include('pages.Sop._styles')
@endpush

@section('main')
    @include('pages.Sop._protect', ['guardVersion' => null])
    <div class="main-content pr sp-guarded">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>Dokumen</li><li><a href="{{ route('sop.index') }}">SOP</a></li><li aria-current="page">Buat</li></ol>
                    <h1 class="pr-title">Buat SOP</h1>
                    <p class="pr-lede">Simpan sebagai draf dulu kalau belum lengkap. SOP baru berlaku setelah disetujui semua approver dan diterbitkan HR.</p>
                </div>
            </header>
            @include('pages.Sop._form')
        </section>
    </div>
@endsection
