<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('user_reminder_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('profile')->default('standard');
            $table->unsignedTinyInteger('daily_limit')->default(3);
            $table->unsignedTinyInteger('quiet_hours_start')->default(22);
            $table->unsignedTinyInteger('quiet_hours_end')->default(7);
            $table->unsignedSmallInteger('cooldown_minutes')->default(120);
            $table->timestamp('cooldown_until')->nullable();
            $table->unsignedTinyInteger('ignored_inactivity_count')->default(0);
            $table->timestamp('escalation_paused_until')->nullable();
            $table->json('settings_json')->nullable();
            $table->timestamps();
        });

        Schema::create('reminder_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quest_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('quest_uuid')->nullable();
            $table->string('trigger_type');
            $table->decimal('score', 8, 3)->default(0);
            $table->timestamp('scheduled_for');
            $table->timestamp('delivered_at')->nullable();
            $table->string('status')->default('pending');
            $table->string('dedupe_key')->nullable();
            $table->unsignedBigInteger('parent_event_id')->nullable();
            $table->json('payload_json')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'scheduled_for']);
            $table->index(['user_id', 'status']);
            $table->unique(['user_id', 'dedupe_key']);
        });

        Schema::create('reminder_delivery_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reminder_event_id')->constrained('reminder_events')->cascadeOnDelete();
            $table->string('channel')->default('fcm');
            $table->string('status');
            $table->unsignedInteger('token_count')->default(0);
            $table->unsignedInteger('success_count')->default(0);
            $table->unsignedInteger('failure_count')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->useCurrent();
            $table->timestamps();
        });

        Schema::table('quests', function (Blueprint $table) {
            $table->boolean('never_remind')->default(false)->after('done');
            $table->boolean('always_remind')->default(false)->after('never_remind');
        });
    }

    public function down(): void
    {
        Schema::table('quests', function (Blueprint $table) {
            $table->dropColumn(['never_remind', 'always_remind']);
        });

        Schema::dropIfExists('reminder_delivery_logs');
        Schema::dropIfExists('reminder_events');
        Schema::dropIfExists('user_reminder_settings');
    }
};
