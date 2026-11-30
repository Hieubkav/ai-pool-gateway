<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('widget_clients', function (Blueprint $table) {
            $table->string('widget_id', 120)->nullable()->after('site_code');
            $table->json('chatbox_config')->nullable()->after('position');
        });

        Schema::create('chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('widget_client_id')->constrained('widget_clients')->cascadeOnDelete();
            $table->string('name', 120)->nullable();
            $table->string('phone', 40)->nullable();
            $table->boolean('bot')->default(true);
            $table->text('summary')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();

            $table->index(['widget_client_id', 'created_at']);
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_id')->constrained('chats')->cascadeOnDelete();
            $table->enum('role', ['system', 'user'])->default('user');
            $table->longText('content')->nullable();
            $table->json('files')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedInteger('token_used')->default(0);
            $table->timestamps();

            $table->index(['chat_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chats');

        Schema::table('widget_clients', function (Blueprint $table) {
            $table->dropColumn(['widget_id', 'chatbox_config']);
        });
    }
};
