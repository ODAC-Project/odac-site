<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Models;

use App\Support\Odac\Contribution;
use Illuminate\Database\Eloquent\Model;

class OdacProposal extends Model
{
    public const KINDS = ['new_device', 'change', 'comment'];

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
}
