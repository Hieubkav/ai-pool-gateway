<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cf_request_logs', function (Blueprint $table) {
            $table->string('cf_key_label', 100)->nullable()->after('cf_key_id');
            $table->foreignId('widget_client_id')->nullable()->after('user_id')->constrained('widget_clients')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cf_request_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('widget_client_id');
            $table->dropColumn('cf_key_label');
        });
    }
};
