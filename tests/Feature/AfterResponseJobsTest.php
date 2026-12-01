<?php

// SPDX-License-Identifier: Apache-2.0

use App\Jobs\NotifyCuratorOfProposal;
use App\Jobs\OpenProposalPullRequest;
use App\Models\OdacProposal;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'odac.proposals.github_token' => 'jeton-du-robot',
        'odac.proposals.github_repo' => 'ODAC-Project/ODAC',
        'odac.proposals.resend_key' => 'cle-de-test',
        'odac.proposals.notify_to' => 'odac-bot@tune.audio',
        'odac.proposals.notify_from' => 'odac@tune.audio',
    ]);
});

function odac_p(): OdacProposal
{
    return OdacProposal::create([
        'kind' => 'new_device', 'device_name' => 'Un appareil', 'message' => 'Un message assez long.',
        'author_id' => 'odac_0123456789abcdef', 'licence_agreed_at' => now(),
    ]);
}

it('does not let a GitHub outage escape the forwarding job', function () {
    // The two jobs run as terminating callbacks, in order, in one process, and
    // the loop that runs them has no try/catch. A throw here used to take the
    // curator's mail down with it: a contribution arrived and nobody was told.
    Http::fake(fn () => throw new ConnectionException('api.github.com unreachable'));

    (new OpenProposalPullRequest(odac_p()->id))->handle();
})->throwsNoExceptions();

it('still mails the curator when the forwarding job has just failed', function () {
    $p = odac_p();
    Http::fake(['api.github.com/*' => fn () => throw new ConnectionException('unreachable')]);
    (new OpenProposalPullRequest($p->id))->handle();

    Http::fake(['api.resend.com/*' => Http::response(['id' => 'msg_1'], 200)]);
    (new NotifyCuratorOfProposal($p->id))->handle();

    expect($p->fresh()->notified_at)->not->toBeNull();
});

it('does not let a Resend outage escape the notification job', function () {
    Http::fake(fn () => throw new ConnectionException('api.resend.com unreachable'));

    (new NotifyCuratorOfProposal(odac_p()->id))->handle();
})->throwsNoExceptions();

it('leaves the proposal unnotified when the mail could not go out', function () {
    $p = odac_p();
    Http::fake(fn () => throw new ConnectionException('unreachable'));
    (new NotifyCuratorOfProposal($p->id))->handle();

    // Not marked as told: the day the key works again, it can be sent.
    expect($p->fresh()->notified_at)->toBeNull();
});
