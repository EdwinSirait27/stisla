<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Satu baris target SOP. Cara menggabungkannya: App\Services\SopScopeResolver. */
class SopScope extends Model
{
    use HasUuids;

    protected $table = 'sop_scopes';
    protected $fillable = ['sop_version_id', 'scope_type', 'scope_id', 'scope_value', 'is_exclude'];
    protected $casts = ['is_exclude' => 'boolean'];

    public const TYPE_LABELS = [
        'all'             => 'Semua karyawan aktif',
        'company'         => 'Perusahaan',
        'department'      => 'Departemen',
        'store'           => 'Lokasi',
        'position'        => 'Jabatan',
        'employee'        => 'Karyawan tertentu',
        'status_employee' => 'Status karyawan',
    ];

    /** Tipe yang menunjuk ke baris tabel lain lewat scope_id. */
    public const ID_TYPES = ['company', 'department', 'store', 'position', 'employee'];

    public const EMPLOYEE_STATUSES = ['PKWT', 'PKWTT', 'On Job Training', 'DW'];

    public function version() { return $this->belongsTo(SopVersion::class, 'sop_version_id'); }
}
