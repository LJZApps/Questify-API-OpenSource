<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_reminder_settings', function (Blueprint $table) {
            $table->string('timezone', 64)->nullable()->after('cooldown_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('user_reminder_settings', function (Blueprint $table) {
            $table->dropColumn('timezone');
        });
    }
};
