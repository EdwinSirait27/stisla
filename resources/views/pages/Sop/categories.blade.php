@extends('layouts.app')
@section('title', 'Kategori SOP')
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
                    <ol class="pr-crumbs"><li>Dokumen</li><li><a href="{{ route('sop.index') }}">SOP</a></li><li aria-current="page">Kategori</li></ol>
                    <h1 class="pr-title">Kategori SOP</h1>
                    <p class="pr-lede">Prefix membentuk nomor SOP, mis. prefix HR menghasilkan SOP-HR-001. Prefix dikunci setelah dipakai SOP.</p>
                </div>
            </header>

            @if (session('success'))<p class="bl-notice is-ok" role="status">{{ session('success') }}</p>@endif
            @if (session('error'))<p class="bl-notice is-warn" role="alert">{{ session('error') }}</p>@endif
            @if ($errors->any())<div class="emp-errors" role="alert"><strong>Belum bisa disimpan.</strong><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

            <div class="dt-layout">
                <section class="pr-panel" aria-labelledby="h-list">
                    <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-list">{{ $categories->count() }} kategori</h2><span class="pr-panel-sub">Klik Ubah untuk mengganti nama, deskripsi, atau menonaktifkan.</span></div></div>
                    @if ($categories->isEmpty())
                        <div class="bl-empty"><p>Belum ada kategori. Tambahkan di samping, mis. HR, Operasional, Keuangan.</p></div>
                    @else
                        <div class="sp-table-wrap">
                            <table class="sp-table">
                                <thead><tr><th scope="col">Kategori</th><th scope="col">Prefix</th><th scope="col" class="num">SOP</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Aksi</span></th></tr></thead>
                                <tbody>
                                    @foreach ($categories as $c)
                                        <tr>
                                            <td><strong>{{ $c->name }}</strong>@if ($c->description)<small>{{ $c->description }}</small>@endif</td>
                                            <td><code class="sp-code">SOP-{{ $c->prefix }}-</code></td>
                                            <td class="num">{{ $c->sops_count }}<small>{{ $c->active_count }} berlaku</small></td>
                                            <td><span class="sp-st {{ $c->is_active ? 'is-active' : '' }}">{{ $c->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                                            <td>
                                                <details>
                                                    <summary class="pr-btn pr-btn-sm" style="list-style:none">Ubah</summary>
                                                    <form method="POST" action="{{ route('sop.categories.update', $c->id) }}" class="emp-fields" style="padding:var(--pr-space-sm) 0;min-width:240px">
                                                        @csrf @method('PUT')
                                                        <div class="emp-field"><label for="n-{{ $c->id }}">Nama</label><input type="text" id="n-{{ $c->id }}" name="name" value="{{ $c->name }}" maxlength="100" required class="emp-input"></div>
                                                        @if (!$c->sops_count)
                                                            <div class="emp-field"><label for="p-{{ $c->id }}">Prefix</label><input type="text" id="p-{{ $c->id }}" name="prefix" value="{{ $c->prefix }}" maxlength="20" class="emp-input"></div>
                                                        @endif
                                                        <div class="emp-field"><label for="d-{{ $c->id }}">Deskripsi</label><input type="text" id="d-{{ $c->id }}" name="description" value="{{ $c->description }}" maxlength="500" class="emp-input"></div>
                                                        <label class="dt-check"><input type="checkbox" name="is_active" value="1" @checked($c->is_active)><span><strong>Aktif</strong><small>Kategori nonaktif tidak bisa dipilih untuk SOP baru.</small></span></label>
                                                        <div class="bl-actions"><button type="submit" class="pr-btn pr-btn-sm pr-btn-primary">Simpan</button></div>
                                                    </form>
                                                    @if (!$c->sops_count)
                                                        <form method="POST" action="{{ route('sop.categories.destroy', $c->id) }}" class="sp-del" data-name="{{ $c->name }}">@csrf @method('DELETE')
                                                            <button type="submit" class="sp-link-btn">Hapus kategori</button>
                                                        </form>
                                                    @endif
                                                </details>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>

                <aside class="pr-panel" aria-labelledby="h-new">
                    <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-new">Tambah kategori</h2></div></div>
                    <form method="POST" action="{{ route('sop.categories.store') }}" class="emp-fields">
                        @csrf
                        <div class="emp-field"><label for="new-name">Nama <span class="emp-req" aria-hidden="true">*</span></label><input type="text" id="new-name" name="name" maxlength="100" required class="emp-input" value="{{ old('name') }}" placeholder="Mis. Operasional store"></div>
                        <div class="emp-field"><label for="new-prefix">Prefix <span class="emp-req" aria-hidden="true">*</span></label><input type="text" id="new-prefix" name="prefix" maxlength="20" required class="emp-input" value="{{ old('prefix') }}" placeholder="Mis. OPS" aria-describedby="prefix-help">
                            <span class="emp-help" id="prefix-help">Huruf dan angka saja. Nomor pertama: <code class="sp-code" id="prefix-preview">SOP-OPS-001</code>.</span></div>
                        <div class="emp-field"><label for="new-desc">Deskripsi</label><input type="text" id="new-desc" name="description" maxlength="500" class="emp-input" value="{{ old('description') }}"></div>
                        <div><button type="submit" class="pr-btn pr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> Tambah</button></div>
                    </form>
                </aside>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        const prefix = document.getElementById('new-prefix'), pv = document.getElementById('prefix-preview');
        prefix.addEventListener('input', () => { prefix.value = prefix.value.toUpperCase().replace(/[^A-Z0-9]/g, ''); pv.textContent = `SOP-${prefix.value || 'OPS'}-001`; });
        document.querySelectorAll('.sp-del').forEach(f => f.addEventListener('submit', e => {
            e.preventDefault();
            Swal.fire({ icon: 'warning', title: `Hapus kategori ${f.dataset.name}?`, showCancelButton: true, confirmButtonText: 'Hapus', cancelButtonText: 'Kembali', confirmButtonColor: '#b91c1c' })
                .then(r => { if (r.isConfirmed) HTMLFormElement.prototype.submit.call(f); });
        }));
    </script>
@endpush
