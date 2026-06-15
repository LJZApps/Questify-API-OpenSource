<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('user_reminder_settings', function (Blueprint $table) {
            $table->dropColumn(['profile', 'daily_limit', 'cooldown_minutes', 'cooldown_until']);
        });
    }

    public function down(): void
    {
        Schema::table('user_reminder_settings', function (Blueprint $table) {
            $table->string('profile')->default('standard');
            $table->unsignedTinyInteger('daily_limit')->default(3);
            $table->unsignedSmallInteger('cooldown_minutes')->default(120);
            $table->timestamp('cooldown_until')->nullable();
        });
    }
};
