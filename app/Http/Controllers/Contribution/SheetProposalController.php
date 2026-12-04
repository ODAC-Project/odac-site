<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Http\Controllers\Contribution;

use App\Http\Controllers\Controller;
use App\Jobs\NotifyCuratorOfProposal;
use App\Jobs\OpenProposalPullRequest;
use App\Models\OdacDevice;
use App\Models\OdacProposal;
use App\Support\Odac\Contribution;
use App\Support\Odac\FieldForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Le second chemin de contribution : une fiche saisie champ par champ, et non
 * un message en prose. Demande par Remi le 01/12 - « une interface qui permet
 * de renseigner les caracteristiques d'un DAC ou de les modifier ».
 *
 * CE QUI LE DISTINGUE DU FORMULAIRE D'OPRA, dont il reprend le parcours : la
 * SOURCE EST DEMANDEE AVANT LES CHIFFRES, et sa citation est obligatoire. La
 * regle d'entree d'ODAC est qu'aucune revendication n'existe sans une source
 * qui cite les mots portant le fait - `docs/CONTRIBUTING.md` : « A source that
 * does not quote the words carrying the fact is an address, not evidence. » Un
 * formulaire qui prend les chiffres d'abord et demande la source apres recolte
 * des chiffres sans source, que le catalogue doit ensuite refuser. Celui-ci
 * recolte dans l'ordre ou le validateur lit.
 *
 * OU VA LA SOUMISSION : dans la file du site, avec un courriel au curateur,
 * puis en PR ouverte par le compte robot d'ODAC (decision du 25/11 : « une PR,
 * pas une issue »). La fiche structuree ET sa citation partent dans la PR
 * (OpenProposalPullRequest), dans le fichier et dans la description. Tant que
 * le jeton du robot n'existe pas, la proposition attend dans la file et le
 * courriel le dit ; ce formulaire ne change pas le jour ou il existe.
 */
class SheetProposalController extends Controller
{
    public function create(Request $request): SymfonyResponse
    {
        $device = null;
        if (is_string($id = $request->query('device')) && $id !== '') {
            $row = OdacDevice::query()->where('odac_id', $id)->first();
            $device = $row ? [
                'odac_id' => $row->odac_id,
                'brand' => $row->brand_name,
                'model' => $row->model_name,
                // Ce que la fiche porte deja : le formulaire montre la valeur
                // en place a cote de chaque champ, pour qu'un contributeur
                // corrige en connaissance et n'ecrase pas sans le savoir.
                'current' => self::current($row->data ?? []),
            ] : null;
        }

        $response = Inertia::render('ProposeSheet', [
            'device' => $device,
            'fields' => FieldForm::fields(),
            'inputs' => FieldForm::INPUTS,
            'user' => ProposalController::signedIn($request),
            'signin_failed' => $request->session()->get('mozaik_error') === 'signin',
            'consent_missing' => $request->session()->get('mozaik_error') === 'consent',
            'sent' => $request->session()->get('proposal_sent'),
        ])->toResponse($request);
        // Par personne (qui est connecte, ce qui vient d'etre envoye).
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

        $data = $request->validate(array_merge([
            'odac_id' => ['nullable', 'string', 'max:191', Rule::exists('odac_devices', 'odac_id')],
            'device_name' => ['nullable', 'required_without:odac_id', 'string', 'max:191'],
            // La source, et elle n'est pas optionnelle.
            'source_url' => ['required', 'url:http,https', 'max:2048'],
            'source_quote' => ['required', 'string', 'min:10', 'max:300'],
            'source_names_subject' => ['required', 'boolean'],
            'read_on' => ['required', 'date', 'before_or_equal:today'],
            'message' => ['nullable', 'string', 'max:5000'],
            'pseudonym' => OdacProposal::PSEUDONYM_RULES,
            'licence' => ['accepted'],
        ], FieldForm::rules()));

        $payload = FieldForm::clean((array) ($data['payload'] ?? []));
        if ($payload === []) {
            // Une fiche sans un seul fait n'est pas une fiche. Le validateur
            // d'ODAC refuse d'ailleurs « a claim that asserts nothing ».
            return back()->withErrors(['payload' => 'nothing'])->withInput();
        }

        // La source voyage DANS la charge, parce qu'elle en fait partie : un
        // curateur ne doit jamais avoir a aller chercher ailleurs d'ou vient un
        // chiffre qu'il est en train de recopier.
        $payload['_source'] = [
            'url' => $data['source_url'],
            'quote' => trim($data['source_quote']),
            'read_on' => $data['read_on'],
            'names_subject' => (bool) $data['source_names_subject'],
        ];

        $proposal = OdacProposal::create([
            'kind' => empty($data['odac_id']) ? 'new_device' : 'change',
            'odac_id' => $data['odac_id'] ?? null,
            'field' => null,
            'device_name' => $data['device_name'] ?? null,
            'payload' => $payload,
            'message' => trim((string) ($data['message'] ?? '')),
            'source_url' => $data['source_url'],
            'author_id' => (string) $user['sub'],
            'author_pseudonym' => OdacProposal::cleanPseudonym($data['pseudonym'] ?? null),
            'consent_version' => $user['consent_version'] ?? null,
            'licence_agreed_at' => now(),
        ]);

        // Retenu pour la pastille de compte, et pour rien d'autre : la
        // session ne porte que l'identifiant opaque, donc sans cela le site
        // n'a aucun nom a afficher a quelqu'un qui vient de contribuer.
        $request->session()->put('odac_pseudonym', $proposal->author_pseudonym);

        // Meme ordre que pour une proposition en texte : relayer, puis prevenir.
        OpenProposalPullRequest::dispatch($proposal->id)->afterResponse();
        NotifyCuratorOfProposal::dispatch($proposal->id)->afterResponse();

        return redirect('/proposer/fiche'.($proposal->odac_id ? '?device='.urlencode($proposal->odac_id) : ''))
            ->with('proposal_sent', $proposal->id);
    }

    /**
     * Les valeurs deja en place, pour les champs que le formulaire offre.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function current(array $data): array
    {
        $deja = [];
        foreach (array_keys(FieldForm::fields()) as $nom) {
            if (array_key_exists($nom, $data)) {
                $deja[$nom] = $data[$nom];
            }
        }
        if (is_array($data['inputs'] ?? null)) {
            $deja['inputs'] = $data['inputs'];
        }

        return $deja;
    }
}
