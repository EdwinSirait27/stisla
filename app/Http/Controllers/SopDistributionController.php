<?php

namespace App\Http\Controllers;

use App\Models\Departments;
use App\Models\SopDistribution;
use App\Models\SopVersion;
use App\Models\Stores;
use App\Services\SopAccess;
use App\Services\SopDistributionService;
use App\Services\SopService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Laporan distribusi & konfirmasi baca satu versi SOP.
 * Melihat: ViewSop / ManageSop / pembuat-PIC. Menambah, mengeluarkan, sinkron ulang: ManageSop.
 */
class SopDistributionController extends Controller
{
    public function __construct(private SopDistributionService $distribution, private SopService $service)
    {
    }

    public function index(Request $request, SopVersion $version)
    {
        $version->load('sop');
        abort_unless(SopAccess::seeDistribution($version, $request->user()), 403);
        abort_unless(in_array($version->status, ['published', 'superseded'], true), 404, 'Versi ini belum terbit.');

        $state = $request->query('state');
        $q = trim((string) $request->query('q'));
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
        $today = today()->toDateString();

        $rows = DB::table('sop_distributions as d')
            ->join('employees_tables as e', 'e.id', '=', 'd.employee_id')
            ->leftJoin('position_tables as p', 'p.id', '=', 'e.position_id')
            ->leftJoin('stores_tables as s', 's.id', '=', 'e.store_id')
            ->leftJoin('departments_tables as dp', 'dp.id', '=', 'e.department_id')
            ->where('d.sop_version_id', $version->id)
            ->when($state === 'removed', fn($x) => $x->whereNotNull('d.removed_at'), fn($x) => $x->whereNull('d.removed_at'))
            ->when($state === 'acknowledged', fn($x) => $x->whereNotNull('d.acknowledged_at'))
            ->when($state === 'read', fn($x) => $x->whereNull('d.acknowledged_at')->whereNotNull('d.read_at'))
            ->when($state === 'unread', fn($x) => $x->whereNull('d.acknowledged_at')->whereNull('d.read_at'))
            ->when($state === 'overdue', fn($x) => $x->whereNull('d.acknowledged_at')->where('d.due_at', '<', $today))
            ->when($request->filled('store'), fn($x) => $x->where('e.store_id', $request->query('store')))
            ->when($request->filled('department'), fn($x) => $x->where('e.department_id', $request->query('department')))
            ->when($q !== '', fn($x) => $x->where(fn($w) => $w->where('e.employee_name', 'like', $like)->orWhere('e.employee_pengenal', 'like', $like)))
            ->orderByRaw('d.acknowledged_at IS NOT NULL')->orderByRaw('d.read_at IS NOT NULL')->orderBy('e.employee_name')
            ->select(['d.id', 'd.source', 'd.distributed_at', 'd.due_at', 'd.read_at', 'd.acknowledged_at', 'd.removed_at',
                'e.employee_name', 'e.employee_pengenal', 'p.name as position', 's.name as store', 'dp.department_name as department'])
            ->paginate(50)->withQueryString();

        return view('pages.Sop.distribution', [
            'version'  => $version,
            'sop'      => $version->sop,
            'rows'     => $rows,
            'state'    => $state,
            'summary'  => SopDistributionService::summary($version->id),
            'removed'  => SopDistribution::where('sop_version_id', $version->id)->whereNotNull('removed_at')->count(),
            'manage'   => SopAccess::manage($request->user()) && $version->status === 'published',
            'stores'   => Stores::orderBy('name')->pluck('name', 'id'),
            'departments' => Departments::orderBy('department_name')->pluck('department_name', 'id'),
            'people'   => $version->status === 'published' && SopAccess::manage($request->user())
                ? DB::table('employees_tables')->where('status', 'Active')->whereNull('deleted_at')
                    ->whereNotIn('id', SopDistribution::where('sop_version_id', $version->id)->whereNull('removed_at')->select('employee_id'))
                    ->orderBy('employee_name')->get(['id', 'employee_name', 'employee_pengenal'])
                : collect(),
        ]);
    }

    public function store(Request $request, SopVersion $version)
    {
        $version->load('sop');
        $this->assertManage($request, $version);
        $v = $request->validate([
            'employees'   => 'required|array|min:1|max:200',
            'employees.*' => ['uuid', Rule::exists('employees_tables', 'id')->where('status', 'Active')],
        ], ['employees.required' => 'Pilih karyawan yang akan ditambahkan.']);

        $added = $this->distribution->addManual($version, $v['employees'], $request->user());
        $this->service->record($version->sop, 'distribution_added', "{$this->who($request)} menambahkan {$added} karyawan ke distribusi SOP {$version->sop->code} {$version->revision_label}", ['version' => $version->revision_label]);

        return back()->with('success', "{$added} karyawan ditambahkan ke distribusi.");
    }

    public function sync(Request $request, SopVersion $version)
    {
        $version->load('sop');
        $this->assertManage($request, $version);
        $r = $this->distribution->sync($version, $request->user());
        $this->service->record($version->sop, 'distribution_synced',
            "{$this->who($request)} mencocokkan ulang distribusi SOP {$version->sop->code} {$version->revision_label} dengan scope: {$r['added']} ditambahkan, {$r['restored']} dikembalikan, {$r['removed']} dikeluarkan",
            ['version' => $version->revision_label] + $r);

        return back()->with('success', "Distribusi dicocokkan dengan scope: {$r['added']} ditambahkan, {$r['restored']} dikembalikan, {$r['removed']} dikeluarkan.");
    }

    public function destroy(Request $request, SopVersion $version, SopDistribution $distribution)
    {
        $version->load('sop');
        $this->assertManage($request, $version);
        abort_unless($distribution->sop_version_id === $version->id, 404);
        $distribution->load('employee:id,employee_name');
        $this->distribution->remove($distribution);
        $this->service->record($version->sop, 'distribution_removed', "{$this->who($request)} mengeluarkan {$distribution->employee?->employee_name} dari distribusi SOP {$version->sop->code} {$version->revision_label}", ['version' => $version->revision_label]);

        return back()->with('success', ($distribution->employee?->employee_name ?? 'Karyawan') . ' dikeluarkan dari distribusi. Riwayat bacanya tetap tersimpan.');
    }

    private function assertManage(Request $request, SopVersion $version): void
    {
        abort_unless(SopAccess::manage($request->user()), 403, 'Mengelola distribusi butuh permission ManageSop.');
        abort_unless($version->status === 'published', 422, 'Distribusi hanya bisa diubah untuk versi yang sedang berlaku.');
    }

    private function who(Request $request): string
    {
        return $request->user()->employee?->employee_name ?? $request->user()->username ?? 'Pengguna';
    }
}
