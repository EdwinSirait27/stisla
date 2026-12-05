<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Employee;
use App\Models\OvertimeRate;
use App\Services\OvertimeRateService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/**
 * Rate lembur Cash (bagian dari Pengaturan TOIL). Akses: ManageToilSetting atau ManageOvertimeRate (route).
 *
 * - Rate per company, dengan tanggal berlaku: rate baru tidak mengubah lembur sebelum tanggal berlakunya,
 *   jadi payroll lama tetap sama bila di-generate ulang.
 * - Pengecualian per karyawan: didahulukan dari rate company.
 * - Metode flat atau bertingkat (mis. 1 jam pertama 1,5x, berikutnya 2x), plus pengali khusus hari libur
 *   (roster Off / Public Holiday, mis. 8 jam pertama 2x, jam ke-9 3x, berikutnya 4x).
 * - Setiap tambah/ubah/hapus dicatat di activity log (log_name overtime_rate).
 */
class OvertimeRateController extends Controller
{
    public function index(Request $request)
    {
        $today = today()->toDateString();
        $companies = Company::orderBy('name')->get(['id', 'name']);
        $companyRates = OvertimeRate::whereNotNull('company_id')->whereNull('employee_id')->orderByDesc('effective_from')->get()->groupBy('company_id');
        $exceptions = OvertimeRate::with('employee:id,employee_name,employee_pengenal,company_id,status', 'employee.company:id,name')
            ->whereNotNull('employee_id')->orderByDesc('effective_from')->get()
            ->groupBy('employee_id')
            ->sortBy(fn($rows) => $rows->first()->employee?->employee_name);

        // Karyawan aktif tanpa rate yang berlaku hari ini → lembur Cash-nya tidak terbayar
        $coveredCompanies = $companyRates->filter(fn($rows) => $rows->contains(fn($r) => $r->effective_from->toDateString() <= $today))->keys();
        $coveredEmployees = $exceptions->filter(fn($rows) => $rows->contains(fn($r) => $r->effective_from->toDateString() <= $today))->keys();
        $uncovered = Employee::where('status', 'Active')
            ->where(fn($q) => $q->whereNull('company_id')->orWhereNotIn('company_id', $coveredCompanies->all() ?: ['-']))
            ->whereNotIn('id', $coveredEmployees->all() ?: ['-'])
            ->count();

        $history = collect();
        try {
            $history = Activity::where('log_name', 'overtime_rate')->with('causer.employee:id,employee_name')->latest()->latest('id')->limit(50)->get();
        } catch (\Throwable $e) {
            // tabel activity_log belum ada
        }

        return view('pages.overtime-rate.index', [
            'companies'    => $companies,
            'companyRates' => $companyRates,
            'exceptions'   => $exceptions,
            'employees'    => Employee::where('status', 'Active')->orderBy('employee_name')->get(['id', 'employee_name', 'employee_pengenal']),
            'uncovered'    => $uncovered,
            'history'      => $history,
            'today'        => $today,
        ]);
    }

    private function validated(Request $request, ?OvertimeRate $rate = null): array
    {
        $v = $request->validate([
            'target'           => [$rate ? 'nullable' : 'required', Rule::in(['company', 'employee'])],
            'company_id'       => ['required_if:target,company', 'nullable', Rule::exists('company_tables', 'id')],
            'employee_id'      => ['required_if:target,employee', 'nullable', Rule::exists('employees_tables', 'id')],
            'effective_from'   => 'required|date',
            'rate_per_hour'    => 'required|numeric|min:0|max:10000000',
            'method'           => ['required', Rule::in(array_keys(OvertimeRate::METHODS))],
            'first_hours'      => 'required_if:method,tiered|nullable|numeric|min:0.5|max:24|multiple_of:0.5',
            'first_multiplier' => 'required_if:method,tiered|nullable|numeric|min:1|max:10',
            'next_multiplier'  => 'required_if:method,tiered|nullable|numeric|min:1|max:10',
            'holiday_method'            => ['required', Rule::in(array_keys(OvertimeRate::HOLIDAY_METHODS))],
            'holiday_on_off'            => 'nullable|boolean',
            'holiday_on_public'         => 'nullable|boolean',
            'holiday_first_hours'       => 'required_if:holiday_method,tiered|nullable|numeric|min:0.5|max:24|multiple_of:0.5',
            'holiday_first_multiplier'  => 'required_if:holiday_method,tiered|nullable|numeric|min:1|max:10',
            'holiday_second_hours'      => 'required_if:holiday_method,tiered|nullable|numeric|min:0|max:24|multiple_of:0.5',
            'holiday_second_multiplier' => 'required_if:holiday_method,tiered|nullable|numeric|min:1|max:10',
            'holiday_next_multiplier'   => 'required_if:holiday_method,tiered|nullable|numeric|min:1|max:10',
            'note'             => 'nullable|string|max:500',
        ], [
            'company_id.required_if'       => 'Pilih company.',
            'employee_id.required_if'      => 'Pilih karyawan.',
            'effective_from.required'      => 'Isi tanggal berlaku.',
            'rate_per_hour.required'       => 'Isi rate per jam.',
            'rate_per_hour.max'            => 'Rate per jam terlalu besar. Periksa lagi angkanya.',
            '*.required_if'                => 'Wajib diisi untuk metode bertingkat.',
            'first_hours.multiple_of'      => 'Jam pertama harus kelipatan 0,5.',
            'first_multiplier.min'         => 'Pengali minimal 1.',
            'next_multiplier.min'          => 'Pengali minimal 1.',
            'holiday_first_multiplier.min' => 'Pengali minimal 1.',
            'holiday_second_multiplier.min' => 'Pengali minimal 1.',
            'holiday_next_multiplier.min'  => 'Pengali minimal 1.',
            'holiday_first_hours.multiple_of'  => 'Jam harus kelipatan 0,5.',
            'holiday_second_hours.multiple_of' => 'Jam harus kelipatan 0,5.',
        ]);

        $holiday = $v['holiday_method'] === 'tiered';
        if ($holiday && !$request->boolean('holiday_on_off') && !$request->boolean('holiday_on_public')) {
            throw ValidationException::withMessages(['holiday_on_off' => 'Pilih minimal satu jenis hari libur (Off atau Public Holiday), atau pilih "Sama dengan hari kerja".']);
        }

        $data = [
            'effective_from'   => $v['effective_from'],
            'rate_per_hour'    => $v['rate_per_hour'],
            'method'           => $v['method'],
            'first_hours'      => $v['method'] === 'tiered' ? $v['first_hours'] : 1,
            'first_multiplier' => $v['method'] === 'tiered' ? $v['first_multiplier'] : 1.5,
            'next_multiplier'  => $v['method'] === 'tiered' ? $v['next_multiplier'] : 2,
            'holiday_method'            => $v['holiday_method'],
            'holiday_on_off'            => $holiday ? $request->boolean('holiday_on_off') : true,
            'holiday_on_public'         => $holiday ? $request->boolean('holiday_on_public') : true,
            'holiday_first_hours'       => $holiday ? $v['holiday_first_hours'] : 8,
            'holiday_first_multiplier'  => $holiday ? $v['holiday_first_multiplier'] : 2,
            'holiday_second_hours'      => $holiday ? $v['holiday_second_hours'] : 1,
            'holiday_second_multiplier' => $holiday ? $v['holiday_second_multiplier'] : 3,
            'holiday_next_multiplier'   => $holiday ? $v['holiday_next_multiplier'] : 4,
            'note'             => trim((string) ($v['note'] ?? '')) ?: null,
        ];
        if ($rate) {
            $data += ['company_id' => $rate->company_id, 'employee_id' => $rate->employee_id];
        } else {
            $data += $v['target'] === 'company'
                ? ['company_id' => $v['company_id'], 'employee_id' => null]
                : ['company_id' => null, 'employee_id' => $v['employee_id']];
        }

        // Satu sasaran tidak boleh punya dua rate di tanggal berlaku yang sama
        $dup = OvertimeRate::where('company_id', $data['company_id'])->where('employee_id', $data['employee_id'])
            ->whereDate('effective_from', $data['effective_from'])
            ->when($rate, fn($q) => $q->whereKeyNot($rate->id))->exists();
        if ($dup) {
            throw ValidationException::withMessages(['effective_from' => 'Sudah ada rate dengan tanggal berlaku yang sama. Ubah rate itu saja.']);
        }

        return $data;
    }

    public function store(Request $request)
    {
        $rate = OvertimeRate::create($this->validated($request) + ['created_by' => auth()->id(), 'updated_by' => auth()->id()]);
        $rate->load('company', 'employee');
        $this->log($rate, 'created', "Menambah rate lembur {$rate->target_label} berlaku {$this->date($rate)}: " . OvertimeRateService::describe($rate), ['baru' => OvertimeRateService::snapshot($rate)]);

        return redirect()->route('toilsetting.rates.index', ['tab' => $rate->employee_id ? 'employees' : 'companies'])
            ->with('success', 'Rate lembur ' . $rate->target_label . ' ditambahkan, berlaku mulai ' . $this->date($rate) . '.');
    }

    public function update(Request $request, OvertimeRate $rate)
    {
        $old = OvertimeRateService::snapshot($rate);
        $rate->update($this->validated($request, $rate) + ['updated_by' => auth()->id()]);
        $rate->load('company', 'employee');
        $new = OvertimeRateService::snapshot($rate);
        if ($old == $new) {
            return back()->with('success', 'Tidak ada yang berubah.');
        }
        $this->log($rate, 'updated', "Mengubah rate lembur {$rate->target_label} berlaku {$this->date($rate)}: " . OvertimeRateService::describe($rate), ['lama' => $old, 'baru' => $new]);

        return redirect()->route('toilsetting.rates.index', ['tab' => $rate->employee_id ? 'employees' : 'companies'])
            ->with('success', 'Rate lembur ' . $rate->target_label . ' diperbarui.');
    }

    public function destroy(OvertimeRate $rate)
    {
        $rate->load('company', 'employee');
        $this->log($rate, 'deleted', "Menghapus rate lembur {$rate->target_label} berlaku {$this->date($rate)}: " . OvertimeRateService::describe($rate), ['lama' => OvertimeRateService::snapshot($rate)]);
        $tab = $rate->employee_id ? 'employees' : 'companies';
        $label = $rate->target_label;
        $rate->delete();

        return redirect()->route('toilsetting.rates.index', ['tab' => $tab])->with('success', "Rate lembur {$label} dihapus.");
    }

    private function date(OvertimeRate $rate): string
    {
        return $rate->effective_from->locale('id')->translatedFormat('j F Y');
    }

    private function log(OvertimeRate $rate, string $event, string $description, array $properties): void
    {
        try {
            activity('overtime_rate')->performedOn($rate)->causedBy(auth()->user())->event($event)
                ->withProperties($properties + ['sasaran' => $rate->target_label])
                ->log($description);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
