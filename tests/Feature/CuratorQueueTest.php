<?php

// SPDX-License-Identifier: Apache-2.0

use App\Jobs\NotifyCuratorOfProposal;
use App\Models\OdacProposal;

function odac_proposal(array $sauf = []): OdacProposal
{
    return OdacProposal::create(array_replace([
        'kind' => 'comment',
        'message' => 'Une remarque assez longue.',
        'author_id' => 'odac_0123456789abcdef',
        'author_pseudonym' => null,
        'licence_agreed_at' => now(),
    ], $sauf));
}

it('starts a proposal in the queue', function () {
    expect(odac_proposal()->status)->toBe(OdacProposal::STATUS_NEW);
});

it('takes a proposal out of the queue once a curator has dealt with it', function () {
    // The point of the whole change: without the robot, `github_pr_url` stays
    // null for ever, so filtering on it left every handled proposal in the list.
    $p = odac_proposal();
    $this->artisan('odac:proposals')->expectsOutputToContain((string) $p->id)->assertSuccessful();

    $this->artisan('odac:proposals', ['--done' => $p->id])->assertSuccessful();
    expect($p->fresh()->status)->toBe(OdacProposal::STATUS_CURATED)
        ->and($p->fresh()->github_pr_url)->toBeNull();

    $this->artisan('odac:proposals')->expectsOutputToContain('Nothing waiting.')->assertSuccessful();
    $this->artisan('odac:proposals', ['--all' => true])->expectsOutputToContain((string) $p->id)->assertSuccessful();
});

it('refuses an id that is not one, instead of reporting "not found"', function () {
    $this->artisan('odac:proposals', ['--done' => 'douze'])->assertFailed();
    $this->artisan('odac:proposals', ['--done' => '99999'])->assertFailed();
});

it('does not overwrite a proposal the robot has already forwarded', function () {
    $p = odac_proposal(['status' => OdacProposal::STATUS_FORWARDED, 'github_pr_url' => 'https://github.com/x/y/pull/3']);
    $this->artisan('odac:proposals', ['--done' => $p->id])->assertSuccessful();
    // Settled on GitHub: the link is the record, and must not be lost.
    expect($p->fresh()->status)->toBe(OdacProposal::STATUS_FORWARDED);
});

it('sends the curator to commands that exist, not to a console that does not', function () {
    $p = odac_proposal();
    $corps = NotifyCuratorOfProposal::body($p);

    expect($corps)->toContain('php artisan odac:proposals')
        ->and($corps)->toContain('--done='.$p->id)
        // There is no curator console: no route of the site carries that name.
        ->and($corps)->not->toContain('console du curateur');
});
