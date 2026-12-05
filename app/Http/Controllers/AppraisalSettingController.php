<?php

namespace App\Http\Controllers;

use App\Models\Appraisal;
use App\Models\AppraisalCategory;
use App\Models\AppraisalFactor;
use App\Models\AppraisalGrade;
use App\Models\AppraisalPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pengaturan appraisal (permission ManageAppraisalSetting, dipasang di route):
 * - Periode: jadwal tanggal mulai s/d selesai dibukanya pembuatan appraisal.
 * - Kategori & faktor: bisa ditambah/diubah/dinonaktifkan. Appraisal yang sudah dibuat menyimpan
 *   salinan faktornya sendiri, jadi perubahan hanya berlaku untuk appraisal baru.
 * - Grade: batas nilai rata-rata untuk kinerja keseluruhan.
 */
class AppraisalSettingController extends Controller
{
    public function index(Request $request)
    {
        $tab = in_array($request->query('tab'), ['periods', 'factors', 'grades'], true) ? $request->query('tab') : 'periods';

        return view('pages.AppraisalSetting.index', [
            'tab'        => $tab,
            'periods'    => AppraisalPeriod::withCount(['appraisals' => fn($q) => $q->where('status', '!=', 'cancelled')])->orderByDesc('start_date')->get(),
            'categories' => AppraisalCategory::with('factors')->orderBy('sort_order')->orderBy('name')->get(),
            'grades'     => AppraisalGrade::ordered(),
        ]);
    }

    // ── Periode ────────────────────────────────────────────────────────

    private function periodData(Request $request, ?AppraisalPeriod $period = null): array
    {
        $v = $request->validate([
            'name'           => 'required|string|max:150',
            'start_date'     => 'required|date',
            'end_date'       => 'required|date|after_or_equal:start_date',
            'effective_date' => 'nullable|date',
            'is_active'      => 'nullable|boolean',
            'note'           => 'nullable|string|max:1000',
        ], [
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ]);
        $v['is_active'] = $request->boolean('is_active');

        // Periode aktif tidak boleh tumpang tindih, supaya hanya ada satu periode yang dibuka
        if ($v['is_active']) {
            $overlap = AppraisalPeriod::where('is_active', true)
                ->when($period, fn($q) => $q->whereKeyNot($period->id))
                ->whereDate('start_date', '<=', $v['end_date'])->whereDate('end_date', '>=', $v['start_date'])
                ->first();
            if ($overlap) {
                throw ValidationException::withMessages(['start_date' => "Tanggal bertabrakan dengan periode aktif \"{$overlap->name}\"."]);
            }
        }

        return $v;
    }

    public function storePeriod(Request $request)
    {
        AppraisalPeriod::create($this->periodData($request));
        return redirect()->route('appraisalsetting.index', ['tab' => 'periods'])->with('success', 'Periode appraisal ditambahkan.');
    }

    public function updatePeriod(Request $request, AppraisalPeriod $period)
    {
        $period->update($this->periodData($request, $period));
        return redirect()->route('appraisalsetting.index', ['tab' => 'periods'])->with('success', 'Periode appraisal diperbarui.');
    }

    public function destroyPeriod(AppraisalPeriod $period)
    {
        if (Appraisal::where('period_id', $period->id)->exists()) {
            return back()->with('error', 'Periode yang sudah punya appraisal tidak bisa dihapus. Nonaktifkan saja.');
        }
        $period->delete();
        return redirect()->route('appraisalsetting.index', ['tab' => 'periods'])->with('success', 'Periode dihapus.');
    }

    // ── Kategori ───────────────────────────────────────────────────────

    private function categoryData(Request $request): array
    {
        $v = $request->validate([
            'name'            => 'required|string|max:150',
            'sort_order'      => 'nullable|integer|min:0|max:9999',
            'supervisor_only' => 'nullable|boolean',
            'is_active'       => 'nullable|boolean',
        ]);
        return [
            'name'            => trim($v['name']),
            'sort_order'      => (int) ($v['sort_order'] ?? 0),
            'supervisor_only' => $request->boolean('supervisor_only'),
            'is_active'       => $request->boolean('is_active'),
        ];
    }

    public function storeCategory(Request $request)
    {
        AppraisalCategory::create($this->categoryData($request));
        return redirect()->route('appraisalsetting.index', ['tab' => 'factors'])->with('success', 'Kategori ditambahkan.');
    }

    public function updateCategory(Request $request, AppraisalCategory $category)
    {
        $category->update($this->categoryData($request));
        return redirect()->route('appraisalsetting.index', ['tab' => 'factors'])->with('success', 'Kategori diperbarui.');
    }

    public function destroyCategory(AppraisalCategory $category)
    {
        // Appraisal lama tetap utuh: nilai disimpan sebagai salinan (appraisal_scores)
        $category->delete();
        return redirect()->route('appraisalsetting.index', ['tab' => 'factors'])->with('success', 'Kategori beserta faktornya dihapus. Appraisal yang sudah dibuat tidak berubah.');
    }

    // ── Faktor ─────────────────────────────────────────────────────────

    private function factorData(Request $request): array
    {
        $v = $request->validate([
            'category_id' => ['required', Rule::exists('appraisal_categories', 'id')],
            'name'        => 'required|string|max:150',
            'description' => 'nullable|string|max:1000',
            'level_1'     => 'required|string|max:500',
            'level_2'     => 'required|string|max:500',
            'level_3'     => 'required|string|max:500',
            'level_4'     => 'required|string|max:500',
            'level_5'     => 'required|string|max:500',
            'weight'      => 'nullable|numeric|min:0.01|max:100',
            'sort_order'  => 'nullable|integer|min:0|max:9999',
            'is_active'   => 'nullable|boolean',
        ], [
            'level_*.required' => 'Isi uraian untuk nilai 1 sampai 5.',
        ]);
        $v['weight'] = $v['weight'] ?? 1;
        $v['sort_order'] = (int) ($v['sort_order'] ?? 0);
        $v['is_active'] = $request->boolean('is_active');
        return $v;
    }

    public function storeFactor(Request $request)
    {
        AppraisalFactor::create($this->factorData($request));
        return redirect()->route('appraisalsetting.index', ['tab' => 'factors'])->with('success', 'Faktor ditambahkan. Berlaku untuk appraisal yang dibuat setelah ini.');
    }

    public function updateFactor(Request $request, AppraisalFactor $factor)
    {
        $factor->update($this->factorData($request));
        return redirect()->route('appraisalsetting.index', ['tab' => 'factors'])->with('success', 'Faktor diperbarui. Berlaku untuk appraisal yang dibuat setelah ini.');
    }

    public function destroyFactor(AppraisalFactor $factor)
    {
        $factor->delete();
        return redirect()->route('appraisalsetting.index', ['tab' => 'factors'])->with('success', 'Faktor dihapus. Appraisal yang sudah dibuat tidak berubah.');
    }

    // ── Grade ──────────────────────────────────────────────────────────

    public function updateGrades(Request $request)
    {
        $v = $request->validate([
            'grades'             => 'required|array|min:1|max:10',
            'grades.*.id'        => ['nullable', Rule::exists('appraisal_grades', 'id')],
            'grades.*.label'     => 'required|string|max:60',
            'grades.*.max_score' => 'required|numeric|min:1|max:5',
        ], [
            'grades.*.label.required'     => 'Nama grade wajib diisi.',
            'grades.*.max_score.required' => 'Batas nilai wajib diisi.',
        ]);

        $rows = collect($v['grades'])->sortBy(fn($g) => (float) $g['max_score'])->values();
        if ($rows->pluck('max_score')->map(fn($m) => (float) $m)->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['grades' => 'Batas nilai tiap grade harus berbeda.']);
        }
        if ((float) $rows->last()['max_score'] < 5) {
            throw ValidationException::withMessages(['grades' => 'Grade terakhir harus berbatas 5.00 supaya semua nilai punya grade.']);
        }

        DB::transaction(function () use ($rows) {
            $keep = [];
            foreach ($rows as $i => $g) {
                $grade = !empty($g['id']) ? AppraisalGrade::find($g['id']) : new AppraisalGrade();
                $grade->fill(['label' => trim($g['label']), 'max_score' => $g['max_score'], 'sort_order' => $i + 1])->save();
                $keep[] = $grade->id;
            }
            AppraisalGrade::whereNotIn('id', $keep)->delete();
        });

        return redirect()->route('appraisalsetting.index', ['tab' => 'grades'])->with('success', 'Grade kinerja keseluruhan disimpan.');
    }
}
