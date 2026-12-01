<?php

// SPDX-License-Identifier: Apache-2.0

use App\Support\Odac\Contribution;

it('adds the scheme a person did not type', function (mixed $typed, mixed $stored) {
    expect(Contribution::normaliseSourceUrl($typed))->toBe($stored);
})->with([
    // The shape that was being refused, and the reason this exists.
    'a bare host and path' => ['exemple.com/fiche', 'https://exemple.com/fiche'],
    'a bare host' => ['odac.tune.audio', 'https://odac.tune.audio'],
    'spaces around it' => ['  exemple.com/a?b=c  ', 'https://exemple.com/a?b=c'],
    // Already carrying a scheme: returned untouched, right or wrong.
    'https' => ['https://exemple.com/x', 'https://exemple.com/x'],
    'http' => ['http://exemple.com/x', 'http://exemple.com/x'],
    'a scheme we refuse anyway' => ['ftp://exemple.com', 'ftp://exemple.com'],
    // Not an address: left alone so validation says so, never guessed at.
    'a sentence' => ['le manuel page 12', 'le manuel page 12'],
    'one word' => ['manuel', 'manuel'],
    'protocol-relative' => ['//exemple.com', '//exemple.com'],
    'empty' => ['', ''],
]);

it('leaves a value that is not a string alone, so the rule refuses it', function () {
    // A query can arrive as an array. Returning it unchanged is what lets
    // `url:http,https` do its work instead of this helper crashing on it.
    expect(Contribution::normaliseSourceUrl(['x']))->toBe(['x'])
        ->and(Contribution::normaliseSourceUrl(null))->toBeNull();
});
