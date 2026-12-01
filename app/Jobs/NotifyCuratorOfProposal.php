<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Jobs;

use App\Models\OdacProposal;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Previent le curateur par courriel, via Resend, qu'une proposition est arrivee.
 *
 * POURQUOI CE TRAVAIL EXISTE : jusqu'au 01/12 une proposition etait ecrite en
 * base et plus rien ne bougeait. Il n'y avait aucun envoi de courriel dans
 * l'application - pas une variable MAIL_*, pas un Mail:: - donc la seule
 * personne qui pouvait agir sur une contribution devait penser a lancer
 * `php artisan odac:proposals` pour decouvrir qu'elle existait. Un formulaire
 * qui accepte un envoi sans prevenir personne est un formulaire qui perd des
 * contributions.
 *
 * Il part APRES OpenProposalPullRequest, en chaine, pour que le lien vers la
 * PR du robot soit deja connu quand le courriel est redige. Le relais GitHub
 * n'echoue jamais en levant : il journalise et rend la main, donc la chaine
 * n'est pas interrompue quand le jeton manque ou que l'API refuse.
 *
 * CE QUE LE COURRIEL NE PORTE JAMAIS : l'identifiant recu de mozaiklabs.fr
 * (`author_id`, opaque) et aucune adresse de contributeur - nous n'en tenons
 * pas. Le contributeur est son pseudonyme s'il en a choisi un, `anonymous`
 * sinon, comme dans la PR et comme dans le depot.
 *
 * Expediteur et destinataire viennent de l'environnement (ODAC_NOTIFY_FROM,
 * ODAC_NOTIFY_TO) : le depot est public, aucune adresse n'y est ecrite. L'un
 * des deux vide : aucun envoi, comme sans cle.
 */
class NotifyCuratorOfProposal implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $proposalId) {}

    /**
     * Same shelter as the forwarding job, and for the same reason: these run
     * as terminating callbacks one after the other, and a throw escapes into
     * the loop that runs them. This one is last today, so nothing follows it —
     * but that is an accident of order, not a property, and the next job added
     * after it would inherit the problem silently.
     *
     * A Resend outage must cost the mail, not the request.
     */
    public function handle(): void
    {
        try {
            $this->send();
        } catch (\Throwable $e) {
            Log::warning('odac: proposal notification not sent (exception)', [
                'id' => $this->proposalId,
                'class' => $e::class,
            ]);
        }
    }

    private function send(): void
    {
        $key = (string) config('odac.proposals.resend_key');
        $to = self::recipients((string) config('odac.proposals.notify_to'));
        $from = (string) config('odac.proposals.notify_from');
        $proposal = OdacProposal::find($this->proposalId);

        // Une cle vide n'est pas une panne : la proposition reste dans la file.
        // `notified_at` garde contre un second envoi si la file rejoue.
        if ($key === '' || $to === [] || $from === '' || ! $proposal || $proposal->notified_at) {
            return;
        }

        $response = Http::withToken($key)
            ->acceptJson()
            ->timeout(15)
            ->post('https://api.resend.com/emails', [
                'from' => $from,
                'to' => $to,
                'subject' => self::subject($proposal),
                'text' => self::body($proposal),
            ]);

        if ($response->successful()) {
            $proposal->forceFill(['notified_at' => now()])->save();
        } else {
            // Journalise sans le corps : il contient le texte du contributeur.
            Log::warning('odac: proposal notification not sent', [
                'id' => $proposal->id,
                'status' => $response->status(),
            ]);
        }
    }

    /** At most this many recipients: a typo in the .env must not mail a crowd. */
    public const MAX_RECIPIENTS = 5;

    /**
     * ODAC_NOTIFY_TO is a comma-separated list. Each entry is trimmed, only
     * valid addresses are kept, duplicates dropped, at most MAX_RECIPIENTS.
     * An empty result means no mail at all.
     *
     * @return list<string>
     */
    public static function recipients(string $list): array
    {
        $valid = array_filter(
            array_map('trim', explode(',', $list)),
            fn (string $a) => $a !== '' && filter_var($a, FILTER_VALIDATE_EMAIL) !== false,
        );

        return array_slice(array_values(array_unique($valid)), 0, self::MAX_RECIPIENTS);
    }

    public static function subject(OdacProposal $p): string
    {
        $what = [
            'new_device' => 'Nouvel appareil',
            'change' => 'Correction',
            'comment' => 'Commentaire',
        ][$p->kind] ?? $p->kind;
        $subject = $p->odac_id ?? $p->device_name ?? '(sans sujet)';
        $forme = $p->payload ? 'fiche' : 'texte';

        return mb_substr("[ODAC] {$what} ({$forme}) : {$subject}", 0, 200);
    }

    public static function body(OdacProposal $p): string
    {
        $l = [];
        $l[] = "Une proposition est arrivée sur odac.tune.audio, signée {$p->publicAuthor()} (compte Mozaik Labs).";
        $l[] = '';
        $l[] = 'Genre      : '.$p->kind;
        if ($p->odac_id) {
            $l[] = 'Fiche      : https://odac.tune.audio/'.$p->odac_id;
        }
        if ($p->device_name) {
            $l[] = 'Appareil   : '.$p->device_name;
        }
        if ($p->field) {
            $l[] = 'Champ      : '.$p->field;
        }
        if ($p->source_url) {
            $l[] = 'Source     : '.$p->source_url;
        }
        $l[] = 'Licence    : acceptée le '.$p->licence_agreed_at->toDateString().' (CC BY-SA 4.0 pour les données)';

        // Le lien que Rémi a demandé : ce qu'il y a à valider, quand ça existe.
        if ($p->github_pr_url) {
            $l[] = 'À valider  : '.$p->github_pr_url;
        } else {
            // NOMMER CE QUI EXISTE. Cette ligne renvoyait a « la console du
            // curateur » : il n'y en a pas, et il n'y en a jamais eu - aucune
            // route du site ne porte ce nom. Un courriel qui envoie vers une
            // page imaginaire fait perdre plus de temps qu'un courriel qui ne
            // dit rien.
            $l[] = 'À valider  : aucune PR pour l\'instant (pas de jeton du robot, ou GitHub a refusé) : la proposition attend dans la file du site.';
            $l[] = '             La voir    : php artisan odac:proposals';
            $l[] = '             La classer : php artisan odac:proposals --done='.$p->id;
        }

        if (is_array($p->payload) && $p->payload !== []) {
            $l[] = '';
            $l[] = '--- Champs saisis dans le formulaire ---';
            foreach (self::flatten($p->payload) as $cle => $valeur) {
                $l[] = sprintf('  %-34s %s', $cle, $valeur);
            }
        }

        if (trim((string) $p->message) !== '') {
            $l[] = '';
            $l[] = '--- Ce que le contributeur écrit ---';
            foreach (preg_split('/\R/', $p->message) as $ligne) {
                $l[] = '  '.$ligne;
            }
        }

        $l[] = '';
        $l[] = 'Rien n\'est entré dans le dépôt : une proposition se transforme en fiche ou en preuve';
        $l[] = 'par un curateur, avec sa source, et c\'est la CI qui la valide ensuite.';

        return implode("\n", $l);
    }

    /**
     * Aplatit `inputs.usb.pcm_max_hz` pour que le courriel soit lisible en
     * texte brut. Pas de recursion profonde : la charge du formulaire a deux
     * niveaux au plus, par construction.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, string>
     */
    public static function flatten(array $payload): array
    {
        $plat = [];
        foreach ($payload as $cle => $valeur) {
            if (is_array($valeur)) {
                foreach ($valeur as $sous => $v) {
                    $plat[$cle.'.'.$sous] = is_array($v) ? json_encode($v) : self::lisible($v);
                }

                continue;
            }
            $plat[$cle] = self::lisible($valeur);
        }

        return $plat;
    }

    private static function lisible(mixed $v): string
    {
        return match (true) {
            $v === true => 'oui',
            $v === false => 'non',
            $v === null => '(vide)',
            default => (string) $v,
        };
    }
}
