<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Ramsey\Uuid\Uuid;

/**
 * Persetujuan SK berurutan seperti Berita Acara / offering letter:
 * - sk_letters.approver_ids : urutan approver yang dipilih di form (1..10 orang).
 * - sk_letters.round        : putaran pengajuan; naik setiap diajukan (ulang).
 * - sk_letter_approvals     : satu baris per approver per putaran
 *                             (waiting → pending → approved / returned; sisanya voided).
 * - status: Draft → Pending → Approved, Revision (dikembalikan), Cancelled.
 *   approver_1 / approver_1_at / approver_1_signature tetap dipakai sebagai pengaju (HR) dan
 *   tanda tangannya, supaya kontrak dari SK tetap bisa menyalin persetujuan.
 *
 * SK lama dikonversi: approver_2 / approver_3 menjadi approver_ids; "Approved HR" / "Approved Director"
 * menjadi Pending dengan langkah yang sesuai; "Approved Managing Director" menjadi Approved;
 * Draft yang pernah dikembalikan menjadi Revision.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sk_letters', function (Blueprint $table) {
            $table->json('approver_ids')->nullable()->after('approver_3');
            $table->unsignedSmallInteger('round')->default(0)->after('approver_ids');
        });

        Schema::create('sk_letter_approvals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('sk_letter_id');
            $table->uuid('employee_id');
            $table->unsignedTinyInteger('sequence');
            $table->unsignedSmallInteger('round');
            $table->enum('status', ['waiting', 'pending', 'approved', 'returned', 'voided']);
            $table->string('signature_path')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('acted_at')->nullable();
            $table->timestamps();

            $table->foreign('sk_letter_id')->references('id')->on('sk_letters')->cascadeOnDelete();
            $table->foreign('employee_id')->references('id')->on('employees_tables');
            $table->index(['employee_id', 'status']);
            $table->index(['sk_letter_id', 'round']);
        });

        // Status lama + baru sementara, lalu data dikonversi, lalu status lama dibuang
        DB::statement("ALTER TABLE sk_letters MODIFY status ENUM('Draft','Cancelled','Approved HR','Approved Director','Approved Managing Director','Pending','Revision','Approved') NOT NULL DEFAULT 'Draft'");

        $now = now();
        foreach (DB::table('sk_letters')->get() as $sk) {
            $chain = array_values(array_unique(array_filter([$sk->approver_2, $sk->approver_3])));
            $update = ['approver_ids' => json_encode($chain)];

            $submitted = in_array($sk->status, ['Approved HR', 'Approved Director', 'Approved Managing Director'], true);
            if ($submitted && $chain) {
                $update['round'] = 1;
                foreach ($chain as $i => $employeeId) {
                    $n = $i + 2; // approver_2, approver_3
                    $approved = $sk->status === 'Approved Managing Director'
                        || ($sk->status === 'Approved Director' && $n === 2);
                    $pending = !$approved && (($sk->status === 'Approved HR' && $n === 2) || ($sk->status === 'Approved Director' && $n === 3));
                    DB::table('sk_letter_approvals')->insert([
                        'id' => Uuid::uuid7()->toString(), 'sk_letter_id' => $sk->id, 'employee_id' => $employeeId,
                        'sequence' => $i + 1, 'round' => 1,
                        'status' => $approved ? 'approved' : ($pending ? 'pending' : 'waiting'),
                        'signature_path' => $approved ? $sk->{"approver_{$n}_signature"} : null,
                        'acted_at' => $approved ? ($sk->{"approver_{$n}_at"} ?? $sk->completed_at) : null,
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }

            $update['status'] = match (true) {
                $sk->status === 'Approved Managing Director'                 => 'Approved',
                in_array($sk->status, ['Approved HR', 'Approved Director'], true) => 'Pending',
                $sk->status === 'Draft' && $sk->returned_at                 => 'Revision',
                default                                                      => $sk->status,
            };
            DB::table('sk_letters')->where('id', $sk->id)->update($update);
        }

        DB::statement("ALTER TABLE sk_letters MODIFY status ENUM('Draft','Pending','Revision','Approved','Cancelled') NOT NULL DEFAULT 'Draft'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE sk_letters MODIFY status ENUM('Draft','Cancelled','Approved HR','Approved Director','Approved Managing Director','Pending','Revision','Approved') NOT NULL DEFAULT 'Draft'");
        DB::table('sk_letters')->where('status', 'Approved')->update(['status' => 'Approved Managing Director']);
        DB::table('sk_letters')->where('status', 'Pending')->update(['status' => 'Approved HR']);
        DB::table('sk_letters')->where('status', 'Revision')->update(['status' => 'Draft']);
        DB::statement("ALTER TABLE sk_letters MODIFY status ENUM('Draft','Cancelled','Approved HR','Approved Director','Approved Managing Director') NOT NULL DEFAULT 'Draft'");

        Schema::dropIfExists('sk_letter_approvals');
        Schema::table('sk_letters', function (Blueprint $table) {
            $table->dropColumn(['approver_ids', 'round']);
        });
    }
};
