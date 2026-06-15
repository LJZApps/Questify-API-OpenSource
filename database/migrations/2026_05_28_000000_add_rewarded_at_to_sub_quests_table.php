<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sub_quests', function (Blueprint $table) {
            $table->timestamp('rewarded_at')->nullable()->after('is_done');
        });
    }

    public function down(): void
    {
        Schema::table('sub_quests', function (Blueprint $table) {
            $table->dropColumn('rewarded_at');
        });
    }
};
