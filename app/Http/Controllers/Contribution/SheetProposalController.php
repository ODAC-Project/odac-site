<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Http\Controllers\Contribution;

use App\Http\Controllers\Controller;
use App\Jobs\ForwardProposalToGitHub;
use App\Jobs\NotifyCuratorOfProposal;
use App\Models\OdacDevice;
use App\Models\OdacProposal;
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
 * OU VA LA SOUMISSION, et c'est une decision de Remi du 01/12 : dans la file de
 * moderation du site d'abord, avec un courriel au curateur ; la PR vient
 * ensuite. La raison n'est pas un doute sur le mecanisme - `ODAC/DECISIONS.md`
 * du 25/11 a tranche « une PR, pas une issue », parce que la validation
 * automatique est ce qui distingue ODAC d'OPRA - mais un ordre de livraison :
 * le compte robot vient en dernier, apres le fichier LICENSE, donc le jeton
 * d'ecriture n'existe pas encore. Le jour ou il existe, le meme enregistrement
 * part en PR sans que ce formulaire change.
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
            'user' => $request->session()->get('mozaik_user'),
            'signin_enabled' => (string) config('odac.mozaik.secret') !== '',
            'signin_failed' => (bool) $request->session()->get('mozaik_error'),
            'sent' => $request->session()->get('proposal_sent'),
        ])->toResponse($request);
        // Par personne (qui est connecte, ce qui vient d'etre envoye).
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->session()->get('mozaik_user');
        abort_unless(is_array($user) && isset($user['sub']), 403);

        $data = $request->validate(array_merge([
            'odac_id' => ['nullable', 'string', 'max:191', Rule::exists('odac_devices', 'odac_id')],
            'device_name' => ['nullable', 'required_without:odac_id', 'string', 'max:191'],
            // La source, et elle n'est pas optionnelle.
            'source_url' => ['required', 'url:http,https', 'max:2048'],
            'source_quote' => ['required', 'string', 'min:10', 'max:300'],
            'source_names_subject' => ['required', 'boolean'],
            'read_on' => ['required', 'date', 'before_or_equal:today'],
            'message' => ['nullable', 'string', 'max:5000'],
            'pseudonym' => ['required', 'string', 'max:64'],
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
            'author_pseudonym' => trim($data['pseudonym']),
            'licence_agreed_at' => now(),
        ]);

        // Meme ordre que pour une proposition en texte : relayer, puis prevenir.
        ForwardProposalToGitHub::dispatch($proposal->id)->afterResponse();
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
