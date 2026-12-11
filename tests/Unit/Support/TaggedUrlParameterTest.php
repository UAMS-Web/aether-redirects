<?php

declare(strict_types=1);

require_once __DIR__.'/../../Support/TaggedUrlSets.php';

use UAMSWeb\Aether\Redirects\Support\TaggedUrlParameter;

covers(TaggedUrlParameter::class);

/**
 * Unit tests for {@see TaggedUrlParameter}: the parameters a tagged URL carries
 * and where each value comes from (UAMS-Web/aether-redirects#26, UAMS-Web/aether-redirects#242).
 *
 * @covers \UAMSWeb\Aether\Redirects\Support\TaggedUrlParameter
 *
 * @command  vendor/bin/pest tests/Unit/Support/TaggedUrlParameterTest.php
 */

/**
 * Each parameter as name, source type and source.
 *
 * @param  list<TaggedUrlParameter>  $parameters  The parameters.
 * @return list<array{0: string, 1: string, 2: string}>
 */
function taggedParameterRows(array $parameters): array
{
    return array_map(static fn (TaggedUrlParameter $p): array => [$p->name, $p->from, $p->source], $parameters);
}

it('maps every standard parameter to its cascade step or request field', function (): void {
    $all = TaggedUrlParameter::fromGlobal(taggedSets(array_keys(TaggedUrlParameter::standard())));

    expect(taggedParameterRows($all))->toBe([
        ['utm_id', 'request_field', 'utm_id'],
        ['utm_source', 'step', 'source'],
        ['utm_medium', 'step', 'medium'],
        ['utm_campaign', 'request_field', 'utm_campaign'],
        ['utm_source_platform', 'step', 'source_platform'],
        ['utm_term', 'step', 'term'],
        ['utm_content', 'step', 'content'],
        ['utm_creative_format', 'step', 'creative_format'],
        ['utm_marketing_tactic', 'request_field', 'utm_marketing_tactic'],
    ]);
});

it('carries the parameters in the order of their sets, standard and custom alike', function (): void {
    $sets = [
        ...taggedSets(['utm_campaign'], [['name' => 'org_unit', 'source_type' => 'list', 'list' => ['list-org']]]),
        ...taggedSets(['utm_source']),
    ];

    expect(array_column(taggedParameterRows(TaggedUrlParameter::fromGlobal($sets)), 0))->toBe(['utm_campaign', 'org_unit', 'utm_source'])
        ->and(array_column(taggedParameterRows(TaggedUrlParameter::fromGlobal(array_reverse($sets))), 0))->toBe(['utm_source', 'org_unit', 'utm_campaign']);
});

it('carries no parameter when the value is not a list of sets', function (mixed $sets): void {
    expect(TaggedUrlParameter::fromGlobal($sets))->toBe([]);
})->with(['null' => [null], 'empty' => [[]], 'a string' => ['utm_source'], 'not a set' => [['utm_source']]]);

it('reads each source a custom set can name', function (array $fields, string $from, string $source): void {
    /** @var array<string, mixed> $fields */
    expect(taggedParameterRows(TaggedUrlParameter::fromGlobal(taggedSets([], [['name' => 'job', ...$fields]]))))
        ->toBe([['job', $from, $source]]);
})->with([
    'a request field' => [['source_type' => 'request_field', 'request_field' => 'vanity_path'], 'request_field', 'vanity_path'],
    'a list' => [['source_type' => 'list', 'list' => ['list-job']], 'list', 'list-job'],
    'a list stored as an id' => [['source_type' => 'list', 'list' => 'list-job'], 'list', 'list-job'],
    'no source choice, as the blueprint defaults it' => [['list' => ['list-job']], 'list', 'list-job'],
    'a fixed value' => [['source_type' => 'fixed_value', 'fixed_value' => '1'], 'fixed_value', '1'],
    'a cascade step' => [['source_type' => 'cascade_step', 'cascade_step' => 'placement'], 'step', 'placement'],
]);

it('lets the campaign be chosen from a list, and keeps the typed field otherwise', function (array $fields, array $expected): void {
    $parameters = TaggedUrlParameter::fromGlobal([['type' => 'utm_campaign', ...$fields]]);

    expect(taggedParameterRows($parameters))->toBe($expected);
})->with([
    'a list' => [['source_type' => 'list', 'list' => ['list-campaigns']], [['utm_campaign', 'list', 'list-campaigns']]],
    'a typed field' => [['source_type' => 'request_field', 'list' => ['list-campaigns']], [['utm_campaign', 'request_field', 'utm_campaign']]],
    'no source choice' => [[], [['utm_campaign', 'request_field', 'utm_campaign']]],
    'a list source with no list' => [['source_type' => 'list', 'list' => []], []],
]);

it('gives no other standard parameter a source choice', function (): void {
    $parameters = TaggedUrlParameter::fromGlobal([['type' => 'utm_id', 'source_type' => 'list', 'list' => ['list-ids']]]);

    expect(taggedParameterRows($parameters))->toBe([['utm_id', 'request_field', 'utm_id']]);
});

it('leaves out a set that is off or unusable', function (mixed $set): void {
    expect(TaggedUrlParameter::fromGlobal([$set]))->toBe([]);
})->with([
    'a standard set switched off' => [['type' => 'utm_source', 'enabled' => false]],
    'a custom set switched off' => [['type' => 'custom', 'enabled' => false, 'name' => 'job', 'source_type' => 'fixed_value', 'fixed_value' => 'x']],
    'no type' => [['name' => 'job', 'source_type' => 'fixed_value', 'fixed_value' => 'x']],
    'an unknown type' => [['type' => 'utm_other']],
    'a type that is not text' => [['type' => 5]],
    'no name' => [['type' => 'custom', 'source_type' => 'fixed_value', 'fixed_value' => 'x']],
    'a name with a space' => [['type' => 'custom', 'name' => 'org unit', 'source_type' => 'fixed_value', 'fixed_value' => 'x']],
    'a name with a trailing newline' => [['type' => 'custom', 'name' => "job\n", 'source_type' => 'fixed_value', 'fixed_value' => 'x']],
    'an unknown source choice' => [['type' => 'custom', 'name' => 'job', 'source_type' => 'other', 'fixed_value' => 'x']],
    'the composer source type for a step' => [['type' => 'custom', 'name' => 'job', 'source_type' => 'step', 'cascade_step' => 'placement']],
    'a list choice with no list' => [['type' => 'custom', 'name' => 'job', 'source_type' => 'list', 'list' => []]],
    'a request field choice with an empty handle' => [['type' => 'custom', 'name' => 'job', 'source_type' => 'request_field', 'request_field' => '']],
    'a fixed choice with no value' => [['type' => 'custom', 'name' => 'job', 'source_type' => 'fixed_value']],
    'a cascade choice with no step' => [['type' => 'custom', 'name' => 'job', 'source_type' => 'cascade_step']],
    'a cascade choice of an unknown step' => [['type' => 'custom', 'name' => 'job', 'source_type' => 'cascade_step', 'cascade_step' => 'channel']],
    'not a set' => ['job'],
]);

it('keeps a set whose enabled switch is on or unset', function (array $set): void {
    expect(TaggedUrlParameter::fromGlobal([$set]))->toHaveCount(1);
})->with(['on' => [['type' => 'utm_source', 'enabled' => true]], 'unset' => [['type' => 'utm_source']]]);

it('reads the first id of an entries field value', function (mixed $value, ?string $expected): void {
    expect(TaggedUrlParameter::firstId($value))->toBe($expected);
})->with([
    'an id' => ['abc', 'abc'],
    'a list of ids' => [['abc', 'def'], 'abc'],
    'an empty list' => [[], null],
    'an empty string' => ['', null],
    'null' => [null, null],
    'a number' => [5, null],
]);

it('asks for a date only of a request field set to the date input', function (array $fields, bool $date): void {
    /** @var array<string, mixed> $fields */
    $parameters = TaggedUrlParameter::fromGlobal(taggedSets([], [['name' => 'utm_date', ...$fields]]));

    expect($parameters)->toHaveCount(1)
        ->and($parameters[0]->input)->toBe($date ? TaggedUrlParameter::DATE_INPUT : null);
})->with([
    'the date input' => [['source_type' => 'request_field', 'request_field' => 'launch', 'input_type' => 'date'], true],
    'the text input' => [['source_type' => 'request_field', 'request_field' => 'launch', 'input_type' => 'text'], false],
    'no input choice' => [['source_type' => 'request_field', 'request_field' => 'launch'], false],
    'a fixed value with a stored date input' => [['source_type' => 'fixed_value', 'fixed_value' => 'x', 'input_type' => 'date'], false],
]);

it('gives no standard parameter a date input', function (): void {
    $parameters = TaggedUrlParameter::fromGlobal([['type' => 'utm_id', 'input_type' => 'date']]);

    expect($parameters[0]->input)->toBeNull();
});
