<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_chunk_embeddings', function (Blueprint $table) {
            $table->id();
            $table->string('chunk_hash', 64)->unique();
            $table->string('model', 80)->default('@cf/baai/bge-m3');
            $table->unsignedSmallInteger('dimensions')->default(1024);
            $table->mediumText('vector_b64');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->index(['model', 'last_used_at'], 'ai_chunk_embeddings_model_used_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_chunk_embeddings');
    }
};
