<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\MobileAppLockExemption;
use App\Models\MobileAppSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Activitylog\Models\Activity;

/**
 * Mobile App Setting: kunci aplikasi mobile dengan sidik jari / wajah / PIN HP.
 * - Wajib untuk semua karyawan atau tidak, dan jeda sebelum terkunci lagi (MobileAppSetting id = 1).
 * - Karyawan yang dikecualikan (MobileAppLockExemption).
 * Aplikasi membaca aturannya lewat GET /api/mobile/app-settings setiap kali dibuka.
 *
 * Akses: ManageMobileAppSetting (route group di web.php).
 */
class MobileAppSettingController extends Controller
{
    private const LOG = 'mobile_app_setting';

    /** Karyawan yang memakai aplikasi mobile: aktif dan akunnya punya permission mobile.attendance. */
    private function appEmployees()
    {
        return Employee::whereNull('deleted_at')->whereIn('status', ['Active', 'Pending', 'On Leave'])
            ->whereIn('id', User::permission('mobile.attendance')->whereNotNull('employee_id')->select('employee_id'));
    }

    public function index()
    {
        $setting = MobileAppSetting::current();

        $exemptions = MobileAppLockExemption::with([
            'employee:id,employee_name,employee_pengenal,company_id,status', 'employee.company:id,name',
            'createdBy:id,username,employee_id', 'createdBy.employee:id,employee_name',
        ])->latest()->get();

        $candidates = $this->appEmployees()->whereNotIn('id', $exemptions->pluck('employee_id'))
            ->with('company:id,name')->orderBy('employee_name')->get(['id', 'employee_name', 'employee_pengenal', 'company_id']);

        $history = collect();
        try {
            $history = Activity::where('log_name', self::LOG)->with('causer')->latest()->limit(10)->get();
            $history->pluck('causer')->filter()->unique('id')->each(fn($u) => $u instanceof User && $u->loadMissing('employee:id,employee_name'));
        } catch (\Throwable $e) {
            // tabel activity_log belum ada
        }

        $appUsers = $this->appEmployees()->count();

        return view('pages.MobileAppSetting.index', [
            'setting'    => $setting,
            'saved'      => $setting->exists,
            'exemptions' => $exemptions,
            'candidates' => $candidates,
            'history'    => $history,
            'stats'      => [
                'app_users' => $appUsers,
                'exempt'    => $exemptions->count(),
                'locked'    => $setting->app_lock_enabled ? max(0, $appUsers - $exemptions->count()) : 0,
            ],
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'app_lock_enabled'       => 'required|boolean',
            'app_lock_grace_seconds' => ['required', 'integer', Rule::in(array_keys(MobileAppSetting::GRACE_OPTIONS))],
        ], [
            '*.required' => 'Wajib dipilih.',
            '*.in'       => 'Pilih salah satu pilihan yang tersedia.',
        ], [
            'app_lock_enabled'       => 'Kunci aplikasi',
            'app_lock_grace_seconds' => 'Jeda sebelum terkunci lagi',
        ]);
        $data['app_lock_enabled'] = (bool) $data['app_lock_enabled'];
        $data['app_lock_grace_seconds'] = (int) $data['app_lock_grace_seconds'];

        $changes = DB::transaction(function () use ($data) {
            $setting = MobileAppSetting::lockForUpdate()->find(1) ?? new MobileAppSetting(MobileAppSetting::DEFAULTS);
            $setting->id = 1;
            $old = $setting->exists ? $setting->only(array_keys(MobileAppSetting::DEFAULTS)) : MobileAppSetting::DEFAULTS;
            $setting->fill($data + ['updated_by' => auth()->id()])->save();

            $changes = [];
            if ($old['app_lock_enabled'] !== $setting->app_lock_enabled) {
                $changes[] = 'Kunci aplikasi ' . ($setting->app_lock_enabled ? 'diwajibkan' : 'tidak diwajibkan');
            }
            if ((int) $old['app_lock_grace_seconds'] !== $setting->app_lock_grace_seconds) {
                $changes[] = 'Jeda sebelum terkunci lagi ' . self::grace($old['app_lock_grace_seconds']) . ' → ' . self::grace($setting->app_lock_grace_seconds);
            }
            if ($changes) {
                activity(self::LOG)->causedBy(auth()->user())->performedOn($setting)->event('updated')
                    ->withProperties(['old' => $old, 'attributes' => $setting->only(array_keys(MobileAppSetting::DEFAULTS))])
                    ->log('Mobile App Setting: ' . implode('; ', $changes));
            }
            return $changes;
        });

        MobileAppSetting::forgetCurrent();

        return redirect()->route('mobileappsetting.index')->with('success', $changes
            ? 'Pengaturan disimpan. Berlaku saat aplikasi karyawan dibuka berikutnya.'
            : 'Tidak ada yang berubah.');
    }

    public function storeExemptions(Request $request)
    {
        $data = $request->validate([
            'employee_ids'   => 'required|array|min:1|max:500',
            'employee_ids.*' => ['uuid', Rule::exists('employees_tables', 'id')->whereNull('deleted_at')],
            'reason'         => 'nullable|string|max:255',
        ], [
            'employee_ids.required' => 'Pilih minimal satu karyawan.',
            'employee_ids.*.exists' => 'Karyawan tidak ditemukan.',
            'reason.max'            => 'Alasan maksimal 255 karakter.',
        ]);

        $reason = trim(strip_tags((string) ($data['reason'] ?? ''))) ?: null;
        $added = DB::transaction(function () use ($data, $reason) {
            $existing = MobileAppLockExemption::whereIn('employee_id', $data['employee_ids'])->pluck('employee_id');
            $ids = collect($data['employee_ids'])->unique()->diff($existing)->values();
            foreach ($ids as $id) {
                MobileAppLockExemption::create(['employee_id' => $id, 'reason' => $reason, 'created_by' => auth()->id()]);
            }
            if ($ids->isNotEmpty()) {
                $names = Employee::whereIn('id', $ids)->orderBy('employee_name')->pluck('employee_name');
                activity(self::LOG)->causedBy(auth()->user())->event('created')
                    ->withProperties(['attributes' => ['employee_ids' => $ids->all(), 'reason' => $reason]])
                    ->log('Dikecualikan dari kunci aplikasi: ' . $names->implode(', ') . ($reason ? " (alasan: {$reason})" : ''));
            }
            return $ids->count();
        });

        return redirect()->route('mobileappsetting.index')->with('success', $added
            ? "{$added} karyawan dikecualikan dari kunci aplikasi. Berlaku saat aplikasinya dibuka berikutnya."
            : 'Karyawan yang dipilih sudah dikecualikan.');
    }

    public function destroyExemption(string $id)
    {
        $exemption = MobileAppLockExemption::with('employee:id,employee_name')->findOrFail($id);
        $name = $exemption->employee?->employee_name ?? 'Karyawan';
        $exemption->delete();

        activity(self::LOG)->causedBy(auth()->user())->event('deleted')
            ->withProperties(['old' => ['employee_id' => $exemption->employee_id, 'reason' => $exemption->reason]])
            ->log("Pengecualian kunci aplikasi dicabut: {$name}");

        return redirect()->route('mobileappsetting.index')->with('success', "{$name} kembali wajib membuka aplikasi dengan sidik jari / PIN.");
    }

    public static function grace(int $seconds): string
    {
        return MobileAppSetting::GRACE_OPTIONS[$seconds] ?? "{$seconds} detik";
    }
}
