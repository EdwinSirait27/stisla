<?php

namespace App\Http\Controllers;

use App\Models\Kpi;
use App\Models\KpiPeriod;
use App\Models\KpiScale;
use App\Models\KpiTemplate;
use App\Models\KpiTemplateItem;
use App\Models\Position;
use App\Services\KpiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pengaturan KPI (permission ManageKpiSetting, dipasang di route):
 * - Periode: tanggal bebas (bulanan/kuartalan/tahunan), batas pengisian, batas maksimal capaian.
 * - Template per position: indikator + satuan + arah + bobot (total 100) + target bawaan.
 *   KPI yang sudah dibuat menyimpan salinan indikatornya, jadi perubahan hanya berlaku untuk KPI baru.
 * - Skala: konversi capaian % ke skor 1-5.
 */
class KpiSettingController extends Controller
{
    public function index(Request $request)
    {
        $tab = in_array($request->query('tab'), ['periods', 'templates', 'scales'], true) ? $request->query('tab') : 'periods';
        $templates = KpiTemplate::with(['items', 'position'])->get()->sortBy(fn($t) => $t->position?->name)->values();

        return view('pages.KpiSetting.index', [
            'tab'       => $tab,
            'periods'   => KpiPeriod::withCount(['kpis' => fn($q) => $q->where('status', '!=', 'cancelled')])->orderByDesc('start_date')->get(),
            'templates' => $templates,
            'positions' => Position::whereNotIn('id', $templates->pluck('position_id'))->orderBy('name')->get(['id', 'name']),
            'scales'    => KpiScale::ordered(),
        ]);
    }

    // ── Periode ────────────────────────────────────────────────────────

    private function periodData(Request $request): array
    {
        $v = $request->validate([
            'name'            => 'required|string|max:150',
            'start_date'      => 'required|date',
            'end_date'        => 'required|date|after_or_equal:start_date',
            'submit_until'    => 'required|date|after_or_equal:start_date',
            'achievement_cap' => 'required|integer|min:100|max:300',
            'is_active'       => 'nullable|boolean',
            'note'            => 'nullable|string|max:1000',
        ], [
            'end_date.after_or_equal'     => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            'submit_until.after_or_equal' => 'Batas pengisian tidak boleh sebelum tanggal mulai.',
            'achievement_cap.min'         => 'Batas capaian minimal 100%.',
        ]);
        $v['is_active'] = $request->boolean('is_active');
        return $v;
    }

    public function storePeriod(Request $request)
    {
        KpiPeriod::create($this->periodData($request));
        return redirect()->route('kpisetting.index', ['tab' => 'periods'])->with('success', 'Periode KPI ditambahkan.');
    }

    public function updatePeriod(Request $request, KpiPeriod $period)
    {
        $period->update($this->periodData($request));
        return redirect()->route('kpisetting.index', ['tab' => 'periods'])->with('success', 'Periode KPI diperbarui. KPI yang belum diajukan akan dihitung ulang saat disimpan.');
    }

    public function destroyPeriod(KpiPeriod $period)
    {
        if (Kpi::where('period_id', $period->id)->exists()) {
            return back()->with('error', 'Periode yang sudah punya KPI tidak bisa dihapus. Nonaktifkan saja.');
        }
        $period->delete();
        return redirect()->route('kpisetting.index', ['tab' => 'periods'])->with('success', 'Periode dihapus.');
    }

    // ── Template per position ──────────────────────────────────────────

    private function templateItems(Request $request): array
    {
        $v = $request->validate([
            'note'                   => 'nullable|string|max:1000',
            'is_active'              => 'nullable|boolean',
            'items'                  => 'required|array|min:1|max:30',
            'items.*.name'           => 'required|string|max:150',
            'items.*.description'    => 'nullable|string|max:1000',
            'items.*.unit'           => 'required|string|max:30',
            'items.*.direction'      => ['required', Rule::in(array_keys(KpiTemplateItem::DIRECTIONS))],
            'items.*.weight'         => 'required|numeric|min:0.01|max:100',
            'items.*.default_target' => 'nullable|string|max:30',
        ], [
            'items.required'           => 'Tambahkan minimal satu indikator.',
            'items.*.name.required'    => 'Nama indikator wajib diisi.',
            'items.*.unit.required'    => 'Satuan indikator wajib diisi.',
            'items.*.weight.required'  => 'Bobot indikator wajib diisi.',
        ]);

        $items = array_values(array_map(fn($i) => [
            'name'           => trim($i['name']),
            'description'    => trim((string) ($i['description'] ?? '')) ?: null,
            'unit'           => trim($i['unit']),
            'direction'      => $i['direction'],
            'weight'         => round((float) $i['weight'], 2),
            'default_target' => KpiService::number($i['default_target'] ?? null),
        ], $v['items']));

        $total = round(array_sum(array_column($items, 'weight')), 2);
        if (abs($total - 100) > 0.001) {
            throw ValidationException::withMessages(['items' => "Total bobot harus 100%, sekarang {$total}%."]);
        }
        foreach ($items as $i) {
            if (($i['default_target'] ?? null) !== null && $i['default_target'] < 0) {
                throw ValidationException::withMessages(['items' => "Target bawaan {$i['name']} tidak boleh negatif."]);
            }
        }

        return ['note' => trim((string) ($v['note'] ?? '')) ?: null, 'is_active' => $request->boolean('is_active'), 'items' => $items];
    }

    private function saveItems(KpiTemplate $template, array $items): void
    {
        $template->items()->delete();
        foreach ($items as $i => $item) {
            $template->items()->create($item + ['sort_order' => $i + 1]);
        }
    }

    public function storeTemplate(Request $request)
    {
        $request->validate(['position_id' => ['required', Rule::exists('position_tables', 'id'), Rule::unique('kpi_templates', 'position_id')]], [
            'position_id.required' => 'Pilih position.',
            'position_id.unique'   => 'Position ini sudah punya template KPI.',
        ]);
        $data = $this->templateItems($request);

        DB::transaction(function () use ($request, $data) {
            $template = KpiTemplate::create(['position_id' => $request->input('position_id'), 'note' => $data['note'], 'is_active' => $data['is_active']]);
            $this->saveItems($template, $data['items']);
        });

        return redirect()->route('kpisetting.index', ['tab' => 'templates'])->with('success', 'Template KPI ditambahkan.');
    }

    public function updateTemplate(Request $request, KpiTemplate $template)
    {
        $data = $this->templateItems($request);

        DB::transaction(function () use ($template, $data) {
            $template->update(['note' => $data['note'], 'is_active' => $data['is_active']]);
            $this->saveItems($template, $data['items']);
        });

        return redirect()->route('kpisetting.index', ['tab' => 'templates'])->with('success', 'Template KPI diperbarui. Berlaku untuk KPI yang dibuat setelah ini.');
    }

    public function destroyTemplate(KpiTemplate $template)
    {
        $template->delete();
        return redirect()->route('kpisetting.index', ['tab' => 'templates'])->with('success', 'Template dihapus. KPI yang sudah dibuat tidak berubah.');
    }

    // ── Skala skor ─────────────────────────────────────────────────────

    public function updateScales(Request $request)
    {
        $v = $request->validate([
            'scales'                   => 'required|array|min:2|max:10',
            'scales.*.id'              => ['nullable', Rule::exists('kpi_scales', 'id')],
            'scales.*.label'           => 'required|string|max:60',
            'scales.*.score'           => 'required|integer|min:1|max:5',
            'scales.*.min_achievement' => 'required|numeric|min:0|max:300',
        ], [
            'scales.*.label.required'           => 'Label skala wajib diisi.',
            'scales.*.min_achievement.required' => 'Batas capaian wajib diisi.',
        ]);

        $rows = collect($v['scales'])->sortByDesc(fn($s) => (float) $s['min_achievement'])->values();
        if ($rows->pluck('min_achievement')->map(fn($m) => (float) $m)->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['scales' => 'Batas capaian tiap skala harus berbeda.']);
        }
        if ((float) $rows->last()['min_achievement'] != 0.0) {
            throw ValidationException::withMessages(['scales' => 'Skala terbawah harus mulai dari 0% supaya semua capaian punya skor.']);
        }

        DB::transaction(function () use ($rows) {
            $keep = [];
            foreach ($rows as $s) {
                $scale = !empty($s['id']) ? KpiScale::find($s['id']) : new KpiScale();
                $scale->fill(['label' => trim($s['label']), 'score' => (int) $s['score'], 'min_achievement' => $s['min_achievement']])->save();
                $keep[] = $scale->id;
            }
            KpiScale::whereNotIn('id', $keep)->delete();
        });

        return redirect()->route('kpisetting.index', ['tab' => 'scales'])->with('success', 'Skala skor disimpan. Berlaku untuk perhitungan berikutnya; KPI yang sudah disetujui tidak berubah.');
    }
}
