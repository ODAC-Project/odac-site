<?php

// SPDX-License-Identifier: Apache-2.0

use App\Jobs\NotifyCuratorOfProposal;
use App\Models\OdacProposal;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->dist = odac_publish(odac_tmp_dir('dist'), odac_demo_jsonl());
    $this->artisan('odac:ingest', ['--source' => $this->dist['dir']])->assertSuccessful();
    config([
        'odac.proposals_open' => true,
        'odac.legal.validated' => true,
        'odac.proposals.github_token' => '',
        'odac.proposals.resend_key' => '',
    ]);
    Http::preventStrayRequests();
    $this->withoutMiddleware(ValidateCsrfToken::class);
});

function sheet_signed_in(): array
{
    return ['mozaik_user' => ['sub' => 'odac_0123456789abcdef', 'consent_version' => 'v-test', 'at' => time()]];
}

/** Une saisie valide minimale : une source, et un seul fait. */
function sheet_payload(array $sauf = []): array
{
    return array_replace([
        'device_name' => 'Atelier Demo Convertisseur Deux',
        'source_url' => 'https://exemple.test/specs',
        'source_quote' => 'USB Type B: 44.1kHz to 768kHz - 16bit to 32bit',
        'read_on' => now()->toDateString(),
        'source_names_subject' => true,
        'payload' => ['pcm_max_hz' => 768000],
        'pseudonym' => 'un-pseudonyme',
        'licence' => true,
    ], $sauf);
}

it('shows the form, with the fields grouped by level', function () {
    $this->get('/proposer/fiche')->assertSuccessful()->assertInertia(
        fn (Assert $page) => $page->component('ProposeSheet')
            ->where('fields.pcm_max_hz.level', 2)
            ->where('fields.technology.level', 3)
            ->has('inputs')
    );
});

it('refuses to send without a signed-in account', function () {
    $this->post('/proposer/fiche', sheet_payload())->assertForbidden();
    expect(OdacProposal::count())->toBe(0);
});

it('refuses a figure with no quoted source, which is the whole point of the form', function () {
    $this->withSession(sheet_signed_in())
        ->post('/proposer/fiche', sheet_payload(['source_quote' => '']))
        ->assertSessionHasErrors('source_quote');
    $this->withSession(sheet_signed_in())
        ->post('/proposer/fiche', sheet_payload(['source_url' => '']))
        ->assertSessionHasErrors('source_url');
    expect(OdacProposal::count())->toBe(0);
});

it('refuses a sheet that asserts nothing', function () {
    $this->withSession(sheet_signed_in())
        ->post('/proposer/fiche', sheet_payload(['payload' => []]))
        ->assertSessionHasErrors('payload');
    expect(OdacProposal::count())->toBe(0);
});

it('refuses a value outside the registry', function () {
    $this->withSession(sheet_signed_in())
        ->post('/proposer/fiche', sheet_payload(['payload' => ['pcm_max_hz' => 38400]]))
        ->assertSessionHasErrors('payload.pcm_max_hz');
    $this->withSession(sheet_signed_in())
        ->post('/proposer/fiche', sheet_payload(['payload' => ['technology' => 'magie']]))
        ->assertSessionHasErrors('payload.technology');
});

it('stores the sheet with its source inside the payload', function () {
    $this->withSession(sheet_signed_in())
        ->post('/proposer/fiche', sheet_payload([
            'payload' => [
                'pcm_max_hz' => 768000,
                'dop' => 'yes',
                'native_dsd' => 'unknown',
                'technology' => 'r2r',
                'inputs' => ['spdif_optical' => ['pcm_max_hz' => 96000]],
            ],
        ]))
        ->assertRedirect('/proposer/fiche');

    $p = OdacProposal::sole();
    expect($p->kind)->toBe('new_device')
        ->and($p->author_pseudonym)->toBe('un-pseudonyme')
        // `yes`/`no` deviennent des booleens, `unknown` reste une valeur.
        ->and($p->payload['dop'])->toBeTrue()
        ->and($p->payload['native_dsd'])->toBe('unknown')
        ->and($p->payload['pcm_max_hz'])->toBe(768000)
        ->and($p->payload['inputs']['spdif_optical']['pcm_max_hz'])->toBe(96000)
        ->and($p->payload['_source']['quote'])->toContain('44.1kHz to 768kHz')
        ->and($p->payload['_source']['names_subject'])->toBeTrue()
        // L'adresse du contributeur n'existe pas : seul un identifiant opaque.
        ->and($p->author_id)->toBe('odac_0123456789abcdef')
        ->and($p->consent_version)->toBe('v-test');
});

it('signs the sheet anonymous when no pseudonym is given', function () {
    $this->withSession(sheet_signed_in())
        ->post('/proposer/fiche', sheet_payload(['pseudonym' => '']))
        ->assertRedirect();
    expect(OdacProposal::sole()->author_pseudonym)->toBeNull()
        ->and(OdacProposal::sole()->publicAuthor())->toBe('anonymous');
});

it('sends no mail while no recipient is configured', function () {
    config(['odac.proposals.resend_key' => 'cle-de-test', 'odac.proposals.notify_to' => '', 'odac.proposals.notify_from' => 'ODAC <odac@exemple.test>']);
    Http::fake();
    $p = OdacProposal::create([
        'kind' => 'comment', 'message' => 'x', 'author_id' => '1',
        'author_pseudonym' => null, 'licence_agreed_at' => now(),
    ]);
    (new NotifyCuratorOfProposal($p->id))->handle();
    Http::assertNothingSent();
});

it('is a change, not a new device, when it names a sheet', function () {
    $this->withSession(sheet_signed_in())
        ->post('/proposer/fiche', sheet_payload([
            'odac_id' => 'atelier-demo/convertisseur-un',
            'device_name' => null,
        ]))->assertRedirect();
    expect(OdacProposal::sole()->kind)->toBe('change');
});

it('drops a field nobody filled in rather than storing an empty one', function () {
    $this->withSession(sheet_signed_in())
        ->post('/proposer/fiche', sheet_payload([
            'payload' => ['pcm_max_hz' => 768000, 'chip' => '', 'bits' => null],
        ]))->assertRedirect();
    expect(array_keys(OdacProposal::sole()->payload))->toEqualCanonicalizing(['pcm_max_hz', '_source']);
});

it('mails the curator through Resend, with the pseudonym and never the account id', function () {
    config([
        'odac.proposals.resend_key' => 'cle-de-test',
        'odac.proposals.notify_to' => 'curateur@exemple.test',
        'odac.proposals.notify_from' => 'ODAC <odac@exemple.test>',
    ]);
    Http::fake(['api.resend.com/*' => Http::response(['id' => 'msg_1'], 200)]);

    $p = OdacProposal::create([
        'kind' => 'change',
        'odac_id' => 'atelier-demo/convertisseur-un',
        'device_name' => null,
        'payload' => ['pcm_max_hz' => 768000, '_source' => ['url' => 'https://exemple.test', 'quote' => 'q']],
        'message' => 'Une remarque.',
        'source_url' => 'https://exemple.test',
        'author_id' => 'compte-opaque-42',
        'author_pseudonym' => 'un-pseudonyme',
        'licence_agreed_at' => now(),
    ]);
    (new NotifyCuratorOfProposal($p->id))->handle();

    Http::assertSent(function ($request) {
        $corps = $request->data();

        return $request->url() === 'https://api.resend.com/emails'
            && $corps['to'] === ['curateur@exemple.test']
            && $corps['from'] === 'ODAC <odac@exemple.test>'
            && str_contains($corps['subject'], 'Correction')
            && str_contains($corps['text'], 'un-pseudonyme')
            && str_contains($corps['text'], 'pcm_max_hz')
            && ! str_contains($corps['text'], 'compte-opaque-42');
    });
    expect($p->fresh()->notified_at)->not->toBeNull();
});

it('sends nothing, and keeps the proposal, when no Resend key is set', function () {
    Http::fake();
    $p = OdacProposal::create([
        'kind' => 'comment', 'message' => 'x', 'author_id' => '1',
        'author_pseudonym' => 'p', 'licence_agreed_at' => now(),
    ]);
    (new NotifyCuratorOfProposal($p->id))->handle();

    Http::assertNothingSent();
    expect($p->fresh()->notified_at)->toBeNull()
        ->and(OdacProposal::count())->toBe(1);
});

it('mails every valid address of a comma-separated list, at most five, and nobody when none is valid', function () {
    expect(NotifyCuratorOfProposal::recipients(' un@exemple.test , pas-une-adresse,, deux@exemple.test,un@exemple.test '))
        ->toBe(['un@exemple.test', 'deux@exemple.test'])
        ->and(NotifyCuratorOfProposal::recipients('a@x.test,b@x.test,c@x.test,d@x.test,e@x.test,f@x.test'))->toHaveCount(5)
        ->and(NotifyCuratorOfProposal::recipients(' , rien, @x'))->toBe([]);

    config([
        'odac.proposals.resend_key' => 'cle-de-test',
        'odac.proposals.notify_to' => 'un@exemple.test, deux@exemple.test',
        'odac.proposals.notify_from' => 'ODAC <odac@exemple.test>',
    ]);
    Http::fake(['api.resend.com/*' => Http::response(['id' => 'msg_1'], 200)]);
    $p = OdacProposal::create([
        'kind' => 'comment', 'message' => 'x', 'author_id' => '1',
        'author_pseudonym' => 'p', 'licence_agreed_at' => now(),
    ]);
    (new NotifyCuratorOfProposal($p->id))->handle();
    Http::assertSent(fn ($request) => $request->data()['to'] === ['un@exemple.test', 'deux@exemple.test']);

    config(['odac.proposals.notify_to' => 'pas-une-adresse, encore-rien']);
    Http::fake();
    $q = OdacProposal::create([
        'kind' => 'comment', 'message' => 'y', 'author_id' => '1',
        'author_pseudonym' => 'p', 'licence_agreed_at' => now(),
    ]);
    (new NotifyCuratorOfProposal($q->id))->handle();
    Http::assertNothingSent();
    expect($q->fresh()->notified_at)->toBeNull();
});

it('does not mail twice if the queue replays the job', function () {
    config([
        'odac.proposals.resend_key' => 'cle-de-test',
        'odac.proposals.notify_to' => 'curateur@exemple.test',
        'odac.proposals.notify_from' => 'ODAC <odac@exemple.test>',
    ]);
    Http::fake(['api.resend.com/*' => Http::response(['id' => 'msg_1'], 200)]);
    $p = OdacProposal::create([
        'kind' => 'comment', 'message' => 'x', 'author_id' => '1',
        'author_pseudonym' => 'p', 'licence_agreed_at' => now(),
    ]);
    (new NotifyCuratorOfProposal($p->id))->handle();
    (new NotifyCuratorOfProposal($p->id))->handle();

    Http::assertSentCount(1);
});

it('says in the mail that there is nothing to validate on GitHub yet', function () {
    $p = OdacProposal::create([
        'kind' => 'new_device', 'device_name' => 'Un appareil', 'message' => '',
        'author_id' => '1', 'author_pseudonym' => 'p', 'licence_agreed_at' => now(),
    ]);
    expect(NotifyCuratorOfProposal::body($p))->toContain('attend dans la file du site');

    $p->update(['github_pr_url' => 'https://github.com/x/y/pull/3']);
    expect(NotifyCuratorOfProposal::body($p->fresh()))->toContain('pull/3');
});
