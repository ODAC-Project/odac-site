<?php

// SPDX-License-Identifier: Apache-2.0

use App\Models\OdacProposal;
use App\Http\Middleware\AnonymousAccountState;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

beforeEach(function () {
    config([
        'odac.proposals_open' => true,
        'odac.legal.validated' => true,
        'odac.mozaik.client_id' => 'odac-site',
    ]);
});

it('tells a stranger that nobody is signed in', function () {
    $this->getJson('/compte')
        ->assertSuccessful()
        ->assertJson(['signed_in' => false, 'pseudonym' => null])
        ->assertHeader('Cache-Control', 'no-store, private');
});

it('names the pseudonym last published under, and never the identifier', function () {
    // La garde anonyme est ecartee ici : elle a son propre test, plus bas, et
    // c'est le CONTRAT DU CONTROLEUR qu'on verifie - ce qu'il dit d'une
    // personne connectee, et ce qu'il tait. Simuler un cookie de session
    // valide ne testerait que la plomberie de chiffrement.
    $r = $this->withSession([
        'mozaik_user' => ['sub' => 'odac_0123456789abcdef', 'at' => time()],
        'odac_pseudonym' => 'un-pseudonyme',
    ])->withoutMiddleware(AnonymousAccountState::class)
        ->getJson('/compte')->assertSuccessful();

    $r->assertJson(['signed_in' => true, 'pseudonym' => 'un-pseudonyme']);
    expect($r->json())->not->toHaveKey('sub')
        ->and(json_encode($r->json()))->not->toContain('odac_0123456789abcdef');
});

it('carries a CSRF token, because the pages the chip sits on have none', function () {
    $r = $this->withSession(['mozaik_user' => ['sub' => 'odac_0123456789abcdef', 'at' => time()]])
        ->withoutMiddleware(AnonymousAccountState::class)
        ->getJson('/compte');
    expect($r->json('token'))->toBeString()->not->toBe('');
});

it('opens no session for a stranger, and sets no cookie on them', function () {
    // THE DEFECT THIS GUARDS. The chip asks for this on EVERY page. `/compte`
    // sits behind StartSession and the controller calls csrf_token(), so every
    // anonymous reader of a public registry was handed a session cookie and an
    // XSRF-TOKEN, and the server opened a session per visit. The HTML stayed
    // shareable - which is what I had checked - while /confidentialite
    // promises in so many words that the reading pages set no cookie.
    $r = $this->getJson('/compte')->assertSuccessful();

    expect($r->headers->getCookies())->toBe([])
        ->and($r->json())->toBe(['signed_in' => false, 'pseudonym' => null]);
});

it('lets someone sign out even once the contribution has closed', function () {
    // The way out must not depend on the way in still being open.
    config(['odac.proposals_open' => false]);
    $this->withoutMiddleware(ValidateCsrfToken::class)
        ->withSession(['mozaik_user' => ['sub' => 'odac_0123456789abcdef', 'at' => time()]])
        ->post('/deconnexion')->assertRedirect();
    $this->assertNull(session('mozaik_user'));

    // And the chip can still read its state to offer it.
    $this->getJson('/compte')->assertSuccessful();
});

it('keeps the reading pages in a shared cache, with no session of their own', function () {
    // THE ARCHITECTURE THIS CHANGE HAD TO RESPECT. The chip is fetched after
    // the page precisely so that these stay identical for every visitor; a
    // first attempt shared the account state in the page props and broke this.
    foreach (['/', '/pourquoi', '/devices', '/contribute'] as $url) {
        $r = $this->get($url)->assertSuccessful();
        // `toContain` takes several needles, not a message: a message passed
        // there becomes a second thing to look for, and the test fails on its
        // own explanation.
        expect($r->headers->get('Cache-Control'))->toContain('public')
            ->and($r->headers->getCookies())->toBe([]);
    }
});

it('offers a sign-in address that does not name the provider', function () {
    $this->get('/connexion')->assertRedirectContains('mozaiklabs.fr/oauth/authorize');
    // The old one keeps working: it is half of a pair registered elsewhere.
    $this->get('/connexion/mozaiklabs')->assertRedirectContains('mozaiklabs.fr/oauth/authorize');
});

it('remembers the pseudonym when a proposal is sent, for the chip to show', function () {
    $this->dist = odac_publish(odac_tmp_dir('dist'), odac_demo_jsonl());
    $this->artisan('odac:ingest', ['--source' => $this->dist['dir']])->assertSuccessful();

    $this->withoutMiddleware(ValidateCsrfToken::class)
        ->withSession(['mozaik_user' => ['sub' => 'odac_0123456789abcdef', 'at' => time()]])
        ->post('/proposer', [
            'kind' => 'change', 'odac_id' => 'atelier-demo/convertisseur-un',
            'message' => 'Le manuel donne DSD512.', 'pseudonym' => 'brassens', 'licence' => '1',
        ])->assertSessionHas('odac_pseudonym', 'brassens');

    expect(OdacProposal::sole()->author_pseudonym)->toBe('brassens');
});

it('links to an address that does not name the provider', function () {
    // The href is read by anyone who hovers a link or looks at the address
    // bar, so it counts as what people see. The route itself stays, because it
    // is half of a pair registered on the provider's side.
    $pages = glob(resource_path('js/Pages/*.jsx')) ?: [];
    expect(count($pages))->toBeGreaterThan(5);
    foreach (array_merge($pages, glob(resource_path('js/Components/*.jsx')) ?: []) as $file) {
        expect((string) file_get_contents($file))
            ->not->toContain('/connexion/mozaiklabs', basename($file));
    }
});

it('names Tune Audio, and no longer the provider, in what people read', function () {
    foreach (['fr', 'en'] as $locale) {
        $textes = json_decode((string) file_get_contents(base_path("resources/js/i18n/{$locale}.json")), true, 64, JSON_THROW_ON_ERROR);
        $plat = json_encode($textes, JSON_UNESCAPED_UNICODE);
        expect($plat)->not->toMatch('/[Mm]ozaik/', "{$locale}: the interface must not name the provider");
    }
});

it('sends the sign-in through a real link, never an Inertia visit', function () {
    // `/connexion` repond une redirection 302 vers mozaiklabs.fr. Un Link
    // d'Inertia part en XHR et attend une reponse Inertia : il ne peut pas
    // suivre une redirection vers un autre domaine, donc le clic de la
    // pastille ne faisait rien, pendant que le bouton de /proposer - une
    // balise a depuis le debut - marchait.
    $source = file_get_contents(resource_path('js/Components/AccountChip.jsx'));

    expect($source)->toContain('href={`/connexion?return=${encodeURIComponent(returnTo)}`}')
        ->and($source)->not->toContain('</Link>')
        ->and($source)->not->toContain("import { Link,");
});
