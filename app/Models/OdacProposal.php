<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Models;

use App\Support\Odac\Contribution;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class OdacProposal extends Model
{
    use MassPrunable;

    public const KINDS = ['new_device', 'change', 'comment'];

    /**
     * Where a proposal stands. These three strings were only ever literals
     * scattered across a job and a command, and the gap showed: the queue
     * listing filtered on `github_pr_url` instead, so a proposal a curator had
     * dealt with BY HAND never left the list - `github_pr_url` is written by
     * the robot and by nothing else, and the robot does not exist yet.
     *
     *  new       : arrived, nobody has touched it.
     *  forwarded : the robot opened a pull request; `github_pr_url` has it.
     *  curated   : a person dealt with it without the robot - wrote the claim
     *              themselves, or decided it leads nowhere. The only way out
     *              of the queue while there is no robot.
     */
    public const STATUS_NEW = 'new';

    public const STATUS_FORWARDED = 'forwarded';

    public const STATUS_CURATED = 'curated';

    /**
     * The pseudonym is OPTIONAL: left empty, the contribution is published as
     * `anonymous` (decision of 2026-11-25). When given it is published, so it
     * can be neither an address nor a link, nor a name that speaks for the
     * project (a contributor signing "ODAC" or "Tune Audio" would be read as
     * the curators).
     */
    public const PSEUDONYM_RULES = [
        'nullable', 'string', 'max:40',
        'not_regex:/[@\/\\\\<>\[\]()`]|:\/\/|www\./iu',
        'not_regex:/odac|tune[\s._-]*audio|mozaik|curat|admin|mod[eé]rat|robot|anonym/iu',
    ];

    protected $guarded = ['id'];

    /**
     * The same default as the column, so the model and the table agree.
     *
     * The column carried `default('new')` and the model carried nothing, so a
     * proposal just created read `status === null` IN MEMORY while the row
     * held 'new'. Nothing broke on it yet - the two jobs take an id and read
     * the row back - but it is the kind of difference that is only ever found
     * by the code that trips over it.
     */
    protected $attributes = ['status' => self::STATUS_NEW];

    /**
     * Deleted from this site `odac.proposals.retention_months` after they were
     * sent, whatever their status: by then a proposal has become a public pull
     * request or has been dropped. /confidentialite says so.
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subMonths((int) config('odac.proposals.retention_months', 12)));
    }

    protected function casts(): array
    {
        return ['licence_agreed_at' => 'datetime', 'payload' => 'array'];
    }

    /** The name the contribution is published under: the pseudonym, or `anonymous`. */
    public function publicAuthor(): string
    {
        $pseudonym = trim((string) $this->author_pseudonym);

        return $pseudonym === '' ? Contribution::ANONYMOUS : $pseudonym;
    }

    /** Null when nothing was typed: an empty pseudonym means anonymous, not "". */
    public static function cleanPseudonym(mixed $value): ?string
    {
        $value = is_string($value) ? trim(preg_replace('/\s+/u', ' ', $value) ?? '') : '';

        return $value === '' ? null : mb_substr($value, 0, 40);
    }

    /**
     * Le pseudonyme sous lequel cette personne a publie la derniere fois.
     *
     * IL EST DEJA LA, ET C'EST TOUT L'INTERET. Chaque proposition porte
     * `author_pseudonym` a cote de `author_id` : retrouver le choix ne demande
     * donc aucune donnee nouvelle, aucune colonne et rien de plus chez le
     * fournisseur d'identite. Le consentement du 01/12 prevoit ce pseudonyme
     * en toutes lettres - « signes du pseudonyme que je choisis » - alors que
     * le nom du compte et l'adresse, eux, en sont exclus.
     *
     * `null` quand la personne n'en a jamais choisi : la contribution part
     * alors en « anonymous », et c'est aussi ce que la pastille affiche.
     */
    public static function lastPseudonymFor(string $authorId): ?string
    {
        return static::query()
            ->where('author_id', $authorId)
            ->whereNotNull('author_pseudonym')
            ->orderByDesc('id')
            ->value('author_pseudonym');
    }
}
