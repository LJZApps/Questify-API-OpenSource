<?php

use App\Models\SocialAccount;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider'); // google | apple
            $table->string('provider_user_id');
            $table->string('provider_email')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_user_id']);
        });

        // Bestehende Google-Nutzer überführen. In diesem Projekt heißt die Spalte
        // historisch `google_sub` (nicht `google_id`).
        if (Schema::hasColumn('users', 'google_sub')) {
            DB::table('users')
                ->whereNotNull('google_sub')
                ->orderBy('id')
                ->chunkById(500, function ($users): void {
                    foreach ($users as $user) {
                        DB::table('social_accounts')->updateOrInsert(
                            ['provider' => SocialAccount::PROVIDER_GOOGLE, 'provider_user_id' => $user->google_sub],
                            [
                                'user_id'        => $user->id,
                                'provider_email' => $user->email,
                                'created_at'     => now(),
                                'updated_at'     => now(),
                            ]
                        );
                    }
                });
        }

        // `google_sub` ist bereits nullable und dient weiterhin als Fallback für
        // ältere App-Versionen, bis alle Nutzer lazy migriert sind. Die Spalte wird
        // daher absichtlich NICHT gedroppt.
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
    }
};
