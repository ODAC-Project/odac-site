<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Support\Odac;

/**
 * Text written by a contributor, made inert before it reaches GitHub under the
 * robot's name: no @mention that notifies someone, no #123 that cross-links,
 * no link, no markup. GitHub renders titles and PR bodies; a contributor must
 * not be able to make the robot ping a person, point at a page or format a
 * notice that looks like ours.
 *
 * Two shapes:
 *  - inline(): one line, for titles and short values. Line breaks and control
 *    characters go; `@`, `#<digit>`, `://` and `www.` get a zero-width space;
 *  - block(): a fenced code block, wide enough that nothing in the text can
 *    close it. Inside one GitHub renders nothing: no mention, no link, no
 *    HTML. inline() runs on every line as well, so the text stays inert even
 *    if it is ever copied out of the block.
 */
final class GitHubText
{
    private const ZWSP = "\u{200B}";

    public static function inline(?string $text, int $max = 200): string
    {
        $text = (string) $text;
        // Control characters (newlines included) and bidi overrides.
        $text = preg_replace('/[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', $text) ?? '';
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        return self::defuse(mb_substr($text, 0, $max));
    }

    public static function block(?string $text): string
    {
        $lines = preg_split('/\R/u', (string) $text) ?: [];
        $lines = array_map(
            fn (string $line) => self::defuse(preg_replace('/[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $line) ?? ''),
            $lines,
        );
        $body = implode("\n", $lines);
        preg_match_all('/`+/', $body, $runs);
        $fence = str_repeat('`', max(3, ...array_map('strlen', $runs[0] ?: [''])) + 1);

        return $fence."text\n".$body."\n".$fence;
    }

    /** A short value shown as code: same fencing rule, on one line. */
    public static function code(?string $text, int $max = 200): string
    {
        $text = self::inline($text, $max);
        preg_match_all('/`+/', $text, $runs);
        $ticks = str_repeat('`', max(0, ...array_map('strlen', $runs[0] ?: [''])) + 1);

        return $ticks.' '.$text.' '.$ticks;
    }

    private static function defuse(string $text): string
    {
        return preg_replace(
            ['/@/u', '/#(?=\d)/u', '/:\/\//u', '/\bwww\./iu'],
            ['@'.self::ZWSP, '#'.self::ZWSP, ':'.self::ZWSP.'//', 'www'.self::ZWSP.'.'],
            $text,
        ) ?? '';
    }
}
