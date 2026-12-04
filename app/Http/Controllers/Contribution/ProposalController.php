<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Http\Controllers\Contribution;

use App\Http\Controllers\Controller;
use App\Jobs\NotifyCuratorOfProposal;
use App\Jobs\OpenProposalPullRequest;
use App\Models\OdacDevice;
use App\Models\OdacProposal;
use App\Support\Odac\Contribution;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Propose a new device, a correction or a comment, in free text. The page
 * exists only while the contribution side is open (EnsureProposalsOpen);
 * sending needs a Mozaik Labs sign-in, whose consent is kept on mozaiklabs.fr.
 * Without an account, the page points to docs/CONTRIBUTING.md: a pull request
 * of one's own, never an issue.
 */
class ProposalController extends Controller
{
    public function create(Request $request): SymfonyResponse
    {
        $device = null;
        if (is_string($id = $request->query('device')) && $id !== '') {
            $row = OdacDevice::query()->where('odac_id', $id)->first();
            $device = $row ? ['odac_id' => $row->odac_id, 'brand' => $row->brand_name, 'model' => $row->model_name] : null;
        }
        $kind = in_array($request->query('type'), OdacProposal::KINDS, true) ? $request->query('type') : ($device ? 'change' : 'new_device');
        $field = is_string($request->query('field')) && preg_match('/^[a-z0-9_.]{1,64}$/', $request->query('field')) ? $request->query('field') : null;

        $response = Inertia::render('Propose', [
            'kind' => $kind,
            'device' => $device,
            'field' => $field,
            'user' => self::signedIn($request),
            'signin_failed' => $request->session()->get('mozaik_error') === 'signin',
            'consent_missing' => $request->session()->get('mozaik_error') === 'consent',
            'sent' => $request->session()->get('proposal_sent'),
        ])->toResponse($request);
        // Per person (who is signed in, what was sent): never in a shared cache.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function store(Request $request): RedirectResponse
    {
        $user = MozaikAuthController::user($request);
        abort_unless($user !== null, 403);

        // The scheme a person did not type, added before the url rule looks.
        // `exemple.com/fiche` is how an address gets written; refusing it sent
        // someone with the right page back to find a protocol.
        $request->merge(['source_url' => Contribution::normaliseSourceUrl($request->input('source_url'))]);

        $data = $request->validate([
            'kind' => ['required', Rule::in(OdacProposal::KINDS)],
            'odac_id' => ['nullable', 'string', 'max:191', Rule::exists('odac_devices', 'odac_id')],
            'field' => ['nullable', 'string', 'regex:/^[a-z0-9_.]{1,64}$/'],
            'device_name' => ['nullable', 'required_if:kind,new_device', 'string', 'max:191'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'source_url' => ['nullable', 'url:http,https', 'max:2048'],
            'pseudonym' => OdacProposal::PSEUDONYM_RULES,
            'licence' => ['accepted'],
        ]);
        if ($data['kind'] !== 'new_device' && empty($data['odac_id'])) {
            return back()->withErrors(['odac_id' => 'required'])->withInput();
        }

        $proposal = OdacProposal::create([
            'kind' => $data['kind'],
            'odac_id' => $data['odac_id'] ?? null,
            'field' => $data['field'] ?? null,
            'device_name' => $data['device_name'] ?? null,
            'message' => trim($data['message']),
            'source_url' => $data['source_url'] ?? null,
            'author_id' => (string) $user['sub'],
            'author_pseudonym' => OdacProposal::cleanPseudonym($data['pseudonym'] ?? null),
            'consent_version' => $user['consent_version'] ?? null,
            'licence_agreed_at' => now(),
        ]);
        // Retenu pour la pastille de compte, et pour rien d'autre : la
        // session ne porte que l'identifiant opaque, donc sans cela le site
        // n'a aucun nom a afficher a quelqu'un qui vient de contribuer.
        $request->session()->put('odac_pseudonym', $proposal->author_pseudonym);

        // L'ORDRE COMPTE, et il est tenu par le pilote `sync` : les deux
        // travaux sont enregistres apres la reponse et joues dans cet ordre,
        // donc la PR du robot existe quand le courriel est redige et le
        // curateur recoit le lien vers ce qu'il a a valider. Sans jeton du
        // robot, le courriel dit que la proposition attend dans la file.
        OpenProposalPullRequest::dispatch($proposal->id)->afterResponse();
        NotifyCuratorOfProposal::dispatch($proposal->id)->afterResponse();

        return redirect('/proposer'.($proposal->odac_id ? '?device='.urlencode($proposal->odac_id) : ''))
            ->with('proposal_sent', $proposal->id);
    }

    /**
     * What the pages may know of the person signed in: that they are, and
     * nothing else. The identifier stays in the session.
     *
     * LE PSEUDONYME DEJA CHOISI VOYAGE AVEC, et rien d'autre. Sans lui, qui
     * avait deja publie sous un nom devait le retaper a chaque proposition, et
     * une faute de frappe signait la suivante sous un autre nom. C'est une
     * valeur que la personne a elle-meme ecrite ici, pas une identite venue du
     * fournisseur : le nom du compte et l'adresse, eux, restent hors du site.
     *
     * @return array{signed_in: true, pseudonym: string|null}|null
     */
    public static function signedIn(Request $request): ?array
    {
        $user = MozaikAuthController::user($request);

        return $user !== null
            ? ['signed_in' => true, 'pseudonym' => OdacProposal::lastPseudonymFor((string) $user['sub'])]
            : null;
    }
}
