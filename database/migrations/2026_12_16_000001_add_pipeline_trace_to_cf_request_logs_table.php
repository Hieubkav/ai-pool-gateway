<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cf_request_logs', function (Blueprint $table) {
            $table->json('pipeline_trace')->nullable()->after('reasoning_text');
        });
    }

    public function down(): void
    {
        Schema::table('cf_request_logs', function (Blueprint $table) {
            $table->dropColumn('pipeline_trace');
        });
    }
};
