<?php

// SPDX-License-Identifier: Apache-2.0

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Free-text proposals from people signed in with a Mozaik Labs account: a new
 * device, a correction, or a comment on a record. They are NOT data: a curator
 * reads them and turns what holds up into a claim file in the BDD, with its
 * source. Each one becomes a pull request on the BDD, opened by the ODAC robot
 * account, once the robot's token is set.
 *
 * Who wrote it is kept as the opaque identifier mozaiklabs.fr makes for ODAC
 * (not the account number) and, only if the person chose one, a pseudonym:
 * without one the contribution is published as `anonymous`. No name and no
 * e-mail address is received, stored or forwarded. The consent itself is kept
 * on mozaiklabs.fr; `consent_version` says which text the person had accepted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('odac_proposals', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);              // new_device | change | comment
            $table->string('odac_id')->nullable()->index();
            $table->string('field')->nullable();
            $table->string('device_name')->nullable(); // a new device, in the person's words
            $table->text('message');
            $table->string('source_url', 2048)->nullable();
            $table->string('author_id');             // ODAC identifier from mozaiklabs.fr (opaque)
            $table->string('author_pseudonym', 64)->nullable(); // null = published as `anonymous`
            $table->string('consent_version', 64)->nullable();  // the text accepted on mozaiklabs.fr
            $table->timestamp('licence_agreed_at');
            $table->string('status', 16)->default('new');
            $table->string('github_pr_url')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('odac_proposals');
    }
};
