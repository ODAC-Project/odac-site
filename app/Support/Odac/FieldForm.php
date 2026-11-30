<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Support\Odac;

use Illuminate\Validation\Rule;

/**
 * De quoi dessiner et valider le formulaire structure de fiche.
 *
 * POURQUOI CETTE TABLE EXISTE ICI. L'artefact porte deux choses utiles et pas
 * la troisieme : `vocabulary/completeness` donne les champs par niveau, et
 * `vocabulary/fields` donne une PROSE par champ - ce que le champ veut dire,
 * et souvent le piege a eviter. Il ne donne pas de type ni d'enumeration. Donc
 * le niveau et l'aide en ligne viennent de l'artefact, et seuls les types sont
 * ici. Chaque enumeration porte d'ou elle vient : si l'une d'elles derive, le
 * commentaire dit ou verifier.
 *
 * CE QUE LE FORMULAIRE N'OFFRE PAS, et c'est delibere :
 *  - `device_correction_profile` et `correctable` (niveau 4) : ils viennent
 *    d'une mesure en laboratoire, pas d'un formulaire ;
 *  - `device_match`, `usb.vid`, `usb.pid` : une identite USB se LIT sur
 *    l'appareil, et le vocabulaire refuse une identite inventee - « An invented
 *    identity makes software assert a technology, a modulator order and a level
 *    offset for the wrong hardware » ;
 *  - `chip` en texte libre est offert, parce que le vocabulaire le definit
 *    comme « what the conversion stage actually is, in words ».
 */
final class FieldForm
{
    /**
     * Les six classes de convertisseur, dans le vocabulaire d'ODAC.
     *
     * Les quatre premieres sont l'enumeration `technology` telle que
     * `vocabulary/fields` la decrit : « What the conversion stage IS:
     * delta_sigma, r2r, discrete_dsd, fpga. » Les deux dernieres ne sont pas
     * des valeurs mais les DEUX ETATS que le catalogue distingue deja, et qu'il
     * ne faut surtout pas confondre :
     *  - `unknown` : la question a ete posee et personne ne sait. C'est un fait
     *    sur l'endroit ou depenser un effort.
     *  - (vide) : personne n'a rempli. La cascade remonte alors a la marque ou
     *    a la famille de puce, et le moteur prend la branche prudente.
     *
     * Le greffon TESS pose la meme question avec six classes, dont « Non
     * etabli » et « Non identifie ». Elles s'appliquent ici sur `unknown` et
     * sur l'absence, dans cet ordre.
     */
    public const TECHNOLOGY = ['delta_sigma', 'r2r', 'discrete_dsd', 'fpga', 'unknown'];

    /** `vocabulary/fields` : « switchable, good, simple, weak ». */
    public const ANALOG_FILTER = ['switchable', 'good', 'simple', 'weak', 'unknown'];

    /** `vocabulary/fields` : « Highest DSD rate accepted, named: DSD64 … DSD1024 ». */
    public const DSD_MAX = ['DSD64', 'DSD128', 'DSD256', 'DSD512', 'DSD1024', 'unknown'];

    /**
     * Les cadences PCM que les fabricants publient reellement. Une liste
     * fermee plutot qu'un entier libre, parce que les plafonds du catalogue
     * sont des cadences nommees et qu'une faute de frappe sur un entier passe
     * inapercue : 384000 saisi 38400 reste un nombre plausible.
     */
    public const PCM_MAX_HZ = [44100, 48000, 88200, 96000, 176400, 192000, 352800, 384000, 705600, 768000, 1536000];

    /** `vocabulary/fields` : la longueur de mot ACCEPTEE, pas la resolution. */
    public const BITS = [16, 24, 32];

    /** Les entrees, telles que `database/interfaces` les nomme. */
    public const INPUTS = [
        'usb', 'spdif_coax', 'spdif_optical', 'aes_ebu', 'i2s', 'hdmi', 'adat', 'bluetooth',
    ];

    /**
     * Le type de chaque champ offert, et le niveau qu'il sert. Le niveau n'est
     * PAS lu ici pour decider quoi que ce soit : il n'est la que pour grouper
     * le formulaire et dire au contributeur ce que ses cinq minutes debloquent,
     * ce qui est l'argument meme du vocabulaire - « naming the decision tells a
     * contributor exactly what their five minutes would unlock ».
     *
     * @return array<string, array{type: string, level: int, values?: list<string|int>}>
     */
    public static function fields(): array
    {
        return [
            // Niveau 2 : ce que l'appareil accepte.
            'pcm_max_hz' => ['type' => 'choice', 'level' => 2, 'values' => self::PCM_MAX_HZ],
            'dsd_max' => ['type' => 'choice', 'level' => 2, 'values' => self::DSD_MAX],
            'native_dsd' => ['type' => 'tristate', 'level' => 2],
            'dop' => ['type' => 'tristate', 'level' => 2],

            // Niveau 3 : ce qu'il fait a l'interieur.
            'technology' => ['type' => 'choice', 'level' => 3, 'values' => self::TECHNOLOGY],
            'chip' => ['type' => 'text', 'level' => 3],
            'bits' => ['type' => 'choice', 'level' => 3, 'values' => self::BITS],
            'analog_filter' => ['type' => 'choice', 'level' => 3, 'values' => self::ANALOG_FILTER],
            'dsd_direct' => ['type' => 'tristate', 'level' => 3],
            'dsd_reconverted_to_pcm' => ['type' => 'tristate', 'level' => 3],
            'pcm_dsd_level_offset_db' => ['type' => 'number', 'level' => 3],
            'modulator_order' => ['type' => 'integer', 'level' => 3],
        ];
    }

    /**
     * Les regles de validation des champs saisis, derivees de la table.
     * Tout est optionnel : une proposition qui ne porte qu'un seul fait est
     * exactement ce que CONTRIBUTING demande - « A contribution is one new
     * file » - et vaut mieux qu'un formulaire abandonne.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        $regles = [];
        foreach (self::fields() as $nom => $champ) {
            $cle = 'payload.'.$nom;
            $regles[$cle] = match ($champ['type']) {
                'choice' => ['nullable', Rule::in($champ['values'])],
                'tristate' => ['nullable', Rule::in(['yes', 'no', 'unknown'])],
                'integer' => ['nullable', 'integer', 'between:1,16'],
                'number' => ['nullable', 'numeric', 'between:-24,24'],
                default => ['nullable', 'string', 'max:300'],
            };
        }
        // Les plafonds par entree : une entree connue, une cadence connue.
        $regles['payload.inputs'] = ['nullable', 'array', 'max:8'];
        $regles['payload.inputs.*.pcm_max_hz'] = ['nullable', Rule::in(self::PCM_MAX_HZ)];
        $regles['payload.inputs.*.dsd_max'] = ['nullable', Rule::in(self::DSD_MAX)];

        return $regles;
    }

    /**
     * Nettoie la charge : on ne garde que ce qui a ete rempli, et `yes`/`no`
     * deviennent des booleens pour que la file de moderation lise des valeurs
     * et non des libelles de formulaire. `unknown` RESTE la chaine `unknown`,
     * parce que c'est une valeur du catalogue et pas une absence.
     *
     * @param  array<string, mixed>  $saisi
     * @return array<string, mixed>
     */
    public static function clean(array $saisi): array
    {
        $propre = [];
        foreach (self::fields() as $nom => $champ) {
            $v = $saisi[$nom] ?? null;
            if ($v === null || $v === '') {
                continue;
            }
            $propre[$nom] = match ($champ['type']) {
                'tristate' => $v === 'unknown' ? 'unknown' : $v === 'yes',
                'integer' => (int) $v,
                'number' => (float) $v,
                'choice' => is_numeric($v) ? (int) $v : (string) $v,
                default => trim((string) $v),
            };
        }
        foreach ((array) ($saisi['inputs'] ?? []) as $entree => $valeurs) {
            if (! in_array($entree, self::INPUTS, true) || ! is_array($valeurs)) {
                continue;
            }
            $bloc = [];
            foreach (['pcm_max_hz', 'dsd_max'] as $k) {
                if (($valeurs[$k] ?? '') !== '' && $valeurs[$k] !== null) {
                    $bloc[$k] = is_numeric($valeurs[$k]) ? (int) $valeurs[$k] : (string) $valeurs[$k];
                }
            }
            if ($bloc !== []) {
                $propre['inputs'][$entree] = $bloc;
            }
        }

        return $propre;
    }
}
