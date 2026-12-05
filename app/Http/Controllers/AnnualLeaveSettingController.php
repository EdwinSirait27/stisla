<?php

namespace App\Http\Controllers;

use App\Models\AnnualLeaveSetting;
use App\Models\Employee;
use App\Models\Grading;
use App\Models\Leavebalance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Activitylog\Models\Activity;

/**
 * Pengaturan Annual Leave: jatah hari (biasa & grading terpilih), masa kerja minimal, dan status kepegawaian
 * yang tidak diberi jatah. Dipakai command leave:anniversary (GiveAnnualLeave).
 *
 * Akses: ManageAnnualLeaveSetting (route group di web.php).
 */
class AnnualLeaveSettingController extends Controller
{
    private const FIELDS = [
        'regular_days'      => 'Jatah karyawan',
        'grading_days'      => 'Jatah grading terpilih',
        'grading_ids'       => 'Grading terpilih',
        'min_tenure_months' => 'Masa kerja minimal',
        'excluded_statuses' => 'Status tanpa jatah',
    ];

    public function index()
    {
        $setting = AnnualLeaveSetting::current();
        $year = now()->year;

        // Bahan pratinjau di halaman (dihitung ulang di browser saat angka diubah): tanpa nama karyawan
        $hasBalance = Leavebalance::where('leave_type_id', AnnualLeaveSetting::LEAVE_TYPE_ID)
            ->where('year', $year)->pluck('employee_id')->flip();
        $employees = Employee::query()
            ->whereNull('deleted_at')->where('status', 'Active')
            ->orderBy('employee_name')
            ->get(['id', 'employee_name', 'employee_pengenal', 'status_employee', 'grading_id', 'join_date'])
            ->map(fn($e) => [
                // n: nama untuk alat "Cek satu karyawan"; sisanya untuk pratinjau dampak
                'n' => trim($e->employee_name . ($e->employee_pengenal ? " ({$e->employee_pengenal})" : '')),
                's' => $e->status_employee ? strtoupper($e->status_employee) : null,
                'g' => $e->grading_id,
                'j' => ($raw = $e->getRawOriginal('join_date')) ? substr((string) $raw, 0, 10) : null,
                'h' => $hasBalance->has($e->id),
            ])
            ->values();

        // Grading berurutan dari level teratas, dengan jumlah karyawan aktif per grading
        $perGrading = $employees->countBy('g');
        $gradings = Grading::get(['id', 'grading_name', 'grading_code', 'level'])
            ->sortBy(fn($g) => (int) $g->level)
            ->map(fn($g) => ['id' => $g->id, 'name' => $g->grading_name, 'code' => $g->grading_code, 'active' => $perGrading->get($g->id, 0)])
            ->values();

        $balances = Leavebalance::where('leave_type_id', AnnualLeaveSetting::LEAVE_TYPE_ID)->where('year', $year)
            ->selectRaw('COUNT(*) as people, COALESCE(SUM(balance_days), 0) as days_left')->first();

        $history = collect();
        try {
            $history = Activity::where('log_name', 'annual_leave_setting')->with('causer.employee:id,employee_name')->latest()->limit(10)->get();
        } catch (\Throwable $e) {
            // tabel activity_log belum ada
        }

        return view('pages.AnnualLeaveSetting.index', [
            'setting'   => $setting,
            'saved'     => $setting->exists,
            'labels'    => self::FIELDS,
            'statuses'  => AnnualLeaveSetting::STATUS_OPTIONS,
            'gradings'  => $gradings,
            'noGrading' => $employees->whereNull('g')->count(),
            'employees' => $employees,
            'balances'  => $balances,
            'year'      => $year,
            'history'   => $history,
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'regular_days'        => 'required|numeric|between:0,60|multiple_of:0.5',
            'grading_days'        => 'required|numeric|between:0,60|multiple_of:0.5',
            'grading_ids'         => 'nullable|array',
            'grading_ids.*'       => 'string|exists:grading,id',
            'min_tenure_months'   => 'required|integer|between:0,60',
            'excluded_statuses'   => 'nullable|array',
            'excluded_statuses.*' => ['string', Rule::in(array_keys(AnnualLeaveSetting::STATUS_OPTIONS))],
        ], [
            '*.required'            => 'Wajib diisi.',
            '*.integer'             => 'Harus angka bulat.',
            '*.numeric'             => 'Harus angka.',
            '*.between'             => 'Harus antara :min dan :max.',
            '*.multiple_of'         => 'Harus kelipatan 0,5 hari.',
            'excluded_statuses.*.in' => 'Status kepegawaian tidak dikenal.',
            'grading_ids.*.exists'   => 'Grading tidak ditemukan, muat ulang halaman.',
        ], self::FIELDS);

        foreach (['excluded_statuses', 'grading_ids'] as $list) {
            $data[$list] = array_values(array_unique($data[$list] ?? []));
            sort($data[$list]);
        }

        $changes = DB::transaction(function () use ($data) {
            $setting = AnnualLeaveSetting::lockForUpdate()->find(1) ?? new AnnualLeaveSetting(AnnualLeaveSetting::DEFAULTS);
            $setting->id = 1;
            $old = $setting->exists ? $setting->only(array_keys(self::FIELDS)) : AnnualLeaveSetting::DEFAULTS;
            $oldLists = [];
            foreach (['excluded_statuses', 'grading_ids'] as $list) {
                $oldLists[$list] = $old[$list] ?? [];
                sort($oldLists[$list]);
            }

            $setting->fill($data + ['updated_by' => auth()->id()])->save();

            $changes = [];
            foreach (['regular_days', 'grading_days', 'min_tenure_months'] as $key) {
                if ((float) $old[$key] !== (float) $setting->{$key}) {
                    $changes[$key] = ['old' => (float) $old[$key], 'new' => (float) $setting->{$key}];
                }
            }
            foreach (['excluded_statuses', 'grading_ids'] as $list) {
                if ($oldLists[$list] !== $data[$list]) {
                    $changes[$list] = ['old' => $oldLists[$list], 'new' => $data[$list]];
                }
            }

            if ($changes) {
                // Grading dicatat dengan namanya supaya riwayat terbaca walau ID-nya panjang
                $names = Grading::get(['id', 'grading_name', 'level'])->sortBy(fn($g) => (int) $g->level)->pluck('grading_name', 'id');
                $order = $names->keys()->flip();
                $text = fn($v) => is_array($v) ? ($v ? collect($v)->sortBy(fn($x) => $order[$x] ?? 99)->map(fn($x) => $names[$x] ?? $x)->implode(', ') : 'tidak ada') : AnnualLeaveSetting::num($v);
                activity('annual_leave_setting')->causedBy(auth()->user())->performedOn($setting)->event('updated')
                    ->withProperties([
                        'old'        => array_map(fn($c) => $c['old'], $changes),
                        'attributes' => array_map(fn($c) => $c['new'], $changes),
                    ])
                    ->log('Pengaturan Annual Leave diubah: ' . collect($changes)->map(
                        fn($c, $key) => self::FIELDS[$key] . ' ' . $text($c['old']) . ' → ' . $text($c['new'])
                    )->implode('; '));
            }

            return $changes;
        });

        AnnualLeaveSetting::forgetCurrent();

        return redirect()->route('annualleavesetting.index')->with(
            'success',
            $changes
                ? 'Pengaturan Annual Leave disimpan. Berlaku untuk saldo yang diberikan berikutnya; saldo yang sudah ada tidak berubah.'
                : 'Tidak ada yang berubah.'
        );
    }
}
