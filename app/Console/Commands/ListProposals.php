<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Console\Commands;

use App\Models\OdacProposal;
use Illuminate\Console\Command;

/**
 * The curator's queue, and the only way out of it while there is no robot.
 *
 * IT USED TO FILTER ON `github_pr_url`, which only the robot ever writes. With
 * no robot token configured the column is null for every proposal, for ever,
 * so the default listing never shrank: a proposal dealt with by hand — the
 * claim written, the pull request opened by the curator themselves — went on
 * showing up as pending alongside the ones nobody had read. The queue was
 * append-only, which is to say it was not a queue.
 *
 * `--done` is the missing half. It says "a person has dealt with this", which
 * is a different fact from "the robot forwarded it" and has to be recordable
 * without one.
 */
class ListProposals extends Command
{
    protected $signature = 'odac:proposals
        {--all : include the ones already forwarded or dealt with}
        {--done= : mark one as dealt with, by id, and stop}';

    protected $description = 'List the proposals sent from the site, and mark one as dealt with (for a curator)';

    public function handle(): int
    {
        if (($id = $this->option('done')) !== null) {
            return $this->markDone((string) $id);
        }

        $rows = OdacProposal::query()
            ->when(! $this->option('all'), fn ($q) => $q->where('status', OdacProposal::STATUS_NEW))
            ->latest()->limit(200)->get();

        if ($rows->isEmpty()) {
            $this->info($this->option('all') ? 'No proposal at all.' : 'Nothing waiting.');

            return self::SUCCESS;
        }

        $this->table(['#', 'date', 'state', 'type', 'fiche / appareil', 'champ', 'par', 'message', 'PR'], $rows->map(fn ($p) => [
            $p->id, $p->created_at?->toDateString(), $p->status, $p->kind, $p->odac_id ?? $p->device_name, $p->field,
            $p->publicAuthor(), mb_strimwidth((string) $p->message, 0, 60, '…'), $p->github_pr_url,
        ])->all());

        // The way out, printed where the list is read rather than in a guide.
        $this->line('  Dealt with one? php artisan odac:proposals --done=<#>');

        return self::SUCCESS;
    }

    private function markDone(string $id): int
    {
        // An id that is not a number is a typo, not a lookup: say so rather
        // than letting the query cast it to 0 and report "not found".
        if (! ctype_digit($id)) {
            $this->error("Not an id: {$id}");

            return self::FAILURE;
        }
        $proposal = OdacProposal::find((int) $id);
        if (! $proposal) {
            $this->error("No proposal number {$id}.");

            return self::FAILURE;
        }
        if ($proposal->status === OdacProposal::STATUS_FORWARDED) {
            // The robot already opened a pull request: that one is settled on
            // GitHub, and overwriting the state here would lose the link.
            $this->warn("Proposal {$id} was forwarded by the robot: {$proposal->github_pr_url}");

            return self::SUCCESS;
        }
        $proposal->update(['status' => OdacProposal::STATUS_CURATED]);
        $this->info("Proposal {$id} marked as dealt with.");

        return self::SUCCESS;
    }
}
