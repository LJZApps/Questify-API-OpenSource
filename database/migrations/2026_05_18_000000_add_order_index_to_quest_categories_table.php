<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quest_categories', function (Blueprint $table) {
            $table->integer('order_index')->nullable()->after('is_default');
        });
    }

    public function down(): void
    {
        Schema::table('quest_categories', function (Blueprint $table) {
            $table->dropColumn('order_index');
        });
    }
};
