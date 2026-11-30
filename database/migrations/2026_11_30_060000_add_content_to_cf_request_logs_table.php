<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cf_request_logs', function (Blueprint $table) {
            $table->longText('request_messages')->nullable()->after('model');
            $table->longText('response_text')->nullable()->after('request_messages');
            $table->longText('reasoning_text')->nullable()->after('response_text');
        });
    }

    public function down(): void
    {
        Schema::table('cf_request_logs', function (Blueprint $table) {
            $table->dropColumn(['request_messages', 'response_text', 'reasoning_text']);
        });
    }
};
