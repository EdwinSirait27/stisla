<?php

namespace App\Services;

use App\Models\SopScope;
use App\Models\SopVersion;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Menghitung karyawan yang terkena scope satu versi SOP. Hanya karyawan Active yang belum dihapus.
 *
 * - Baris pengikut (is_exclude = false) selain 'employee' adalah filter: dalam satu tipe OR, antar
 *   tipe AND. Mis. lokasi A + lokasi B + jabatan Kasir = kasir di lokasi A atau B. 'all' = tanpa filter.
 * - 'employee' (pengikut) selalu ditambahkan di luar filter.
 * - Baris pengecualian (is_exclude = true) mengeluarkan siapa pun yang cocok dengan salah satunya.
 * - Lokasi, jabatan, dan departemen dicocokkan dari kolom di employees_tables MAUPUN tabel
 *   penugasan (employee_stores / employee_positions / employee_departments), karena satu karyawan
 *   bisa bertugas di beberapa lokasi.
 *
 * Format baris: [['scope_type' => 'store', 'scope_id' => uuid|null, 'scope_value' => string|null, 'is_exclude' => bool], ...]
 */
class SopScopeResolver
{
    /** Tabel penugasan per tipe: [tabel pivot, kolom target, kolom di employees_tables]. */
    private const LINKS = [
        'store'      => ['employee_stores', 'store_id', 'store_id'],
        'position'   => ['employee_positions', 'position_id', 'position_id'],
        'department' => ['employee_departments', 'department_id', 'department_id'],
    ];

    /** @return string[] employee_id */
    public function employeeIds(iterable $rows): array
    {
        $query = $this->query($this->normalize($rows));
        return $query ? $query->pluck('e.id')->all() : [];
    }

    public function count(iterable $rows): int
    {
        $query = $this->query($this->normalize($rows));
        return $query ? $query->count() : 0;
    }

    /** Contoh nama (untuk pratinjau di form). */
    public function sample(iterable $rows, int $limit = 8): array
    {
        $query = $this->query($this->normalize($rows));
        return $query ? $query->orderBy('e.employee_name')->limit($limit)->pluck('e.employee_name')->all() : [];
    }

    public function forVersion(SopVersion $version): array
    {
        return $this->employeeIds($version->scopes()->get());
    }

    /** Apakah satu karyawan masuk scope. */
    public function matches(iterable $rows, string $employeeId): bool
    {
        $query = $this->query($this->normalize($rows));
        return $query ? $query->where('e.id', $employeeId)->exists() : false;
    }

    private function normalize(iterable $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $r = is_array($r) ? $r : $r->only(['scope_type', 'scope_id', 'scope_value', 'is_exclude']);
            if (!isset(SopScope::TYPE_LABELS[$r['scope_type'] ?? ''])) continue;
            $out[] = [
                'type'    => $r['scope_type'],
                'id'      => $r['scope_id'] ?? null,
                'value'   => $r['scope_value'] ?? null,
                'exclude' => (bool) ($r['is_exclude'] ?? false),
            ];
        }
        return $out;
    }

    /** Null kalau scope tidak menunjuk siapa pun. */
    private function query(array $rows): ?Builder
    {
        $include = array_filter($rows, fn($r) => !$r['exclude']);
        $exclude = array_filter($rows, fn($r) => $r['exclude']);

        $filters = [];   // tipe => [nilai, ...]
        $people = [];
        $all = false;
        foreach ($include as $r) {
            if ($r['type'] === 'all') { $all = true; continue; }
            if ($r['type'] === 'employee') { if ($r['id']) $people[] = $r['id']; continue; }
            $v = $r['type'] === 'status_employee' ? $r['value'] : $r['id'];
            if ($v) $filters[$r['type']][] = $v;
        }
        if (!$all && !$filters && !$people) return null;

        $q = DB::table('employees_tables as e')->where('e.status', 'Active')->whereNull('e.deleted_at');

        // Hanya 'all' tanpa filter = semua karyawan aktif, tidak perlu syarat tambahan
        if (!($all && !$filters)) {
            $q->where(function (Builder $w) use ($filters, $people) {
                if ($filters) {
                    $w->orWhere(function (Builder $f) use ($filters) {
                        foreach ($filters as $type => $values) {
                            $f->where(fn(Builder $one) => $this->match($one, $type, array_values(array_unique($values))));
                        }
                    });
                }
                if ($people) {
                    $w->orWhereIn('e.id', array_values(array_unique($people)));
                }
            });
        }

        $excluded = [];
        foreach ($exclude as $r) {
            $v = $r['type'] === 'status_employee' ? $r['value'] : $r['id'];
            if ($r['type'] === 'all' || !$v) continue;
            $excluded[$r['type']][] = $v;
        }
        // NOT IN subquery (bukan NOT (...)) supaya karyawan dengan kolom kosong (NULL) tidak ikut terbuang
        foreach ($excluded as $type => $values) {
            $q->whereNotIn('e.id', fn(Builder $s) => $s->select('x.id')->from('employees_tables as x')
                ->where(fn(Builder $one) => $this->match($one, $type, array_values(array_unique($values)), 'x')));
        }

        return $q;
    }

    /** Karyawan cocok dengan salah satu nilai satu tipe. */
    private function match(Builder $q, string $type, array $values, string $e = 'e'): void
    {
        match ($type) {
            'company'         => $q->whereIn("{$e}.company_id", $values),
            'status_employee' => $q->whereIn("{$e}.status_employee", $values),
            'employee'        => $q->whereIn("{$e}.id", $values),
            default           => (function () use ($q, $type, $values, $e) {
                [$pivot, $target, $column] = self::LINKS[$type];
                $q->whereIn("{$e}.{$column}", $values)
                    ->orWhereExists(fn(Builder $s) => $s->selectRaw('1')->from($pivot)
                        ->whereColumn("{$pivot}.employee_id", "{$e}.id")->whereIn("{$pivot}.{$target}", $values));
            })(),
        };
    }
}
