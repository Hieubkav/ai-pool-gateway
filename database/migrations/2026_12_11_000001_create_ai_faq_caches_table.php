<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_faq_caches', function (Blueprint $table) {
            $table->id();
            $table->string('kb_hash', 64);
            $table->string('language', 10)->default('vi');
            $table->string('question_hash', 64);
            $table->text('question_raw');
            $table->string('question_normalized', 500);
            $table->json('question_tokens');
            $table->longText('reply_clean');
            $table->string('topic', 160)->nullable();
            $table->unsignedBigInteger('hit_count')->default(0);
            $table->timestamp('last_hit_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['kb_hash', 'language', 'question_hash'], 'ai_faq_caches_kb_lang_qhash_unique');
            $table->index(['kb_hash', 'language', 'expires_at'], 'ai_faq_caches_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_faq_caches');
    }
};
