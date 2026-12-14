<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('session_token', 80)->unique();
            $table->enum('intent', ['plant_care', 'product_selection', 'order_help', 'general'])->default('general');
            $table->timestamps();
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_session_id')->constrained('chat_sessions')->cascadeOnDelete();
            $table->enum('sender', ['user', 'assistant', 'admin']);
            $table->text('message_text');
            $table->json('metadata_json')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('telegram_logs', function (Blueprint $table) {
            $table->id();
            $table->string('event_type', 60);
            $table->string('event_key', 120)->unique();
            $table->string('chat_id', 60);
            $table->enum('status', ['sent', 'failed']);
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->useCurrent();
        });

        Schema::create('site_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->text('value_text')->nullable();
            $table->string('group_name', 60)->default('general');
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });

        Schema::create('analytics_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_name', 80)->index();
            $table->json('payload_json')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_events');
        Schema::dropIfExists('site_settings');
        Schema::dropIfExists('telegram_logs');
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_sessions');
    }
};
