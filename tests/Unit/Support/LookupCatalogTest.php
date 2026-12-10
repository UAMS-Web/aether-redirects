<?php

declare(strict_types=1);

use UAMSWeb\Aether\Redirects\Support\LookupCatalog;
use UAMSWeb\Aether\Redirects\Support\LookupOption;

covers(LookupCatalog::class, LookupOption::class);

/**
 * Unit tests for {@see LookupCatalog}: composed lists and the cascade between
 * lookup lists (UAMS-Web/aether-redirects#26, rules from UAMS-Web/aether-redirects#45).
 *
 * @covers \UAMSWeb\Aether\Redirects\Support\LookupCatalog
 * @covers \UAMSWeb\Aether\Redirects\Support\LookupOption
 *
 * @command  vendor/bin/pest tests/Unit/Support/LookupCatalogTest.php
 */

/**
 * The values of a list of options, in order.
 *
 * @param  list<LookupOption>  $options  The options.
 * @return list<string>
 */
function lookupValues(array $options): array
{
    return array_map(static fn (LookupOption $option): string => $option->value, $options);
}

it("offers a list's active options in order, keeping stored order on ties", function (): void {
    $catalog = new LookupCatalog([], [
        new LookupOption('o1', 'social', 'Instagram', 'instagram', order: 2),
        new LookupOption('o2', 'social', 'Facebook', 'facebook', order: 1),
        new LookupOption('o3', 'social', 'Retired', 'myspace', active: false, order: 0),
        new LookupOption('o4', 'social', 'LinkedIn', 'linkedin', order: 2),
        new LookupOption('o5', 'print', 'Poster', 'poster'),
    ]);

    expect(lookupValues($catalog->options('social')))->toBe(['facebook', 'instagram', 'linkedin'])
        ->and(lookupValues($catalog->options('print')))->toBe(['poster']);
});

it('offers nothing for an unknown list, and ignores an option that belongs to no list', function (): void {
    $catalog = new LookupCatalog([], [new LookupOption('o1', null, 'Loose', 'loose')]);

    expect($catalog->options('missing'))->toBe([])
        ->and($catalog->option('o1'))->toBeNull();
});

it('shows a composed list as its own options then its members in member order, without repeats', function (): void {
    $catalog = new LookupCatalog(
        ['all' => ['digital', 'print']],
        [
            new LookupOption('a1', 'all', 'Other', 'other'),
            new LookupOption('d1', 'digital', 'Email', 'email'),
            new LookupOption('d2', 'digital', 'Web', 'web', order: 1),
            new LookupOption('p1', 'print', 'Web flyer', 'web'),
            new LookupOption('p2', 'print', 'Poster', 'poster', order: 1),
            new LookupOption('p3', 'print', 'Other print', 'other', order: 2),
        ],
    );

    $options = $catalog->options('all');

    expect(lookupValues($options))->toBe(['other', 'email', 'web', 'poster'])
        ->and($options[2]->id)->toBe('d2')
        ->and($options[0]->id)->toBe('a1');
});

it('reads nested members and stops at a member that leads back to a list being read', function (): void {
    $catalog = new LookupCatalog(
        ['a' => ['b'], 'b' => ['c', 'a'], 'c' => ['a']],
        [
            new LookupOption('a1', 'a', 'A', 'a'),
            new LookupOption('b1', 'b', 'B', 'b'),
            new LookupOption('c1', 'c', 'C', 'c'),
        ],
    );

    expect(lookupValues($catalog->options('a')))->toBe(['a', 'b', 'c'])
        ->and(lookupValues($catalog->options('c')))->toBe(['c', 'a', 'b']);
});

it('reads a member list twice when two branches include it, still without repeats', function (): void {
    $catalog = new LookupCatalog(
        ['top' => ['left', 'right'], 'left' => ['shared'], 'right' => ['shared']],
        [
            new LookupOption('s1', 'shared', 'Shared', 'shared'),
            new LookupOption('r1', 'right', 'Right', 'right'),
        ],
    );

    expect(lookupValues($catalog->options('top')))->toBe(['shared', 'right']);
});

it('skips a retired option in a member list', function (): void {
    $catalog = new LookupCatalog(
        ['all' => ['print']],
        [new LookupOption('p1', 'print', 'Old', 'old', active: false), new LookupOption('p2', 'print', 'New', 'new')],
    );

    expect(lookupValues($catalog->options('all')))->toBe(['new']);
});

it('finds an option by id in any list, retired ones included', function (): void {
    $retired = new LookupOption('p1', 'print', 'Old', 'old', active: false);
    $catalog = new LookupCatalog([], [new LookupOption('d1', 'digital', 'Web', 'web'), $retired]);

    expect($catalog->option('p1'))->toBe($retired)
        ->and($catalog->option('d1')?->value)->toBe('web')
        ->and($catalog->option('nope'))->toBeNull();
});

it('uses the deepest choice that names a list for a step', function (): void {
    $channel = new LookupOption('c', 'channels', 'Social', 'social', pointers: ['medium' => 'social-media', 'placement' => 'social-placements']);
    $source = new LookupOption('s', 'social-sources', 'Facebook', 'facebook', pointers: ['medium' => 'facebook-media']);
    $platform = new LookupOption('p', 'facebook-platforms', 'Ads', 'ads');

    $choices = [$channel, $source, $platform];

    expect(LookupCatalog::listForStep('medium', $choices, 'generic-media'))->toBe('facebook-media')
        ->and(LookupCatalog::listForStep('placement', $choices, 'generic-placements'))->toBe('social-placements');
});

it("falls back to the step's generic list when no choice names one", function (): void {
    $choices = [new LookupOption('c', 'channels', 'Print', 'print', pointers: ['medium' => 'print-media'])];

    expect(LookupCatalog::listForStep('creative_format', $choices, 'generic-formats'))->toBe('generic-formats')
        ->and(LookupCatalog::listForStep('creative_format', [], 'generic-formats'))->toBe('generic-formats')
        ->and(LookupCatalog::listForStep('creative_format', $choices, null))->toBeNull();
});

it('reads a pointer by step and reports none for a step it does not name', function (): void {
    $option = new LookupOption('o', 'l', 'L', 'v', pointers: ['medium' => 'm']);

    expect($option->pointerFor('medium'))->toBe('m')
        ->and($option->pointerFor('placement'))->toBeNull()
        ->and($option->active)->toBeTrue()
        ->and($option->order)->toBe(0)
        ->and($option->label)->toBe('L');
});

it('ranks list parameter choices below every step choice and above the generic list, the earlier parameter first', function (): void {
    $step = new LookupOption('s1', 'sources', 'Source', 's', pointers: ['term' => 'step-terms']);
    $campaign = new LookupOption('c1', 'campaigns', 'Campaign', 'c', pointers: ['term' => 'campaign-terms']);
    $unit = new LookupOption('u1', 'units', 'Unit', 'u', pointers: ['term' => 'unit-terms', 'content' => 'unit-content']);

    expect(LookupCatalog::listForStep('term', [$step], 'generic', [$campaign, $unit]))->toBe('step-terms')
        ->and(LookupCatalog::listForStep('term', [], 'generic', [$campaign, $unit]))->toBe('campaign-terms')
        ->and(LookupCatalog::listForStep('content', [], 'generic', [$campaign, $unit]))->toBe('unit-content')
        ->and(LookupCatalog::listForStep('placement', [], 'generic', [$campaign, $unit]))->toBe('generic')
        ->and(LookupCatalog::listForStep('term', [], 'generic'))->toBe('generic');
});

it('leaves an excluded value out of one composed list while its own list and another composed list still offer it', function (): void {
    $catalog = new LookupCatalog(
        ['display' => ['third-party', 'video'], 'general' => ['third-party', 'video']],
        [
            new LookupOption('t1', 'third-party', 'Meta', 'meta'),
            new LookupOption('v1', 'video', 'Hulu', 'hulu'),
            new LookupOption('v2', 'video', 'Vimeo', 'vimeo', order: 1),
        ],
        ['display' => ['hulu', 'vimeo']],
    );

    expect(lookupValues($catalog->options('display')))->toBe(['meta'])
        ->and(lookupValues($catalog->options('general')))->toBe(['meta', 'hulu', 'vimeo'])
        ->and(lookupValues($catalog->options('video')))->toBe(['hulu', 'vimeo']);
});

it("applies a list's exclusions to its own options and to its nested members, not to the lists above it", function (): void {
    $catalog = new LookupCatalog(
        ['top' => ['mid'], 'mid' => ['leaf']],
        [
            new LookupOption('m1', 'mid', 'Mid', 'mid'),
            new LookupOption('l1', 'leaf', 'Leaf', 'leaf'),
            new LookupOption('t1', 'top', 'Top', 'top'),
        ],
        ['mid' => ['leaf', 'mid']],
    );

    expect(lookupValues($catalog->options('mid')))->toBe([])
        ->and(lookupValues($catalog->options('top')))->toBe(['top', 'mid', 'leaf']);
});

it('offers the same options as before for a list with no exclusions', function (): void {
    $catalog = new LookupCatalog(
        ['all' => ['print']],
        [new LookupOption('a1', 'all', 'All', 'all'), new LookupOption('p1', 'print', 'Poster', 'poster')],
        ['other' => ['poster']],
    );

    expect(lookupValues($catalog->options('all')))->toBe(['all', 'poster']);
});

it('matches an excluded value exactly, not as a number', function (): void {
    $catalog = new LookupCatalog(
        ['all' => ['units']],
        [new LookupOption('u1', 'units', 'One', '1'), new LookupOption('u2', 'units', 'Ten', '10'), new LookupOption('u3', 'units', 'Zero one', '01')],
        ['all' => ['01', '1e1']],
    );

    expect(lookupValues($catalog->options('all')))->toBe(['1', '10']);
});
