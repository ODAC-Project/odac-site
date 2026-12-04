<?php

// SPDX-License-Identifier: Apache-2.0

use App\Http\Controllers\Contribution\MozaikAuthController;
use App\Jobs\OpenProposalPullRequest;
use App\Models\OdacProposal;
use App\Support\Odac\GitHubText;
use App\Support\Odac\MozaikOAuth;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->dist = odac_publish(odac_tmp_dir('dist'), odac_demo_jsonl());
    $this->artisan('odac:ingest', ['--source' => $this->dist['dir']])->assertSuccessful();
    config([
        'odac.proposals_open' => true,
        'odac.legal.validated' => true,
        'odac.mozaik.base_url' => 'https://mozaiklabs.fr',
        'odac.mozaik.client_id' => 'odac-site',
        'odac.proposals.github_token' => '',
        'odac.proposals.github_head_repo' => '',
        'odac.proposals.resend_key' => '',
    ]);
    Http::preventStrayRequests();
});

function odac_signed_in(): array
{
    return ['mozaik_user' => ['sub' => 'odac_0123456789abcdef', 'consent_version' => 'v-test', 'at' => time()]];
}

function odac_mozaik_fake(bool $consent = true, mixed $sub = 'odac_0123456789abcdef'): void
{
    Http::fake([
        'mozaiklabs.fr/oauth/token' => Http::response(['access_token' => 'jeton-d-acces', 'token_type' => 'Bearer'], 200),
        'mozaiklabs.fr/api/v1/odac/identity' => Http::response(['sub' => $sub, 'consent' => ['current' => $consent, 'version' => 'v-test']], 200),
    ]);
}

/** Starts a sign-in and returns the query sent to mozaiklabs.fr. */
function odac_start_signin($test, string $return = '/proposer'): array
{
    $go = $test->get('/connexion/mozaiklabs?return='.urlencode($return));
    $go->assertRedirect();
    parse_str((string) parse_url($go->headers->get('Location'), PHP_URL_QUERY), $q);

    return $q;
}

// ── The switch ───────────────────────────────────────────────────────────

it('keeps the whole contribution side closed by default', function () {
    config(['odac.proposals_open' => false]);
    foreach (['/proposer', '/proposer/fiche', '/connexion/mozaiklabs', '/connexion/mozaiklabs/retour'] as $url) {
        $this->get($url)->assertNotFound();
    }
    $this->withoutMiddleware(ValidateCsrfToken::class)->post('/proposer', [])->assertNotFound();
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('app.proposals_open', false));
});

it('stays closed while the legal texts are not validated, whatever the switch says', function () {
    config(['odac.legal.validated' => false]);
    $this->get('/proposer')->assertNotFound();
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('app.proposals_open', false));
});

it('ships with the switch off and no address written in the code', function () {
    $config = require base_path('config/odac.php');
    expect($config['proposals_open'])->toBeFalse()
        ->and($config['proposals']['notify_to'])->toBe('')
        ->and($config['proposals']['notify_from'])->toBe('')
        ->and($config['proposals']['github_token'])->toBe('')
        ->and($config['mozaik'])->not->toHaveKey('secret');
});

// ── Sign-in: OAuth + PKCE against mozaiklabs.fr ─────────────────────────

it('sends the person to the mozaiklabs.fr authorization server with PKCE', function () {
    $go = $this->get('/connexion/mozaiklabs?return='.urlencode('/proposer?device=atelier-demo/convertisseur-un'));
    $location = $go->headers->get('Location');
    expect($location)->toStartWith('https://mozaiklabs.fr/oauth/authorize?');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $q);

    expect($q['response_type'])->toBe('code')
        ->and($q['client_id'])->toBe('odac-site')
        ->and($q['redirect_uri'])->toEndWith('/connexion/mozaiklabs/retour')
        ->and($q['code_challenge_method'])->toBe('S256')
        ->and($q['code_challenge'])->toBe(MozaikOAuth::challenge(session('mozaik_verifier')))
        ->and($q['state'])->toBe(session('mozaik_state'))
        ->and($q)->not->toHaveKey('client_secret');
});

it('signs in with the code, keeps no name and no token, and returns to the page', function () {
    odac_mozaik_fake();
    $q = odac_start_signin($this, '/proposer?device=atelier-demo/convertisseur-un');
    $verifier = session('mozaik_verifier');

    $this->get('/connexion/mozaiklabs/retour?code=le-code&state='.$q['state'])
        ->assertRedirect('/proposer?device=atelier-demo/convertisseur-un')
        ->assertSessionHas('mozaik_user', fn ($u) => $u['sub'] === 'odac_0123456789abcdef' && $u['consent_version'] === 'v-test' && abs($u['at'] - time()) < 5);

    Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://mozaiklabs.fr/oauth/token'
        && $r['grant_type'] === 'authorization_code'
        && $r['code'] === 'le-code'
        && $r['code_verifier'] === $verifier
        && $r['client_id'] === 'odac-site'
        && ! isset($r['client_secret']));
    Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://mozaiklabs.fr/api/v1/odac/identity'
        && $r->hasHeader('Authorization', 'Bearer jeton-d-acces'));
});

it('refuses a callback whose state is not the one it sent', function () {
    odac_mozaik_fake();
    odac_start_signin($this);
    $this->get('/connexion/mozaiklabs/retour?code=le-code&state=autre-chose')
        ->assertRedirect('/proposer')
        ->assertSessionHas('mozaik_error', 'signin')
        ->assertSessionMissing('mozaik_user');
    Http::assertNothingSent();
});

it('refuses an error answer and an identity it cannot use', function (array $query, mixed $sub) {
    odac_mozaik_fake(sub: $sub);
    $q = odac_start_signin($this);
    $this->get('/connexion/mozaiklabs/retour?'.http_build_query($query + ['state' => $q['state']]))
        ->assertSessionHas('mozaik_error', 'signin')
        ->assertSessionMissing('mozaik_user');
})->with([
    'access denied' => [['error' => 'access_denied'], 'odac_0123456789abcdef'],
    'no identifier' => [['code' => 'c'], null],
    'an e-mail as identifier' => [['code' => 'c'], 'someone@example.test'],
]);

it('sends the person to mozaiklabs.fr for the consent, once', function () {
    odac_mozaik_fake(consent: false);
    $q = odac_start_signin($this, '/proposer/fiche');
    $consent = $this->get('/connexion/mozaiklabs/retour?code=c&state='.$q['state']);
    $location = (string) $consent->headers->get('Location');
    expect($location)->toStartWith('https://mozaiklabs.fr/odac/consentement?');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $c);
    expect($c['return'])->toContain('/connexion/mozaiklabs')->toContain(urlencode('/proposer/fiche'));
    $this->assertNull(session('mozaik_user'));

    // Back without having accepted: told so, not sent round again.
    $q = odac_start_signin($this, '/proposer/fiche');
    $this->get('/connexion/mozaiklabs/retour?code=c&state='.$q['state'])
        ->assertRedirect('/proposer/fiche')
        ->assertSessionHas('mozaik_error', 'consent')
        ->assertSessionMissing('mozaik_user');
});

it('never redirects off the site after sign-in', function (string $return) {
    expect(MozaikAuthController::safeReturn($return))->toBe('/proposer');
})->with(['https://ailleurs.example', '//ailleurs.example', '/\\ailleurs.example', 'proposer']);

// ── The form ─────────────────────────────────────────────────────────────

it('prefills the form from the sheet and is never cached', function () {
    $this->get('/proposer?device=atelier-demo/convertisseur-un&field=dsd_max')
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page->component('Propose')
            ->where('kind', 'change')
            ->where('device.odac_id', 'atelier-demo/convertisseur-un')
            ->where('field', 'dsd_max')
            ->where('user', null));
});

it('tells the page that someone is signed in, and nothing else', function () {
    $this->withSession(odac_signed_in())->get('/proposer')
        ->assertInertia(fn (Assert $page) => $page->where('user', ['signed_in' => true]));
});

it('refuses a proposal without a Mozaik Labs sign-in', function () {
    $this->withoutMiddleware(ValidateCsrfToken::class)
        ->post('/proposer', ['kind' => 'comment', 'odac_id' => 'atelier-demo/convertisseur-un', 'message' => 'Un commentaire assez long', 'licence' => '1'])
        ->assertForbidden();
    expect(OdacProposal::count())->toBe(0);
});

it('records a proposal as anonymous when no pseudonym is given', function () {
    $this->withoutMiddleware(ValidateCsrfToken::class)
        ->withSession(odac_signed_in())
        ->post('/proposer', [
            'kind' => 'change', 'odac_id' => 'atelier-demo/convertisseur-un', 'field' => 'dsd_max',
            'message' => 'Le manuel donne DSD512, pas DSD256.', 'source_url' => 'https://exemple.test/manuel.pdf',
            'pseudonym' => '  ', 'licence' => '1',
        ])
        ->assertRedirect('/proposer?device='.urlencode('atelier-demo/convertisseur-un'))
        ->assertSessionHas('proposal_sent');

    $p = OdacProposal::sole();
    expect($p->author_id)->toBe('odac_0123456789abcdef')
        ->and($p->author_pseudonym)->toBeNull()
        ->and($p->publicAuthor())->toBe('anonymous')
        ->and($p->consent_version)->toBe('v-test')
        ->and($p->licence_agreed_at)->not->toBeNull();
});

it('publishes a pseudonym only when one is chosen', function () {
    $this->withoutMiddleware(ValidateCsrfToken::class)
        ->withSession(odac_signed_in())
        ->post('/proposer', [
            'kind' => 'comment', 'odac_id' => 'atelier-demo/convertisseur-un',
            'message' => 'Un commentaire assez long.', 'pseudonym' => 'ecouteur-du-dimanche', 'licence' => '1',
        ])->assertRedirect();
    expect(OdacProposal::sole()->publicAuthor())->toBe('ecouteur-du-dimanche');
});

it('refuses a pseudonym that is an address, a link or the project speaking', function (string $pseudonym) {
    $this->withoutMiddleware(ValidateCsrfToken::class)
        ->withSession(odac_signed_in())
        ->post('/proposer', [
            'kind' => 'comment', 'odac_id' => 'atelier-demo/convertisseur-un',
            'message' => 'Un commentaire assez long.', 'pseudonym' => $pseudonym, 'licence' => '1',
        ])->assertSessionHasErrors('pseudonym');
    expect(OdacProposal::count())->toBe(0);
})->with(['@quelquun', 'moi@exemple.test', 'https://exemple.test', 'www.exemple.test', '[clic](x)', 'ODAC officiel', 'Tune Audio', 'tune-audio', 'Mozaik Labs', 'le curateur', 'Anonymous']);

it('checks the proposal before recording it', function (array $bad, string $error) {
    $base = ['kind' => 'change', 'odac_id' => 'atelier-demo/convertisseur-un', 'message' => 'Un message assez long', 'licence' => '1'];
    $this->withoutMiddleware(ValidateCsrfToken::class)
        ->withSession(odac_signed_in())
        ->post('/proposer', array_merge($base, $bad))
        ->assertSessionHasErrors($error);
    expect(OdacProposal::count())->toBe(0);
})->with([
    'no licence' => [['licence' => null], 'licence'],
    'unknown device' => [['odac_id' => 'nulle/part'], 'odac_id'],
    'new device without name' => [['kind' => 'new_device', 'odac_id' => null], 'device_name'],
    'change without device' => [['odac_id' => null], 'odac_id'],
    'not a web address' => [['source_url' => 'javascript:alert(1)'], 'source_url'],
    'too short' => [['message' => 'court'], 'message'],
]);

// ── The robot's pull request ─────────────────────────────────────────────

function odac_github_fake(string $headRepo = 'ODAC-Project/ODAC'): void
{
    Http::fake([
        "api.github.com/repos/{$headRepo}/git/ref/heads/site/*" => Http::response(['message' => 'Not Found'], 404),
        'api.github.com/repos/ODAC-Project/ODAC/git/ref/heads/main' => Http::response(['object' => ['sha' => str_repeat('a', 40)]], 200),
        "api.github.com/repos/{$headRepo}/git/refs" => Http::response(['ref' => 'x'], 201),
        "api.github.com/repos/{$headRepo}/contents/*" => Http::response(['content' => []], 201),
        'api.github.com/repos/ODAC-Project/ODAC/pulls' => Http::response(['html_url' => 'https://github.com/ODAC-Project/ODAC/pull/42'], 201),
    ]);
}

function odac_hostile_proposal(array $override = []): OdacProposal
{
    return OdacProposal::create(array_replace([
        'kind' => 'new_device', 'odac_id' => null,
        'device_name' => "Convertisseur @quelquun\n## Faux titre",
        'message' => "Bonjour @quelquun et @org/equipe, voyez https://piege.example et www.piege.example\nferme ``` puis #12 <img src=x>",
        'source_url' => 'https://exemple.test/@fabricant',
        'payload' => ['pcm_max_hz' => 768000, '_source' => ['url' => 'https://exemple.test/specs', 'quote' => 'USB: 44.1kHz to 768kHz @ 32bit', 'read_on' => '2026-11-30', 'names_subject' => true]],
        'author_id' => 'odac_0123456789abcdef',
        'author_pseudonym' => null,
        'licence_agreed_at' => now(),
    ], $override));
}

it('opens a pull request with the robot token, never an issue', function () {
    config(['odac.proposals.github_token' => 'jeton-du-robot']);
    odac_github_fake();
    $p = odac_hostile_proposal();
    (new OpenProposalPullRequest($p->id))->handle();

    Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), '/issues'));
    Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.github.com/repos/ODAC-Project/ODAC/git/refs'
        && $r['ref'] === "refs/heads/site/proposition-{$p->id}" && $r['sha'] === str_repeat('a', 40)
        && $r->hasHeader('Authorization', 'Bearer jeton-du-robot'));
    Http::assertSent(function (HttpRequest $r) use ($p) {
        if ($r->method() !== 'PUT') {
            return false;
        }
        $file = json_decode(base64_decode($r['content']), true);

        return str_ends_with($r->url(), '/contents/proposals/site/'.$p->created_at->format('Y-m-d').'-'.$p->id.'.json')
            && $r['branch'] === "site/proposition-{$p->id}"
            // The structured sheet and its quotation travel in the file.
            && $file['facts'] === ['pcm_max_hz' => 768000]
            && $file['source']['quote'] === 'USB: 44.1kHz to 768kHz @ 32bit'
            && $file['source_names_subject'] === true
            && $file['submitted_by'] === 'anonymous'
            && ! str_contains(json_encode($file), 'odac_0123456789abcdef');
    });
    Http::assertSent(function (HttpRequest $r) use ($p) {
        if ($r->url() !== 'https://api.github.com/repos/ODAC-Project/ODAC/pulls') {
            return false;
        }
        $body = $r['body'];

        return $r['head'] === "site/proposition-{$p->id}" && $r['base'] === 'main'
            && str_contains($body, '**anonymous**')
            // The quotation and the values are in the description as well.
            && str_contains($body, '44.1kHz to 768kHz')
            && str_contains($body, '"pcm_max_hz": 768000')
            && ! str_contains($body, 'odac_0123456789abcdef')
            // Nothing that pings, links or closes the fence.
            && ! preg_match('/@(?!\x{200B})/u', $body)
            && ! str_contains($body, 'https://piege.example')
            && ! str_contains($body, 'www.piege.example')
            && ! preg_match('/#\d/', $body)
            && ! str_contains($r['title'], "\n")
            && ! preg_match('/@(?!\x{200B})/u', $r['title']);
    });
    expect($p->fresh()->github_pr_url)->toBe('https://github.com/ODAC-Project/ODAC/pull/42')
        ->and($p->fresh()->status)->toBe('forwarded');
});

it('opens the pull request from the robot fork when one is configured', function () {
    config(['odac.proposals.github_token' => 'jeton-du-robot', 'odac.proposals.github_head_repo' => 'odac-robot/ODAC']);
    odac_github_fake('odac-robot/ODAC');
    $p = odac_hostile_proposal();
    (new OpenProposalPullRequest($p->id))->handle();

    Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.github.com/repos/ODAC-Project/ODAC/pulls'
        && $r['head'] === "odac-robot:site/proposition-{$p->id}" && $r['maintainer_can_modify'] === true);
    Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.github.com/repos/odac-robot/ODAC/git/refs');
});

it('sends nothing to GitHub while the robot has no token', function () {
    Http::fake();
    $p = odac_hostile_proposal();
    (new OpenProposalPullRequest($p->id))->handle();
    Http::assertNothingSent();
    expect($p->fresh()->github_pr_url)->toBeNull()->and($p->fresh()->status)->toBe('new');
});

it('keeps the proposal in the queue when GitHub refuses', function () {
    config(['odac.proposals.github_token' => 'jeton-du-robot']);
    Http::fake([
        'api.github.com/repos/ODAC-Project/ODAC/git/ref/heads/site/*' => Http::response([], 404),
        'api.github.com/repos/ODAC-Project/ODAC/git/ref/heads/main' => Http::response([], 401),
    ]);
    $p = odac_hostile_proposal();
    (new OpenProposalPullRequest($p->id))->handle();
    expect($p->fresh()->github_pr_url)->toBeNull();
    Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/pulls'));
});

it('makes free text inert for GitHub', function () {
    $block = GitHubText::block("a ```` b\n@x https://y.example");
    expect($block)->toStartWith('`````text')->toEndWith('`````')
        ->and($block)->not->toMatch('/@(?!\x{200B})/u')
        ->and($block)->not->toContain('https://y.example')
        ->and(GitHubText::inline("un\ndeux #3 @moi"))->toBe("un deux #\u{200B}3 @\u{200B}moi")
        ->and(GitHubText::code('a ` b'))->toBe('`` a ` b ``');
});

// ── Reading pages and legal pages ───────────────────────────────────────

it('keeps the reading pages free of session and cookies', function () {
    $this->get('/proposer'); // a session exists on the contribution side…
    foreach (['/', '/devices', '/pourquoi', '/conditions', '/confidentialite', '/atelier-demo/convertisseur-un'] as $url) {
        $response = $this->get($url)->assertOk();
        expect($response->headers->getCookies())->toBe([], "{$url} sets a cookie");
    }
});

it('serves the validated terms and privacy pages, indexable, with their version and a real contact', function (string $url, string $component, string $version) {
    $response = $this->get($url)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component($component)
            ->where('legal.validated', true)
            // Chaque page porte SA date : la notice de confidentialite a change
            // le 04/12 (le cookie odac_lang), les conditions non. Si les deux
            // valeurs redeviennent egales, c'est qu'un champ unique est revenu.
            ->where('legal.version', $version)
            ->where('legal.contact_url', 'contact@mozaiklabs.fr'));
    expect($response->headers->has('X-Robots-Tag'))->toBeFalse();
})->with([
    ['/conditions', 'Legal/Terms', '2026-12-01'],
    ['/confidentialite', 'Legal/Privacy', '2026-12-04'],
]);

it('discloses the odac_lang preference cookie in the privacy notice, in both languages', function () {
    $texte = file_get_contents(resource_path('js/Pages/Legal/Privacy.jsx'));

    // La page affirmait « ne deposent aucun cookie » alors que le navigateur en
    // ecrivait un pour un an. Ces formulations-la ne doivent pas revenir.
    $mortes = [
        'ne deposent aucun cookie',
        'ne déposent aucun cookie',
        'Reading pages set no cookie',
        'Les seules pages qui posent un cookie',
        'Only the contribution pages (/proposer and the sign-in) set a cookie',
    ];
    foreach ($mortes as $morte) {
        expect(str_contains($texte, $morte))
            ->toBeFalse("Privacy.jsx dit encore « {$morte} », ce qui est faux depuis odac_lang");
    }

    // Et le cookie doit etre nomme, dans les deux langues.
    foreach (['odac_lang', 'bouton FR/EN', 'FR/EN button', 'pendant un an', 'for one year'] as $attendu) {
        expect(str_contains($texte, $attendu))
            ->toBeTrue("Privacy.jsx ne dit pas « {$attendu} »");
    }
});

it('keeps no placeholder in the legal texts', function (string $file) {
    $text = file_get_contents(resource_path("js/Pages/Legal/{$file}.jsx"));
    expect($text)->not->toMatch('/\\[(?:à |to be |À |For the )/u')
        ->and($text)->not->toContain('BROUILLON')
        ->and($text)->not->toContain('DRAFT');
})->with(['Terms', 'Privacy']);

function odac_proposal_row(array $override = []): array
{
    return $override + ['kind' => 'comment', 'message' => 'm', 'author_id' => 'odac_x', 'licence_agreed_at' => now()];
}

it('asks mozaiklabs.fr again after an hour, so a withdrawn consent stops proposals', function () {
    $stale = ['mozaik_user' => ['sub' => 'odac_0123456789abcdef', 'consent_version' => 'v-test', 'at' => time() - MozaikAuthController::SIGN_IN_TTL - 1]];
    $this->withoutMiddleware(ValidateCsrfToken::class)->withSession($stale)->post('/proposer', ['kind' => 'comment', 'message' => 'Un fait sourcé.'])->assertForbidden();
    $this->withoutMiddleware(ValidateCsrfToken::class)->withSession(['mozaik_user' => ['sub' => 'odac_0123456789abcdef', 'consent_version' => 'v-test']])
        ->post('/proposer', ['kind' => 'comment', 'message' => 'Un fait sourcé.'])->assertForbidden();
    expect(OdacProposal::count())->toBe(0);
});

it('deletes proposals once the retention period is over', function () {
    $old = OdacProposal::query()->create(odac_proposal_row(['created_at' => now()->subMonths(12)->subDay()]));
    $recent = OdacProposal::query()->create(odac_proposal_row(['created_at' => now()->subMonths(11)]));
    $this->artisan('model:prune', ['--model' => [OdacProposal::class]])->assertSuccessful();
    expect(OdacProposal::query()->find($old->id))->toBeNull()
        ->and(OdacProposal::query()->find($recent->id))->not->toBeNull();
});

it('serves the terms and privacy pages as drafts, not indexed', function (string $url, string $component) {
    config(['odac.legal.validated' => false]);
    $this->get($url)->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (Assert $page) => $page->component($component)->where('legal.validated', false));
})->with([['/conditions', 'Legal/Terms'], ['/confidentialite', 'Legal/Privacy']]);

it('explains the levels on the why page', function () {
    $this->get('/pourquoi')->assertInertia(fn (Assert $page) => $page->component('Why')->has('figures.levels')->has('figures.identity'));
});

it('accepts a source address typed without http:// and stores it with one', function () {
    $this->withoutMiddleware(ValidateCsrfToken::class)
        ->withSession(odac_signed_in())
        ->post('/proposer', [
            'kind' => 'change', 'odac_id' => 'atelier-demo/convertisseur-un', 'field' => 'dsd_max',
            'message' => 'La page du fabricant donne DSD512.',
            'source_url' => 'exemple.test/fiche',
            'licence' => '1',
        ])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('proposal_sent');

    expect(OdacProposal::sole()->source_url)->toBe('https://exemple.test/fiche');
});

it('still refuses a source that is not an address at all', function () {
    $this->withoutMiddleware(ValidateCsrfToken::class)
        ->withSession(odac_signed_in())
        ->post('/proposer', [
            'kind' => 'change', 'odac_id' => 'atelier-demo/convertisseur-un',
            'message' => 'Un message assez long pour passer.',
            'source_url' => 'le manuel, page 12',
            'licence' => '1',
        ])
        ->assertSessionHasErrors('source_url');
    expect(OdacProposal::count())->toBe(0);
});

it('carries the reader\'s language to the consent page', function () {
    app()->setLocale('en');
    parse_str((string) parse_url(MozaikOAuth::consentUrl('/retour'), PHP_URL_QUERY), $q);
    expect($q['lang'])->toBe('en')->and($q['return'])->toBe('/retour');

    app()->setLocale('fr');
    parse_str((string) parse_url(MozaikOAuth::consentUrl('/retour'), PHP_URL_QUERY), $q);
    expect($q['lang'])->toBe('fr');
});

it('keeps /contribute answering, because three pages still link to it', function () {
    // The entry left the navigation bar; the route must not follow it out.
    // Devices/Show.jsx, Health.jsx and Home.jsx would all 404.
    $this->get('/contribute')->assertSuccessful();
});

it('refuses a comment that names no device, and says which field is missing', function () {
    // La regle du serveur, qui existait deja : une correction et un
    // commentaire se rattachent a un appareil. Elle est ecrite ici pour que
    // la page ait quelque chose a refleter.
    $this->withoutMiddleware(ValidateCsrfToken::class)
        ->withSession(odac_signed_in())
        ->post('/proposer', ['kind' => 'comment', 'message' => 'Un commentaire assez long.', 'licence' => '1'])
        ->assertSessionHasErrors('odac_id');
    expect(OdacProposal::count())->toBe(0);
});

it('never leaves the send button dead when no device is named', function () {
    // LE DEFAUT QUE CECI GARDE. Mesure du 02/12 en ligne : sur /proposer,
    // « Une correction » et « Un commentaire » n'ont pas d'appareil, et le
    // bouton portait `disabled={form.processing || needsDevice}`. On
    // choisissait, on remplissait les trois champs, on arrivait en bas, et il
    // n'y avait rien a presser. Aucun message, aucune trace, aucun recours :
    // le seul endroit ou la raison etait ecrite, c'etait le code.
    //
    // Et le refus que le serveur prononce - `withErrors(['odac_id' =>
    // 'required'])`, teste juste au-dessus - n'etait rendu nulle part dans la
    // page : meme en laissant partir la requete, il serait reste muet.
    $src = (string) file_get_contents(base_path('resources/js/Pages/Propose.jsx'));

    expect($src)->not->toContain('form.processing || needsDevice');
    expect($src)->toContain('if (needsDevice) {');
    expect($src)->toContain('form.errors.odac_id');
    expect($src)->toContain('odac-pick-device');

    // Et la phrase qui le dit existe dans les deux langues.
    foreach (['fr', 'en'] as $locale) {
        $textes = json_decode((string) file_get_contents(base_path("resources/js/i18n/{$locale}.json")), true, 64, JSON_THROW_ON_ERROR);
        expect($textes['propose']['device_needed'] ?? '')->not->toBe('', "{$locale}: propose.device_needed");
    }
});
