<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Faktor bawaan sesuai form EMPLOYEE PERFORMANCE APPRAISAL (bisa diubah di Appraisal Setting),
 * batas grade kinerja keseluruhan, dan permission appraisal.
 *
 * Permission:
 * - ManageAppraisalSetting     : pengaturan periode, kategori, faktor, grade.
 * - CreateAppraisal            : membuat appraisal untuk diri sendiri selama periode dibuka.
 * - ManageAppraisal            : melihat semua appraisal.
 * - ViewAppraisal              : melihat appraisal milik sendiri.
 * - ManageAttendanceMobileSPVManager (sudah ada): melihat appraisal sendiri + bawahan langsung.
 * - approve.appraisal.manager  : atasan langsung menilai & menyetujui (langkah 1).
 * - approve.appraisal.hr       : HR menyetujui (siapa saja yang punya permission ini).
 * - approve.appraisal.director : direktur menyetujui (langkah terakhir).
 * Awalnya hanya Admin yang diberi ManageAppraisalSetting & ManageAppraisal; role lain lewat Roles & Permissions.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'ManageAppraisalSetting', 'CreateAppraisal', 'ManageAppraisal', 'ViewAppraisal',
        'approve.appraisal.manager', 'approve.appraisal.hr', 'approve.appraisal.director',
    ];

    public function up(): void
    {
        $now = now();

        if (!DB::table('appraisal_categories')->exists()) {
            $data = [
                ['KEHANDALAN', false, [
                    ['KEHANDALAN', 'Ketidak tergantungan dalam bekerja sesuai dengan instruksi', ['Sangat handal dan terpercaya', 'Handal, bekerja sesuai dengan instruksi', 'Secara umum mengikuti instruksi', 'Masih perlu pengawasan', 'Masih perlu diawasi dan diingatkan secara terus menerus']],
                    ['KEHADIRAN', 'Tingkat kehadiran dan keterlambatan', ['Tidak pernah terlambat atau absen', 'Ketidakhadiran/ keterlambatan 1 kali', 'Ketidakhadiran/ keterlambatan 2-3 kali', 'Ketidakhadiran/ keterlambatan 4-5 kali', 'Ketidakhadiran/ keterlambatan 6 kali atau lebih']],
                ]],
                ['PERILAKU KERJA', false, [
                    ['KERJASAMA', 'Kemauan bekerja sama dan melaksanakan tugas', ['Anggota tim yang antusias', 'Memegang peranan dalam tim', 'Mau membantu', 'Terbatas dalam memberikan bantuan', 'Kurang membantu, berdalih, tidak mengambil peran']],
                    ['SIKAP', 'Sopan, hubungan baik dengan tamu dan teman sekerja', ['Selalu antusias dan enerjik', 'Menyenangkan, mudah diajak bekerja sama', 'Bekerja sama baik dengan orang lain', 'Sulit diajak bekerja sama', 'Suka membantah']],
                    ['INISIATIF/ PENGAMBILAN KEPUTUSAN', 'Berpikir membangun dan inisiatif melakukan tindakan', ['Berpikir dan bertindak mandiri', 'Mengambil keputusan dan tindakan dengan baik', 'Bekerja dengan baik masih perlu pengawasan', 'Pengambilan keputusan cukup dan perlu banyak pengawasan', 'Perlu pengawasan yang terus menerus, kurang motivasi']],
                ]],
                ['KEBIASAAN KERJA', false, [
                    ['KUANTITAS', 'Hasil dari pekerjaan', ['Cepat dan hasil yang tinggi', 'Sering menghasilkan lebih dari yang diharapkan', 'Mampu menyelesaikan pekerjaan yang dibebankan', 'Hanya menyelesaikan pekerjaan yang diminta dengan pengawasan', 'Lambat dan jarang memenuhi hasil yang diinginkan']],
                    ['ADAPTASI', 'Kemampuan belajar dan beradaptasi', ['Belajar dan beradaptasi dengan cepat', 'Memerlukan waktu singkat untuk beradaptasi dan mau berubah', 'Kemampuan yang normal, secara umum bisa menerima perubahan', 'Belajar lambat enggan untuk berubah', 'Tidak mampu atau tidak mau berubah']],
                    ['KESELAMATAN DAN KESEHATAN KERJA', 'Menaati peraturan keselamatan dan kesehatan', ['Bekerja dengan tertib dan aman, menjaga peralatan dengan baik', 'Tempat kerja bersih dan aman tidak ada kecelakaan kerja', 'Kadang mendapat peringatan tentang keselamatan dan kerapihan', 'Diperingati berulang-ulang tentang keselamatan dan kebersihan, terjadi lebih dari satu kali kecelakaan kerja', 'Tempat kerja kotor dan peraturan tentang keselamatan diabaikan']],
                    ['KUALITAS KERJA', 'Pencapaian standar kualitas dan harapan tamu', ['Hasil kerja sangat memuaskan', 'Hasil kerja memuaskan', 'Memenuhi apa yang diharapkan', 'Kadang-kadang masih perlu perbaikan', 'Ceroboh, jarang memenuhi standar']],
                    ['PENGETAHUAN TENTANG KERJA', 'Mengerti semua aspek pekerjaan', ['Ahli dalam bidangnya dan beberapa hal yang lain', 'Ahli dalam bidangnya', 'Pengetahuan tentang pekerjaan cukup baik', 'Perlu peningkatan', 'Pengetahuan kurang']],
                ]],
                ['PENAMPILAN', false, [
                    ['PENAMPILAN', 'Penampilan, memakai seragam dan senyum', ['Penampilan sangat baik sesuai standar', 'Penampilan baik sesuai standar', 'Penampilan cukup', 'Kadang-kadang di bawah standar penampilan', 'Secara umum penampilan kurang']],
                ]],
                ['KEPEMIMPINAN', false, [
                    ['POTENSI UNTUK MAJU', 'Potensi untuk memimpin dan membimbing orang lain', ['Potensi yang besar', 'Perkembangan yang positif', 'Kemajuan perkembangan yang normal', 'Perkembangan yang lambat', 'Perlu perbaikan pada bagian di atas sebelum perkembangan dipertimbangkan']],
                ]],
                ['HANYA SUPERVISOR', true, [
                    ['PELATIHAN', 'Kemampuan dalam mengembangkan orang lain', ['Trainer yang sangat efektif dengan hasil yang memuaskan', 'Secara aktif merencanakan dan memberikan pelatihan kepada karyawan', 'Melaksanakan pelatihan yang dibutuhkan', 'Kadang-kadang melaksanakan kalau diperintah', 'Jarang melaksanakan pelatihan']],
                    ['KONSULTASI', 'Pemberian dukungan dan dorongan', ['Konsisten, memberikan motivasi melalui konsultasi dengan administrasi yang baik', 'Menimbulkan semangat yang tinggi/moril yang bagus dan kerjasama tim diantara karyawan', 'Memberikan konsultasi kepada karyawan kalau diperlukan', 'Tidak melaksanakan konsultasi dengan cukup', 'Tidak memberikan konsultasi']],
                    ['PERENCANAAN', 'Membuat jadwal kegiatan untuk mencapai tujuan departemen', ['Mengantisipasi tuntutan bisnis dan mengkoordinasikan fungsi departemen dengan baik', 'Teratur dan melaksanakan rencana dengan efektif', 'Melakukan penugasan dengan baik sesuai dengan rencana', 'Kurang tindak lanjut dalam mengatur bawahan', 'Tidak mengalokasikan tugas dengan baik']],
                    ['KEMAMPUAN MENGANALISA', 'Kemampuan untuk berpikir, mengevaluasi situasi dan menemukan penyebab permasalahan dan jalan keluarnya', ['Jauh melebihi harapan dengan memberikan pemecahan masalah dan pelaksanaannya yang sangat baik', 'Analisa yang teliti dan jalan keluar yang seharusnya', 'Memberikan jalan keluar yang bisa dikerjakan', 'Kadang-kadang memberikan jalan keluar yang seharusnya', 'Kemampuan kurang']],
                ]],
            ];

            $factorOrder = 0;
            foreach ($data as $ci => [$category, $supervisorOnly, $factors]) {
                $categoryId = (string) Str::orderedUuid();
                DB::table('appraisal_categories')->insert([
                    'id' => $categoryId, 'name' => $category, 'supervisor_only' => $supervisorOnly,
                    'sort_order' => ($ci + 1) * 10, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
                foreach ($factors as [$name, $description, $levels]) {
                    DB::table('appraisal_factors')->insert([
                        'id' => (string) Str::orderedUuid(), 'category_id' => $categoryId, 'name' => $name, 'description' => $description,
                        'level_1' => $levels[0], 'level_2' => $levels[1], 'level_3' => $levels[2], 'level_4' => $levels[3], 'level_5' => $levels[4],
                        'weight' => 1, 'sort_order' => (++$factorOrder) * 10, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        }

        if (!DB::table('appraisal_grades')->exists()) {
            foreach ([['Excellent', 1.50], ['Very Good', 2.50], ['Good', 3.50], ['Need Improvement', 4.50], ['Poor/ Inadequate', 5.00]] as $i => [$label, $max]) {
                DB::table('appraisal_grades')->insert([
                    'id' => (string) Str::orderedUuid(), 'label' => $label, 'max_score' => $max,
                    'sort_order' => $i + 1, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }
        Role::where('name', 'Admin')->where('guard_name', 'web')->first()
            ?->givePermissionTo(['ManageAppraisalSetting', 'ManageAppraisal']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::table('appraisal_grades')->delete();
        DB::table('appraisal_factors')->delete();
        DB::table('appraisal_categories')->delete();
    }
};
