<?php

namespace App\Http\Controllers;

use App\Models\AttendanceLog;
use App\Models\AttendancePoint;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * Attendance Mobile Setting: titik absen untuk karyawan attendance_type location_flexible.
 * Setiap titik punya koordinat, radius, dan daftar karyawan yang boleh absen di sana.
 * Karyawan location_flexible hanya bisa absen lewat aplikasi di radius titik miliknya.
 * Akses: permission ManageAttendanceMobileSetting (route middleware).
 */
class AttendancePointController extends Controller
{
    /** Karyawan aktif bertipe titik absen. */
    private function pointEmployees()
    {
        return Employee::whereNull('deleted_at')->whereIn('status', ['Active', 'Pending', 'On Leave'])
            ->where('attendance_type', Employee::ATTENDANCE_LOCATION_FLEXIBLE);
    }

    public function index(Request $request)
    {
        $points = AttendancePoint::withCount('employees')
            ->with(['employees' => fn($q) => $q->select('employees_tables.id', 'employee_name')->orderBy('employee_name')])
            ->when($request->filled('q'), function ($q) use ($request) {
                $t = '%' . str_replace(['%', '_'], ['\%', '\_'], $request->query('q')) . '%';
                $q->where(fn($w) => $w->where('name', 'like', $t)->orWhere('address', 'like', $t)
                    ->orWhereHas('employees', fn($e) => $e->where('employee_name', 'like', $t)));
            })
            ->orderByDesc('is_active')->orderBy('name')->get();

        $usage = AttendanceLog::whereIn('attendance_point_id', $points->pluck('id'))
            ->where('logged_at', '>=', now()->subDays(30))
            ->select('attendance_point_id', DB::raw('COUNT(*) c'))->groupBy('attendance_point_id')->pluck('c', 'attendance_point_id');

        $withoutPoint = $this->pointEmployees()
            ->whereDoesntHave('attendancePoints', fn($q) => $q->where('is_active', true))
            ->orderBy('employee_name')->get(['id', 'employee_name', 'employee_pengenal']);

        return view('pages.AttendancePoint.index', [
            'points'       => $points,
            'usage'        => $usage,
            'withoutPoint' => $withoutPoint,
            'stats'        => [
                'active'      => AttendancePoint::where('is_active', true)->count(),
                'employees'   => $this->pointEmployees()->count(),
                'without'     => $withoutPoint->count(),
                'used_30d'    => (int) $usage->sum(),
            ],
        ]);
    }

    private function formData(?AttendancePoint $point): array
    {
        $assigned = $point ? $point->employees()->pluck('employees_tables.id')->all() : [];
        // Karyawan bertipe titik absen, ditambah yang sudah ditugaskan walau tipenya sudah berubah
        $employees = Employee::whereNull('deleted_at')
            ->where(fn($q) => $q->where(fn($w) => $w->whereIn('status', ['Active', 'Pending', 'On Leave'])
                ->where('attendance_type', Employee::ATTENDANCE_LOCATION_FLEXIBLE))->orWhereIn('id', $assigned))
            ->with(['company:id,name', 'attendancePoints:id,name'])
            ->orderBy('employee_name')
            ->get(['id', 'employee_name', 'employee_pengenal', 'attendance_type', 'company_id']);

        return ['point' => $point, 'employees' => $employees, 'assigned' => $assigned];
    }

    public function create()
    {
        return view('pages.AttendancePoint.create', $this->formData(null));
    }

    public function edit(string $id)
    {
        return view('pages.AttendancePoint.edit', $this->formData(AttendancePoint::findOrFail($id)) + [
            'activities' => Activity::where('subject_type', AttendancePoint::class)->where('subject_id', $id)->latest()->limit(15)->get(['description', 'created_at']),
        ]);
    }

    private function validated(Request $request): array
    {
        $request->merge([
            'latitude'  => str_replace(',', '.', (string) $request->input('latitude')),
            'longitude' => str_replace(',', '.', (string) $request->input('longitude')),
        ]);

        return $request->validate([
            'name'          => 'required|string|max:255',
            'address'       => 'nullable|string|max:255',
            'latitude'      => 'required|numeric|between:-90,90',
            'longitude'     => 'required|numeric|between:-180,180',
            'radius'        => 'required|integer|min:20|max:5000',
            'is_active'     => 'nullable|boolean',
            'notes'         => 'nullable|string|max:1000',
            'employee_ids'  => 'nullable|array',
            'employee_ids.*' => 'exists:employees_tables,id',
        ], [
            'name.required'      => 'Nama titik wajib diisi.',
            'latitude.required'  => 'Pilih titik di peta atau isi latitude.',
            'longitude.required' => 'Pilih titik di peta atau isi longitude.',
            'radius.min'         => 'Radius minimal 20 meter (akurasi GPS HP biasanya 5–20 meter).',
            'radius.max'         => 'Radius maksimal 5.000 meter.',
        ]);
    }

    private function save(AttendancePoint $point, array $data): void
    {
        DB::transaction(function () use ($point, $data) {
            $point->fill([
                'name' => $data['name'], 'address' => $data['address'] ?? null,
                'latitude' => $data['latitude'], 'longitude' => $data['longitude'], 'radius' => $data['radius'],
                'is_active' => (bool) ($data['is_active'] ?? false), 'notes' => $data['notes'] ?? null,
            ]);
            if (!$point->exists) $point->created_by = auth()->user()?->employee_id;
            $point->save();

            $before = $point->employees()->pluck('employees_tables.id')->all();
            $after = array_values(array_unique($data['employee_ids'] ?? []));
            $point->employees()->sync($after);

            $added = array_diff($after, $before);
            $removed = array_diff($before, $after);
            if ($added || $removed) {
                $names = Employee::whereIn('id', array_merge($added, $removed))->pluck('employee_name', 'id');
                $parts = array_filter([
                    $added ? 'menambahkan ' . collect($added)->map(fn($i) => $names[$i] ?? '-')->implode(', ') : null,
                    $removed ? 'menghapus ' . collect($removed)->map(fn($i) => $names[$i] ?? '-')->implode(', ') : null,
                ]);
                activity('attendance_point')->performedOn($point)->causedBy(auth()->user())
                    ->log('Karyawan titik absen ' . $point->name . ' diubah oleh ' . (auth()->user()?->employee?->employee_name ?? 'Sistem') . ': ' . implode('; ', $parts));
            }
        });
    }

    public function store(Request $request)
    {
        $point = new AttendancePoint();
        $this->save($point, $this->validated($request));

        return redirect()->route('attendancepoint.index')->with('success', "Titik absen {$point->name} disimpan untuk " . $point->employees()->count() . ' karyawan.');
    }

    public function update(Request $request, string $id)
    {
        $point = AttendancePoint::findOrFail($id);
        $this->save($point, $this->validated($request));

        return redirect()->route('attendancepoint.index')->with('success', "Titik absen {$point->name} diperbarui.");
    }

    public function toggle(string $id)
    {
        $point = AttendancePoint::findOrFail($id);
        $point->update(['is_active' => !$point->is_active]);

        return back()->with('success', "Titik absen {$point->name} " . ($point->is_active ? 'diaktifkan.' : 'dinonaktifkan; karyawannya tidak bisa absen di sana sampai diaktifkan lagi.'));
    }

    /** Hapus hanya kalau belum pernah dipakai absen; yang sudah dipakai cukup dinonaktifkan (riwayat tetap menyebut namanya). */
    public function destroy(string $id)
    {
        $point = AttendancePoint::findOrFail($id);
        if (AttendanceLog::where('attendance_point_id', $id)->exists()) {
            return back()->with('error', "Titik absen {$point->name} sudah dipakai absen, jadi tidak bisa dihapus. Nonaktifkan saja.");
        }
        $name = $point->name;
        $point->delete();

        return redirect()->route('attendancepoint.index')->with('success', "Titik absen {$name} dihapus.");
    }
}
