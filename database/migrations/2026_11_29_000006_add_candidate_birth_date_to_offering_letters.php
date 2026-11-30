<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tanggal lahir kandidat: password PDF offering letter yang sudah terbit (format YYYYMMDD).
 * candidate_sent_at: kapan terakhir dikirim ke email kandidat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offering_letters', function (Blueprint $table) {
            $table->date('candidate_date_of_birth')->nullable()->after('candidate_address');
            $table->timestamp('candidate_sent_at')->nullable()->after('issued_at');
        });
    }

    public function down(): void
    {
        Schema::table('offering_letters', function (Blueprint $table) {
            $table->dropColumn(['candidate_date_of_birth', 'candidate_sent_at']);
        });
    }
};
