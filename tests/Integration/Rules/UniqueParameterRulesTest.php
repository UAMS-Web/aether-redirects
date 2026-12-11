<?php

declare(strict_types=1);

require_once __DIR__.'/../../Support/TaggedUrlSets.php';

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Validator;
use UAMSWeb\Aether\Redirects\Rules\UniqueParameterNames;
use UAMSWeb\Aether\Redirects\Rules\UniqueStandardParameters;

covers(UniqueStandardParameters::class, UniqueParameterNames::class);

/**
 * Tests for the two rules on the tagged URL parameter list (UAMS-Web/aether-redirects#242),
 * including values the Control Panel does not send.
 *
 * @command  vendor/bin/pest tests/Integration/Rules/UniqueParameterRulesTest.php
 */

/**
 * The messages a rule fails a value with.
 *
 * @return array<mixed>
 */
function uprFailures(ValidationRule $rule, mixed $value): array
{
    return Validator::make(['parameters' => $value], ['parameters' => [$rule]])->errors()->all();
}

it('passes a value that is not a list of sets', function (mixed $value): void {
    expect(uprFailures(new UniqueStandardParameters, $value))->toBe([])
        ->and(uprFailures(new UniqueParameterNames, $value))->toBe([]);
})->with([
    'null' => [null],
    'text' => ['utm_source'],
    'sets that are text' => [['utm_source', 'utm_source']],
    'types that are not text' => [[['type' => 5], ['type' => 5]]],
    'unknown types' => [[['type' => 'other'], ['type' => 'other']]],
    'a custom name that is also an unknown type' => [[['type' => 'other'], ['type' => 'custom', 'name' => 'other']]],
    'custom sets with no usable name' => [[['type' => 'custom'], ['type' => 'custom', 'name' => ''], ['type' => 'custom', 'name' => ''], ['type' => 'custom', 'name' => 5]]],
]);

it('fails once for each standard parameter with more than one set, switched off or not', function (): void {
    $sets = [
        ...taggedSets(['utm_source', 'utm_medium', 'utm_source', 'utm_source', 'utm_term']),
        ['type' => 'utm_medium', 'enabled' => false],
    ];

    expect(uprFailures(new UniqueStandardParameters, $sets))->toBe([
        'The utm_source parameter is in the list more than once.',
        'The utm_medium parameter is in the list more than once.',
    ])->and(uprFailures(new UniqueParameterNames, $sets))->toBe([]);
});

it('fails once for each custom name another set writes, and for no other name', function (): void {
    $sets = taggedSets(['utm_term'], [
        ['name' => 'job'],
        ['name' => 'utm_term'],
        ['name' => 'job'],
        ['name' => 'job'],
        ['name' => 'once'],
    ]);

    expect(uprFailures(new UniqueParameterNames, $sets))->toBe([
        'The parameter name job is used more than once.',
        'The parameter name utm_term is used more than once.',
    ])->and(uprFailures(new UniqueStandardParameters, $sets))->toBe([]);
});
