<?php

// SPDX-License-Identifier: Apache-2.0

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deux colonnes pour le formulaire structure, decide le 01/12.
 *
 * `payload` porte les champs saisis dans le formulaire de fiche : un objet dont
 * les cles sont celles du registre (`pcm_max_hz`, `dsd_max`, `inputs`...). Il
 * reste NULL pour une proposition en texte libre, qui n'a que son `message`.
 * Les deux chemins partagent la meme table parce qu'ils partagent la meme file
 * de moderation : un curateur voit une seule liste.
 *
 * `notified_at` dit que le courriel de notification est parti, et sert de garde
 * contre un second envoi si la file rejoue le travail. Il ne dit RIEN de la
 * lecture : une proposition notifiee n'est pas une proposition traitee, c'est
 * `status` qui porte ca.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odac_proposals', function (Blueprint $table) {
            $table->json('payload')->nullable()->after('message');
            $table->timestamp('notified_at')->nullable()->after('github_issue_url');
        });
    }

    public function down(): void
    {
        Schema::table('odac_proposals', function (Blueprint $table) {
            $table->dropColumn(['payload', 'notified_at']);
        });
    }
};
