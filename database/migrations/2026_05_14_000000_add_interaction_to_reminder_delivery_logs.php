<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reminder_delivery_logs', function (Blueprint $table) {
            $table->string('interaction_type')->nullable()->after('error_message');
            $table->timestamp('interacted_at')->nullable()->after('interaction_type');
        });
    }

    public function down(): void
    {
        Schema::table('reminder_delivery_logs', function (Blueprint $table) {
            $table->dropColumn(['interaction_type', 'interacted_at']);
        });
    }
};
