<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\PhSetting;
use App\Models\PublicHoliday;
use App\Models\RosterPHCarryover;
use App\Models\Stores;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Activitylog\Models\Activity;

/**
 * Pengaturan Public Holiday: masa berlaku saldo PH tukar, status kepegawaian yang tidak mendapat PH,
 * dan lokasi yang PH hari Minggu-nya hangus. Dipakai roster (manual, bulk, import, auto roster),
 * sinkron hari libur, rekap fingerprint & absensi mobile, kalender libur aplikasi, dan notifikasi libur.
 *
 * Akses: ManagePhSetting (route group di web.php).
 */
class PhSettingController extends Controller
{
    private const FIELDS = [
        'validity_periods'      => 'Masa berlaku saldo PH',
        'excluded_statuses'     => 'Status tanpa PH',
        'sunday_void_store_ids' => 'Lokasi PH Minggu hangus',
    ];

    public function index()
    {
        $setting = PhSetting::current();
        $today = today();

        // Karyawan aktif per status & per lokasi utama (untuk pratinjau dampak)
        $active = Employee::where('status', 'Active')->whereNull('deleted_at');
        $perStatus = (clone $active)->selectRaw("UPPER(TRIM(COALESCE(status_employee, ''))) s, COUNT(*) c")->groupBy('s')->pluck('c', 's');
        $perStore = DB::table('employee_stores')->where('is_primary', true)
            ->whereIn('employee_id', (clone $active)->select('id'))
            ->selectRaw('store_id, COUNT(DISTINCT employee_id) c')->groupBy('store_id')->pluck('c', 'store_id');
        $stores = Stores::orderBy('name')->get(['id', 'name', 'nickname'])
            ->map(fn($s) => ['id' => $s->id, 'name' => $s->name, 'nick' => $s->nickname, 'active' => (int) ($perStore[$s->id] ?? 0)])
            ->values();

        // Saldo PH tukar yang masih bisa dipakai (belum lewat batas): bahan pratinjau "hitung ulang"
        $carry = RosterPHCarryover::where('status', 'available')->whereDate('expired_at', '>=', $today)
            ->get(['ph_date', 'expired_at'])
            ->map(fn($c) => ['p' => $c->ph_date->toDateString(), 'e' => $c->expired_at->toDateString()])
            ->values();
        $stats = [
            'available' => $carry->count(),
            'soon'      => $carry->filter(fn($c) => $c['e'] <= $today->copy()->addDays(14)->toDateString())->count(),
            'lapsed'    => RosterPHCarryover::where('status', 'available')->whereDate('expired_at', '<', $today)->count(),
            'used'      => RosterPHCarryover::where('status', 'used')->whereYear('used_date', $today->year)->count(),
        ];

        // PH 12 bulan ke depan: contoh batas saldo & PH Minggu yang hangus
        $upcoming = PublicHoliday::whereBetween('date', [$today->toDateString(), $today->copy()->addYear()->toDateString()])
            ->orderBy('date')->get(['date', 'remark', 'type'])
            ->map(fn($ph) => ['d' => $ph->date->toDateString(), 'n' => $ph->remark, 't' => $ph->type, 'sun' => $ph->date->isSunday()])
            ->values();

        $history = collect();
        try {
            $history = Activity::where('log_name', 'ph_setting')->with('causer.employee:id,employee_name')->latest()->limit(10)->get();
        } catch (\Throwable $e) {
            // tabel activity_log belum ada
        }

        return view('pages.PhSetting.index', [
            'setting'   => $setting,
            'saved'     => $setting->exists,
            'labels'    => self::FIELDS,
            'statuses'  => PhSetting::STATUS_OPTIONS,
            'perStatus' => $perStatus,
            'totalActive' => (int) $perStatus->sum(),
            'stores'    => $stores,
            'carry'     => $carry,
            'stats'     => $stats,
            'upcoming'  => $upcoming,
            'history'   => $history,
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'validity_periods'        => 'required|integer|between:0,12',
            'excluded_statuses'       => 'nullable|array',
            'excluded_statuses.*'     => ['string', Rule::in(array_keys(PhSetting::STATUS_OPTIONS))],
            'sunday_void_store_ids'   => 'nullable|array',
            'sunday_void_store_ids.*' => 'string|exists:stores_tables,id',
            'recompute'               => 'nullable|boolean',
        ], [
            '*.required'                    => 'Wajib diisi.',
            '*.integer'                     => 'Harus angka bulat.',
            '*.between'                     => 'Harus antara :min dan :max.',
            'excluded_statuses.*.in'        => 'Status kepegawaian tidak dikenal.',
            'sunday_void_store_ids.*.exists' => 'Lokasi tidak ditemukan, muat ulang halaman.',
        ], self::FIELDS);

        $recompute = (bool) ($data['recompute'] ?? false);
        unset($data['recompute']);
        foreach (['excluded_statuses', 'sunday_void_store_ids'] as $list) {
            $data[$list] = array_values(array_unique($data[$list] ?? []));
            sort($data[$list]);
        }

        [$changes, $moved] = DB::transaction(function () use ($data, $recompute) {
            $setting = PhSetting::lockForUpdate()->find(1) ?? new PhSetting(PhSetting::DEFAULTS);
            $setting->id = 1;
            $old = $setting->exists ? $setting->only(array_keys(self::FIELDS)) : PhSetting::DEFAULTS;
            foreach (['excluded_statuses', 'sunday_void_store_ids'] as $list) {
                $old[$list] = $old[$list] ?? [];
                sort($old[$list]);
            }

            $setting->fill($data + ['updated_by' => auth()->id()])->save();
            PhSetting::forgetCurrent();

            $changes = [];
            foreach (array_keys(self::FIELDS) as $key) {
                $was = $key === 'validity_periods' ? (int) $old[$key] : $old[$key];
                if ($was !== $data[$key]) {
                    $changes[$key] = ['old' => $was, 'new' => $data[$key]];
                }
            }

            // Hitung ulang batas saldo yang masih bisa dipakai (yang sudah lewat batas tidak dihidupkan lagi)
            $moved = 0;
            if ($recompute && isset($changes['validity_periods'])) {
                RosterPHCarryover::where('status', 'available')->whereDate('expired_at', '>=', today())
                    ->lockForUpdate()->get()
                    ->each(function (RosterPHCarryover $c) use ($setting, &$moved) {
                        $new = $setting->expiryFor($c->ph_date)->toDateString();
                        if ($c->expired_at->toDateString() !== $new) {
                            $c->update(['expired_at' => $new]);
                            $moved++;
                        }
                    });
            }

            if ($changes) {
                $stores = Stores::pluck('name', 'id');
                $text = fn($key, $v) => match ($key) {
                    'validity_periods' => $v . ' periode',
                    'excluded_statuses' => $v ? collect($v)->map(fn($x) => PhSetting::STATUS_OPTIONS[$x] ?? $x)->implode(', ') : 'tidak ada',
                    default => $v ? collect($v)->map(fn($x) => $stores[$x] ?? $x)->sort()->implode(', ') : 'tidak ada',
                };
                activity('ph_setting')->causedBy(auth()->user())->performedOn($setting)->event('updated')
                    ->withProperties([
                        'old'        => array_map(fn($c) => $c['old'], $changes),
                        'attributes' => array_map(fn($c) => $c['new'], $changes),
                        'recomputed' => $moved,
                    ])
                    ->log('Pengaturan PH diubah: ' . collect($changes)->map(
                        fn($c, $key) => self::FIELDS[$key] . ' ' . $text($key, $c['old']) . ' → ' . $text($key, $c['new'])
                    )->implode('; ') . ($moved ? "; batas {$moved} saldo PH dihitung ulang" : ''));
            }

            return [$changes, $moved];
        });

        $message = match (true) {
            !$changes => 'Tidak ada yang berubah.',
            $moved > 0 => "Pengaturan PH disimpan. Batas {$moved} saldo PH yang masih berlaku ikut dihitung ulang.",
            isset($changes['validity_periods']) => 'Pengaturan PH disimpan. Masa berlaku baru dipakai untuk saldo PH yang dibuat berikutnya; saldo yang sudah ada tidak berubah.',
            default => 'Pengaturan PH disimpan dan langsung berlaku.',
        };

        return redirect()->route('phsetting.index')->with('success', $message);
    }
}
