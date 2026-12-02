<?php

namespace App\Services;

use App\Models\Sop;
use App\Models\SopApproval;
use App\Models\SopDistribution;
use App\Models\SopVersion;
use App\Models\User;

/**
 * Siapa boleh apa di modul SOP.
 *
 * - ManageSop : semua (kategori, terbit, cabut, distribusi, usulan, unduh semua versi & file asli).
 * - DownloadSop : unduh versi berlaku yang boleh ia baca (web & aplikasi), lihat download().
 * - ViewSop   : melihat seluruh pustaka SOP, isi semua versi, dan laporan distribusi.
 * - CreateSop : membuat SOP dan mengerjakan SOP miliknya (pembuat atau PIC).
 * - Approver  : melihat versi yang ia setujui (semua putaran) dan menyetujui saat gilirannya.
 * - Karyawan  : membaca versi berlaku yang didistribusikan kepadanya dan mengonfirmasi sudah membaca,
 *               lewat aplikasi mobile (Api\SopController). Di web hanya dengan permission ReadSopWeb.
 */
class SopAccess
{
    public static function manage(User $user): bool
    {
        return $user->can('ManageSop');
    }

    public static function viewAll(User $user): bool
    {
        return $user->can('ManageSop') || $user->can('ViewSop');
    }

    public static function create(User $user): bool
    {
        return $user->can('ManageSop') || $user->can('CreateSop');
    }

    /** Pembuat SOP atau PIC-nya (yang punya CreateSop). */
    public static function author(Sop $sop, User $user): bool
    {
        if (!self::create($user)) return false;
        return $sop->created_by === $user->id
            || ($user->employee_id && $sop->owner_employee_id === $user->employee_id);
    }

    public static function approverOf(SopVersion $version, User $user): bool
    {
        return $user->employee_id && SopApproval::where('sop_version_id', $version->id)->where('employee_id', $user->employee_id)->exists();
    }

    public static function approverOfAny(Sop $sop, User $user): bool
    {
        return $user->employee_id && SopApproval::where('employee_id', $user->employee_id)
            ->whereIn('sop_version_id', SopVersion::where('sop_id', $sop->id)->select('id'))->exists();
    }

    /** Halaman kelola SOP (riwayat versi, approval, distribusi). */
    public static function seeSop(Sop $sop, User $user): bool
    {
        return self::viewAll($user) || self::author($sop, $user) || self::approverOfAny($sop, $user);
    }

    /** Ubah isi versi draf / revisi. */
    public static function editVersion(SopVersion $version, User $user): bool
    {
        return $version->isEditable()
            && (self::manage($user) || $version->created_by === $user->id || self::author($version->sop, $user));
    }

    /**
     * Membaca isi satu versi DI WEB. Penerima distribusi butuh permission ReadSopWeb; tanpa itu SOP
     * dibaca lewat aplikasi mobile (screenshot & rekam layar diblokir di sana).
     */
    public static function read(SopVersion $version, User $user): bool
    {
        if (self::viewAll($user) || self::author($version->sop, $user) || self::approverOf($version, $user)) return true;

        return $user->can('ReadSopWeb') && self::recipient($version, $user) !== null;
    }

    /** Penerima distribusi versi yang sedang berlaku (dipakai web & API mobile). */
    public static function recipient(SopVersion $version, User $user): ?SopDistribution
    {
        if ($version->status !== 'published' || $version->sop->status !== 'active') return null;
        return self::distribution($version, $user);
    }

    /**
     * Mengunduh SOP. ManageSop: semua versi. DownloadSop: hanya versi berlaku (terbit, SOP aktif) yang
     * boleh ia baca di web atau yang didistribusikan kepadanya (dibaca di aplikasi).
     */
    public static function download(SopVersion $version, User $user): bool
    {
        if (self::manage($user)) return true;
        if (!$user->can('DownloadSop') || $version->status !== 'published' || $version->sop->status !== 'active') return false;

        return self::read($version, $user) || self::recipient($version, $user) !== null;
    }

    public static function distribution(SopVersion $version, User $user): ?SopDistribution
    {
        if (!$user->employee_id) return null;
        return SopDistribution::where('sop_version_id', $version->id)->where('employee_id', $user->employee_id)->active()->first();
    }

    /** Laporan distribusi satu versi. */
    public static function seeDistribution(SopVersion $version, User $user): bool
    {
        return self::viewAll($user) || self::author($version->sop, $user);
    }
}
