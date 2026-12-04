<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Http\Controllers\Contribution;

use App\Http\Controllers\Controller;
use App\Models\OdacProposal;
use App\Support\Odac\MozaikOAuth;
use App\Support\Odac\Query;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Sign-in with a Mozaik Labs account, by OAuth against mozaiklabs.fr (see
 * MozaikOAuth). Lives in the `contribution` middleware group, the only routes
 * of this site with a session, behind EnsureProposalsOpen.
 *
 * The consent is collected and kept on mozaiklabs.fr. When the identity says
 * the person has not accepted the current text, this site sends them there,
 * once; mozaiklabs.fr brings them back to /connexion/mozaiklabs, which starts
 * a fresh authorization that succeeds without a second login.
 */
class MozaikAuthController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        $state = Str::random(40);
        $verifier = Str::random(64);
        $request->session()->put('mozaik_state', $state);
        $request->session()->put('mozaik_verifier', $verifier);
        $request->session()->put('mozaik_return', self::safeReturn(Query::string($request->query('return'), '/proposer')));

        return redirect()->away(MozaikOAuth::authorizeUrl($state, $verifier, route('mozaik.callback')));
    }

    public function callback(Request $request): RedirectResponse
    {
        $state = (string) $request->session()->pull('mozaik_state', '');
        $verifier = (string) $request->session()->pull('mozaik_verifier', '');
        $return = self::safeReturn((string) $request->session()->pull('mozaik_return', '/proposer'));
        $code = $request->query('code');

        if ($state === '' || $verifier === '' || ! is_string($code) || $code === ''
            || ! hash_equals($state, Query::string($request->query('state')))) {
            return self::failed($return);
        }
        $token = MozaikOAuth::exchange($code, $verifier, route('mozaik.callback'));
        $identity = $token === null ? null : MozaikOAuth::identity($token);
        if ($identity === null) {
            return self::failed($return);
        }

        if (! $identity['consent_current']) {
            // Once only: a person who comes back without having accepted is
            // told so, not sent round again.
            if ($request->session()->pull('mozaik_consent_asked')) {
                return redirect($return)->with('mozaik_error', 'consent');
            }
            $request->session()->put('mozaik_consent_asked', true);

            return redirect()->away(MozaikOAuth::consentUrl(route('mozaik.redirect', ['return' => $return])));
        }

        $request->session()->forget('mozaik_consent_asked');
        $request->session()->regenerate();
        // `regenerate()` change l'identifiant mais GARDE les donnees : sans ce
        // `forget`, une connexion dans un navigateur ou quelqu'un n'avait pas
        // ferme sa session heritait de son pseudonyme. La valeur se recalcule
        // depuis la base au premier appel de `pseudonym()`.
        $request->session()->forget('odac_pseudonym');
        $request->session()->put('mozaik_user', [
            'sub' => $identity['sub'],
            'consent_version' => $identity['consent_version'],
            'at' => time(),
        ]);

        return redirect($return);
    }

    /**
     * What the account chip shows, and nothing more.
     *
     * The reading pages have NO SESSION — that is what keeps them in a shared
     * cache (bootstrap/app.php). So the chip cannot be rendered into their
     * HTML: it would make every page personal, and the cache would hand one
     * person's state to the next visitor. It asks here instead, after the page
     * has loaded, and the cached HTML stays the same for everyone.
     *
     * `no-store`: this answer is about one person and must never be kept.
     */
    public function state(Request $request): JsonResponse
    {
        return response()->json([
            'signed_in' => self::user($request) !== null,
            // The pseudonym last published under. Never the identifier: it
            // stays in the session.
            'pseudonym' => self::pseudonym($request),
            // The chip lives on pages that have no session and therefore no
            // CSRF token in their HTML. Signing out is a POST and must stay
            // one, so the token travels with the state, from the one place
            // that has a session to give it. Same origin only: a cross-origin
            // caller cannot read this answer.
            'token' => csrf_token(),
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * LE PSEUDONYME SURVIT A LA SESSION, ET IL LE DOIT.
     *
     * Il n'etait mis en session qu'a l'ENVOI d'une proposition. Quelqu'un qui
     * se connectait sans en envoyer - ou qui revenait le lendemain - voyait
     * « anonymous » alors qu'il avait deja publie sous un nom : la pastille
     * disait le contraire de ce que portaient ses contributions.
     *
     * On va donc le relire la ou il est deja ecrit, dans ses propres
     * propositions, une fois par session. `exists` et non `has` : une personne
     * qui n'a jamais choisi de pseudonyme vaut `null`, et `has` rendrait faux
     * pour cette valeur, ce qui relancerait la requete a chaque passage de la
     * pastille - c'est-a-dire a chaque page.
     */
    private static function pseudonym(Request $request): ?string
    {
        if ($request->session()->exists('odac_pseudonym')) {
            return $request->session()->get('odac_pseudonym');
        }
        $user = self::user($request);
        if ($user === null) {
            return null;
        }
        $pseudonym = OdacProposal::lastPseudonymFor((string) $user['sub']);
        $request->session()->put('odac_pseudonym', $pseudonym);

        return $pseudonym;
    }

    public function logout(Request $request): RedirectResponse
    {
        // `invalidate()`, PAS `forget('mozaik_user')`. Oublier la seule cle du
        // compte laissait `odac_pseudonym` derriere : sur un poste partage, A
        // se deconnectait, B se connectait dans le meme navigateur, et la
        // pastille de B affichait le pseudonyme de A - tandis que le
        // formulaire, qui relit la base, montrait le bon. C'est aussi ce que
        // /confidentialite promet : la session « disparait a la deconnexion ».
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // PAS vers /proposer : cette adresse rend 404 des que la contribution
        // est fermee, et la pastille propose la sortie depuis n'importe quelle
        // page. On revient d'ou l'on venait, et l'accueil sinon.
        return redirect(self::safeReturn((string) $request->input('return', '/'), '/'));
    }

    /**
     * How long a sign-in counts, whatever the activity: past it, the person
     * goes through mozaiklabs.fr again (no second login there), which reads
     * the consent afresh. A consent withdrawn on mozaiklabs.fr therefore
     * stops proposals from this site within this delay (/confidentialite).
     */
    public const SIGN_IN_TTL = 3600;

    /** The signed-in person, or null when absent or older than SIGN_IN_TTL. */
    public static function user(Request $request): ?array
    {
        $user = $request->session()->get('mozaik_user');
        if (! is_array($user) || ! isset($user['sub'], $user['at']) || time() - (int) $user['at'] > self::SIGN_IN_TTL) {
            return null;
        }

        return $user;
    }

    /** Only a path on this site: never an open redirect. */
    public static function safeReturn(string $return, string $defaut = '/proposer'): string
    {
        return preg_match('#^/(?!/)[^\s\\\\]*$#', $return) ? $return : $defaut;
    }

    private static function failed(string $return): RedirectResponse
    {
        return redirect($return)->with('mozaik_error', 'signin');
    }
}
