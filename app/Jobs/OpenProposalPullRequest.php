<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Jobs;

use App\Models\OdacProposal;
use App\Support\Odac\GitHubText;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Turns a proposal into a PULL REQUEST on the BDD, opened by the ODAC robot
 * account (decision of 2026-11-25: "the robot always creates the PRs", a PR
 * and not an issue, because the BDD's CI validates a PR and nothing else).
 *
 * The PR adds ONE file, `proposals/site/<date>-<id>.json`, on its own branch
 * `site/proposition-<id>`. It sits outside `database/`, so tools/verifier.py
 * and tools/build.py do not read it and the PR's CI stays green; a curator
 * turns what holds up into a claim file under database/ on the same branch,
 * with `--fix`, exactly as docs/CONTRIBUTING.md asks of anyone.
 *
 * WITHOUT A TOKEN NOTHING HAPPENS: the robot account does not exist yet, the
 * proposal stays in the site's queue and the curator's mail says so. Never a
 * person's token: the token is the robot's or it is empty.
 *
 * What GitHub receives: the content of the proposal, the date, and the
 * pseudonym the person chose, or `anonymous`. Never the identifier received
 * from mozaiklabs.fr, never an address. Every free text in the title and the
 * body goes through GitHubText (no mention, no link, no markup).
 *
 * Idempotent: replayed, it finds its branch and its file already there and
 * goes on to the PR; once `github_pr_url` is set it does nothing.
 */
class OpenProposalPullRequest implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $proposalId) {}

    /**
     * NOTHING THIS JOB DOES MAY REACH THE CALLER.
     *
     * Both jobs are dispatched `->afterResponse()` on the `sync` driver, so
     * they run as terminating callbacks, in order, in the same process. The
     * loop that runs them has no try/catch: an exception thrown by THIS job
     * stops the loop, and `NotifyCuratorOfProposal` — the only thing that
     * tells a human a contribution arrived — never runs.
     *
     * The HTTP calls below do not throw on a 4xx or a 5xx (they are read with
     * `successful()`), but they DO throw on a connection failure or a timeout:
     * GitHub unreachable, DNS down, a token that is half-configured. On that
     * day the curator is simply never told, and the proposal sits in a queue
     * nobody is watching. A failure to forward must cost the forwarding, and
     * nothing else.
     */
    public function handle(): void
    {
        try {
            $this->forward();
        } catch (\Throwable $e) {
            Log::warning('odac: proposal not sent to GitHub (exception)', [
                'id' => $this->proposalId,
                'class' => $e::class,
            ]);
        }
    }

    private function forward(): void
    {
        $token = (string) config('odac.proposals.github_token');
        $proposal = OdacProposal::find($this->proposalId);
        if ($token === '' || ! $proposal || $proposal->github_pr_url) {
            return;
        }
        $repo = (string) config('odac.proposals.github_repo');
        $headRepo = (string) config('odac.proposals.github_head_repo') ?: $repo;
        $base = (string) config('odac.proposals.github_base') ?: 'main';
        $branch = self::branch($proposal);
        $gh = Http::withToken($token)
            ->acceptJson()
            ->withHeaders(['X-GitHub-Api-Version' => '2022-11-28'])
            ->timeout(15)
            ->baseUrl('https://api.github.com');

        if (! self::ensureBranch($gh, $repo, $headRepo, $base, $branch, $proposal)) {
            return;
        }

        $put = $gh->put("/repos/{$headRepo}/contents/".self::path($proposal), [
            'message' => "Proposition n° {$proposal->id} envoyée depuis odac.tune.audio",
            'content' => base64_encode(self::file($proposal)),
            'branch' => $branch,
        ]);
        // 422: the file is already on the branch (a replay). Anything else stops here.
        if (! $put->successful() && $put->status() !== 422) {
            self::fail($proposal, 'file', $put->status());

            return;
        }

        $fork = $headRepo !== $repo;
        $pr = $gh->post("/repos/{$repo}/pulls", array_filter([
            'title' => self::title($proposal),
            'head' => $fork ? strtok($headRepo, '/').':'.$branch : $branch,
            'base' => $base,
            'body' => self::body($proposal),
            'maintainer_can_modify' => $fork ? true : null,
        ], fn ($v) => $v !== null));
        if ($pr->successful() && is_string($url = $pr->json('html_url'))) {
            $proposal->update(['github_pr_url' => $url, 'status' => OdacProposal::STATUS_FORWARDED]);

            return;
        }
        self::fail($proposal, 'pull', $pr->status());
    }

    public static function branch(OdacProposal $p): string
    {
        return 'site/proposition-'.$p->id;
    }

    public static function path(OdacProposal $p): string
    {
        return trim((string) config('odac.proposals.path'), '/').'/'.$p->created_at->format('Y-m-d').'-'.$p->id.'.json';
    }

    public static function title(OdacProposal $p): string
    {
        $what = ['new_device' => 'New device', 'change' => 'Correction', 'comment' => 'Comment'][$p->kind] ?? 'Proposal';
        $subject = $p->odac_id ?? GitHubText::inline($p->device_name, 120);

        return mb_substr("[site] {$what}: {$subject}".($p->field ? " ({$p->field})" : ''), 0, 200);
    }

    /**
     * The PR description. Only three things in it come from the contributor:
     * the device name, the source address and the message, each made inert.
     * `odac_id` and `field` were checked against the database and a closed
     * pattern before the proposal was stored.
     */
    public static function body(OdacProposal $p): string
    {
        $l = [];
        $l[] = 'Proposal sent from odac.tune.audio, signed **'.GitHubText::inline($p->publicAuthor(), 40).'**. This pull request was opened by the ODAC robot account on the contributor\'s behalf.';
        $l[] = '';
        if ($p->odac_id) {
            $l[] = "- Record: [{$p->odac_id}](https://odac.tune.audio/{$p->odac_id})";
        }
        if ($p->device_name) {
            $l[] = '- Device, in the contributor\'s words: '.GitHubText::code($p->device_name, 191);
        }
        if ($p->field) {
            $l[] = "- Field: `{$p->field}`";
        }
        if ($p->source_url) {
            $l[] = '- Source given: '.GitHubText::code($p->source_url, 2048);
        }
        $quote = is_array($p->payload) ? ($p->payload['_source']['quote'] ?? null) : null;
        if (is_string($quote) && $quote !== '') {
            $l[] = '- Quoted words carrying the fact:';
            $l[] = '';
            $l[] = GitHubText::block($quote);
        }
        $facts = self::facts($p);
        if ($facts !== []) {
            $l[] = '';
            $l[] = 'Values entered in the form (the file in this PR carries them as data):';
            $l[] = '';
            $l[] = GitHubText::block(json_encode($facts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }
        if (trim((string) $p->message) !== '') {
            $l[] = '';
            $l[] = 'Message:';
            $l[] = '';
            $l[] = GitHubText::block($p->message);
        }
        $l[] = '';
        $l[] = 'Licence accepted on the form on '.$p->licence_agreed_at->toDateString().': CC BY-SA 4.0 for the facts; quoted source text stays with its authors (docs/CONTRIBUTING.md, "Signing off").';
        $l[] = '';
        $l[] = '**For the curator.** Nothing here is data yet. Turn what holds up into a claim under `database/devices/<brand>/<device>/claims/` on this branch, delete `'.self::path($p).'`, run `tools/verifier.py --fix` and `tools/build.py --fix`, then review as usual. Close the PR if nothing holds up.';

        return implode("\n", $l);
    }

    /**
     * The file added by the PR: the proposal as data, in the shape of a claim
     * where the form gave one (source, then facts). The free texts that are
     * not evidence (message, device name) are made inert like the body; the
     * source address and the quotation are kept exactly as typed, because a
     * curator must be able to check them against the source.
     */
    public static function file(OdacProposal $p): string
    {
        $source = is_array($p->payload) ? ($p->payload['_source'] ?? null) : null;
        $data = array_filter([
            '_about' => 'A proposal sent from odac.tune.audio. Not a record: a curator turns it into a claim under database/ and deletes this file.',
            'proposal' => $p->id,
            'kind' => $p->kind,
            'device' => $p->odac_id,
            'device_name' => $p->device_name !== null ? GitHubText::inline($p->device_name, 191) : null,
            'field' => $p->field,
            'source' => is_array($source)
                ? array_filter([
                    'url' => $source['url'] ?? null,
                    'quote' => $source['quote'] ?? null,
                    'read_on' => $source['read_on'] ?? null,
                ], fn ($v) => $v !== null)
                : ($p->source_url ? ['url' => $p->source_url] : null),
            'source_names_subject' => is_array($source) ? (bool) ($source['names_subject'] ?? false) : null,
            'facts' => self::facts($p) ?: null,
            'message' => trim((string) $p->message) !== '' ? implode("\n", array_map(
                fn ($line) => GitHubText::inline($line, 5000),
                preg_split('/\R/u', trim((string) $p->message)) ?: [],
            )) : null,
            'submitted_by' => $p->publicAuthor(),
            'submitted_on' => $p->created_at->toDateString(),
            'licence' => 'CC-BY-SA-4.0 for the facts, accepted on the form on '.$p->licence_agreed_at->toDateString().'; quoted source text stays with its authors.',
        ], fn ($v) => $v !== null);

        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
    }

    /** @return array<string, mixed> the values entered, without the source */
    public static function facts(OdacProposal $p): array
    {
        $payload = is_array($p->payload) ? $p->payload : [];
        unset($payload['_source']);

        return $payload;
    }

    private static function ensureBranch(PendingRequest $gh, string $repo, string $headRepo, string $base, string $branch, OdacProposal $p): bool
    {
        $existing = $gh->get("/repos/{$headRepo}/git/ref/heads/{$branch}");
        if ($existing->successful()) {
            return true;
        }
        $sha = $gh->get("/repos/{$repo}/git/ref/heads/{$base}")->json('object.sha');
        if (! is_string($sha)) {
            self::fail($p, 'base', 0);

            return false;
        }
        $created = $gh->post("/repos/{$headRepo}/git/refs", ['ref' => "refs/heads/{$branch}", 'sha' => $sha]);
        if (! $created->successful()) {
            self::fail($p, 'branch', $created->status());

            return false;
        }

        return true;
    }

    private static function fail(OdacProposal $p, string $step, int $status): void
    {
        // The proposal stays in the queue; the curator's mail says nothing is on GitHub.
        Log::warning('odac: proposal not sent to GitHub', ['id' => $p->id, 'step' => $step, 'status' => $status]);
    }
}
