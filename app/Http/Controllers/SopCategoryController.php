<?php

namespace App\Http\Controllers;

use App\Models\SopCategory;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Kategori SOP (ManageSop, dibatasi di route). Prefix menentukan nomor SOP berikutnya. */
class SopCategoryController extends Controller
{
    public function index()
    {
        return view('pages.Sop.categories', [
            'categories' => SopCategory::withCount([
                'sops',
                'sops as active_count' => fn($q) => $q->where('status', 'active'),
            ])->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        SopCategory::create($this->validated($request) + ['is_active' => true]);

        return back()->with('success', 'Kategori ditambahkan.');
    }

    public function update(Request $request, SopCategory $category)
    {
        $data = $this->validated($request, $category);
        // Prefix dikunci setelah dipakai: nomor SOP lama tetap, yang baru memakai prefix baru tidak konsisten
        if ($category->sops()->exists()) {
            unset($data['prefix']);
        }
        $category->update($data + ['is_active' => $request->boolean('is_active')]);

        return back()->with('success', 'Kategori diperbarui.');
    }

    public function destroy(SopCategory $category)
    {
        if ($category->sops()->exists()) {
            return back()->with('error', 'Kategori ini dipakai SOP, jadi tidak bisa dihapus. Nonaktifkan saja.');
        }
        $category->delete();

        return back()->with('success', 'Kategori dihapus.');
    }

    private function validated(Request $request, ?SopCategory $category = null): array
    {
        $request->merge(['prefix' => strtoupper(trim((string) $request->input('prefix')))]);

        return $request->validate([
            'name'        => 'required|string|max:100',
            'prefix'      => [$category ? 'nullable' : 'required', 'string', 'max:20', 'regex:/^[A-Z0-9]+$/', Rule::unique('sop_categories', 'prefix')->ignore($category?->id)],
            'description' => 'nullable|string|max:500',
        ], [
            'name.required'   => 'Nama kategori wajib diisi.',
            'prefix.required' => 'Prefix wajib diisi, mis. HR atau OPS.',
            'prefix.regex'    => 'Prefix hanya huruf dan angka, tanpa spasi.',
            'prefix.unique'   => 'Prefix ini sudah dipakai kategori lain.',
        ]);
    }
}
