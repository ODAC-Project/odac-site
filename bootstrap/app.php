<?php

// SPDX-License-Identifier: Apache-2.0

use App\Http\Middleware\AnonymousAccountState;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetLocale;
use App\Support\Odac\Locale;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Public, read-only site: no session, no cookie, nothing to protect
        // with CSRF. Responses stay cacheable by any shared cache. The
        // contribution routes have their own group below.
        $middleware->web(remove: [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            ValidateCsrfToken::class,
        ], append: [
            SetLocale::class,
            HandleInertiaRequests::class,
        ]);
        // The contribution routes, and only they, get a session, cookies and
        // CSRF: a sign-in and a form need them, and keeping them off the
        // reading pages keeps those cacheable by any shared cache.
        // AVANT StartSession, ET IL FAUT LE DIRE. Laravel reordonne les
        // middlewares selon sa liste de priorite : declarer le notre en tete
        // d'une route ne suffit pas, StartSession etait hisse devant lui et
        // ouvrait la session avant qu'il ait pu repondre. Mesure du 02/12 :
        // une requete anonyme sur /compte repartait quand meme avec un cookie
        // odac-session.
        $middleware->prependToPriorityList(
            before: EncryptCookies::class,
            prepend: AnonymousAccountState::class,
        );
        // LA LANGUE N'EST PAS CHIFFREE, ET SANS CELA /proposer EST TOUJOURS EN
        // FRANCAIS. `odac_lang` est ecrit en clair par le bouton FR/EN dans le
        // navigateur ; EncryptCookies, present dans le groupe ci-dessous,
        // essaie de le dechiffrer, echoue et le RETIRE de la requete. SetLocale
        // ne voit alors plus rien et retombe sur Accept-Language.
        //
        // Mesure du 03/12/2026, avec Accept-Language francais et
        // `Cookie: odac_lang=en` :
        //   /contribute -> en      /pourquoi -> en      /proposer -> fr
        // Les deux premieres n'ont pas EncryptCookies, la troisieme si. C'est
        // la seule difference entre elles.
        $middleware->encryptCookies(except: [Locale::COOKIE]);
        $middleware->group('contribution', [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            ValidateCsrfToken::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
