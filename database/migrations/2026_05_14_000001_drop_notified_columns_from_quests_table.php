<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quests', function (Blueprint $table) {
            $table->dropColumn(['notified_at', 'notified_advance_at']);
        });
    }

    public function down(): void
    {
        Schema::table('quests', function (Blueprint $table) {
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('notified_advance_at')->nullable();
        });
    }
};
