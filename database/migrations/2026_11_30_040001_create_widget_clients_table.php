<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('widget_clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('site_code', 64)->unique();
            $table->text('allowed_domains')->nullable();
            $table->boolean('allow_localhost')->default(true);
            $table->string('bot_name', 80)->default('Trợ lý AI');
            $table->string('welcome_message', 500)->default('Xin chào! Tôi có thể giúp gì cho bạn hôm nay?');
            $table->string('placeholder_text', 150)->default('Nhập câu hỏi của bạn...');
            $table->string('primary_color', 20)->default('#2563eb');
            $table->string('position', 20)->default('bottom-right');
            $table->text('system_prompt')->nullable();
            $table->string('reasoning_effort', 16)->default('low');
            $table->unsignedInteger('daily_limit')->default(500);
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedBigInteger('request_count')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('widget_clients');
    }
};
