<?php

// SPDX-License-Identifier: Apache-2.0

use App\Models\OdacProposal;
use Illuminate\Support\Facades\Schedule;

// Reads latest.json (a few hundred bytes); downloads only on a new fingerprint.
Schedule::command('odac:ingest')->everyTenMinutes()->withoutOverlapping(15);

// Proposals older than odac.proposals.retention_months are deleted (see /confidentialite).
Schedule::command('model:prune', ['--model' => [OdacProposal::class]])->daily();
