<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simulator_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('role', 200)->default('Trợ lý AI');
            $table->string('pronoun', 120)->default('Em/ Anh-Chị (Thân mật, CSKH)');
            $table->string('tone', 32)->default('friendly');
            $table->string('response_length', 8)->default('4');
            $table->decimal('temperature', 3, 2)->default(0.40);
            $table->string('reasoning_effort', 16)->default('low');
            $table->string('fallback_action', 16)->default('staff');
            $table->text('business_guidance')->nullable();
            $table->boolean('use_knowledge')->default(true);
            $table->boolean('use_qa')->default(true);
            $table->boolean('simulate_satek_schema')->default(true);
            $table->string('known_name', 120)->nullable();
            $table->string('known_phone', 40)->nullable();
            $table->longText('qna_items')->nullable();
            $table->longText('kb_files')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simulator_profiles');
    }
};
