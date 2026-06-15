<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('user_reminder_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('briefing_hour')->default(8)->after('quiet_hours_end');
        });
    }

    public function down(): void
    {
        Schema::table('user_reminder_settings', function (Blueprint $table) {
            $table->dropColumn('briefing_hour');
        });
    }
};
