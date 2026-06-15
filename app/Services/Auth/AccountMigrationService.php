<?php

namespace App\Services\Auth;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Sorgt für die Lazy-Migration vom alten Single-Column-Schema (`users.google_sub`)
 * hin zur `social_accounts`-Tabelle. Muss als allererstes in jedem Account-Endpoint
 * aufgerufen werden, damit kein Nutzer in einem inkonsistenten Zwischenzustand landet.
 */
class AccountMigrationService
{
    /**
     * Migriert einen evtl. noch vorhandenen `google_sub`-Eintrag des Users in die
     * `social_accounts`-Tabelle und setzt `google_sub` anschließend auf null.
     * Ist `google_sub` bereits null, passiert nichts.
     */
    public function ensureMigrated(User $user): void
    {
        if (empty($user->google_sub)) {
            return;
        }

        DB::transaction(function () use ($user): void {
            SocialAccount::firstOrCreate(
                [
                    'provider'         => SocialAccount::PROVIDER_GOOGLE,
                    'provider_user_id' => $user->google_sub,
                ],
                [
                    'user_id'        => $user->id,
                    'provider_email' => $user->email,
                ]
            );

            $user->forceFill(['google_sub' => null])->save();
        });
    }
}
