<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cf_request_logs', function (Blueprint $table) {
            $table->decimal('neurons', 12, 4)->nullable()->after('total_tokens');
        });
    }

    public function down(): void
    {
        Schema::table('cf_request_logs', function (Blueprint $table) {
            $table->dropColumn('neurons');
        });
    }
};
