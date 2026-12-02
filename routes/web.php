<?php

// SPDX-License-Identifier: Apache-2.0

use App\Http\Controllers\Contribution\MozaikAuthController;
use App\Http\Controllers\Contribution\ProposalController;
use App\Http\Controllers\Contribution\SheetProposalController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\MirrorController;
use App\Http\Controllers\PageController;
use App\Http\Middleware\AnonymousAccountState;
use App\Http\Middleware\EnsureProposalsOpen;
use App\Support\Odac\Pointer;
use Illuminate\Support\Facades\Route;

// ── The mirror (delivery 1): what Tune and any other consumer reads ──────
Route::get('/latest.json', [MirrorController::class, 'latest'])->name('mirror.latest');
Route::get('/artifacts/{name}', [MirrorController::class, 'artifact'])
    ->where('name', Pointer::FILENAME_PATTERN)
    ->name('mirror.artifact');

// ── Public reading (deliveries 2 to 4) ───────────────────────────────────
// One-segment addresses: they can never collide with a sheet (two segments).
Route::get('/', [PageController::class, 'home'])->name('home');
Route::get('/devices', [DeviceController::class, 'index'])->name('devices.index');
Route::get('/brands', [PageController::class, 'brands'])->name('brands');
Route::get('/chips', [PageController::class, 'chips'])->name('chips');
Route::get('/compare', [PageController::class, 'compare'])->name('compare');
Route::get('/stats', [PageController::class, 'stats'])->name('stats');
Route::get('/health', [PageController::class, 'health'])->name('health');
Route::get('/contribute', [PageController::class, 'contribute'])->name('contribute');
Route::get('/help', [PageController::class, 'help'])->name('help');
Route::get('/pourquoi', [PageController::class, 'why'])->name('why');
// Terms and privacy of the contribution side, versioned in config odac.legal.
Route::get('/conditions', [PageController::class, 'terms'])->name('legal.terms');
Route::get('/confidentialite', [PageController::class, 'privacy'])->name('legal.privacy');

// ── Contribution (session, cookies, CSRF: the only routes that have them) ─
// Kept apart so every public page above stays session-less and cacheable.
// CLOSED (404) until odac.proposals_open AND the legal texts are validated
// (App\Support\Odac\Contribution::open).
// L'ETAT DU COMPTE, LU PAR LA PASTILLE, ET LA SORTIE.
//
// Ces deux-la ont une session mais PAS le verrou d'ouverture, et chacun pour sa
// raison. Les pages de lecture n'ont deliberement ni session ni cookie - c'est
// ce qui les garde en cache partage, et bootstrap/app.php le dit en toutes
// lettres - donc la pastille ne peut pas etre rendue dans leur HTML : elle
// demande son etat ici, apres coup, et le HTML mis en cache reste identique
// pour tout le monde.
//
// Et la deconnexion ne doit pas dependre de l'ouverture de la contribution :
// quelqu'un de connecte le jour ou elle ferme doit pouvoir sortir.
Route::middleware('contribution')->group(function () {
    Route::post('/deconnexion', [MozaikAuthController::class, 'logout'])->name('mozaik.logout');
});

// AnonymousAccountState PASSE AVANT le groupe, et c'est tout l'interet : il
// repond a qui n'a pas de cookie de session sans jamais atteindre
// StartSession. Sans lui, demander cet etat depuis chaque page deposait un
// cookie chez tous les lecteurs anonymes.
Route::get('/compte', [MozaikAuthController::class, 'state'])
    ->middleware([AnonymousAccountState::class, 'contribution'])
    ->name('account.state');

Route::middleware([EnsureProposalsOpen::class, 'contribution'])->group(function () {
    Route::get('/proposer', [ProposalController::class, 'create'])->name('proposals.create');
    Route::post('/proposer', [ProposalController::class, 'store'])->middleware('throttle:10,60')->name('proposals.store');
    // La fiche saisie champ par champ. Meme file, meme courriel, meme licence
    // que la proposition en texte ; seule la forme de la saisie change.
    Route::get('/proposer/fiche', [SheetProposalController::class, 'create'])->name('sheets.create');
    Route::post('/proposer/fiche', [SheetProposalController::class, 'store'])->middleware('throttle:10,60')->name('sheets.store');
    // L'ADRESSE QUE LES GENS VOIENT NE NOMME PAS LE FOURNISSEUR. `/connexion`
    // est ce qui s'affiche dans la barre et au survol d'un lien ; l'ancienne
    // adresse reste, parce qu'elle est la moitie d'un couple enregistre chez
    // le fournisseur et qu'on ne la change pas seul.
    //
    // Le RETOUR, lui, ne bouge pas : `<APP_URL>/connexion/mozaiklabs/retour`
    // est l'adresse de redirection declaree cote fournisseur, et la changer
    // ici sans l'y changer casse la connexion pour tout le monde.
    Route::get('/connexion', [MozaikAuthController::class, 'redirect'])->name('signin');
    Route::get('/connexion/mozaiklabs', [MozaikAuthController::class, 'redirect'])->name('mozaik.redirect');
    Route::get('/connexion/mozaiklabs/retour', [MozaikAuthController::class, 'callback'])->name('mozaik.callback');
});

// Sheet address: /<brand>/<model>, frozen once announced. Reserved first
// segments can never be a brand.
Route::get('/{brand}/{model}', [DeviceController::class, 'show'])
    ->where('brand', '(?!(?:artifacts|api|dist|odac|build|storage|up|proposer|connexion|deconnexion|compte|pourquoi|conditions|confidentialite)$)[a-z0-9][a-z0-9._-]*')
    ->where('model', '[a-z0-9][a-z0-9._-]*')
    ->name('devices.show');
