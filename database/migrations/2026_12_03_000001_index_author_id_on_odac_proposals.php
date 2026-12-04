<?php

// SPDX-License-Identifier: Apache-2.0

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The pseudonym is looked up by contributor, so the contributor is indexed.
 *
 * `author_id` is the opaque ODAC identifier. Nothing read it until now: a
 * proposal was only ever written. The chip now asks "what pseudonym did this
 * person last publish under", once per session, and that question has to stay
 * cheap as the table grows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odac_proposals', function (Blueprint $table) {
            $table->index(['author_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('odac_proposals', function (Blueprint $table) {
            $table->dropIndex(['author_id', 'id']);
        });
    }
};
