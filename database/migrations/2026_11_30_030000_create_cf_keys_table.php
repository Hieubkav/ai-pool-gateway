<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cf_keys', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('account_id', 64)->index();
            $table->text('api_token');
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedBigInteger('success_count')->default(0);
            $table->unsignedBigInteger('failure_count')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('cooldown_until')->nullable()->index();
            $table->timestamp('exhausted_until')->nullable()->index();
            $table->string('last_error_code', 32)->nullable();
            $table->text('last_error_message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cf_keys');
    }
};
