<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PDF offering letter yang sudah ditandatangani fisik (dicetak, ditandatangani / bermeterai tempel, lalu discan)
 * dan diunggah kembali oleh HR setelah surat terbit. File disimpan di S3 (privat).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offering_letters', function (Blueprint $table) {
            $table->string('signed_file_path')->nullable()->after('candidate_sent_at');
            $table->string('signed_file_name')->nullable()->after('signed_file_path');
            $table->unsignedInteger('signed_file_size')->nullable()->after('signed_file_name');
            $table->timestamp('signed_uploaded_at')->nullable()->after('signed_file_size');
            $table->uuid('signed_uploaded_by')->nullable()->after('signed_uploaded_at');
        });
    }

    public function down(): void
    {
        Schema::table('offering_letters', function (Blueprint $table) {
            $table->dropColumn(['signed_file_path', 'signed_file_name', 'signed_file_size', 'signed_uploaded_at', 'signed_uploaded_by']);
        });
    }
};
