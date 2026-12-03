<?php

declare(strict_types=1);

use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Fieldset;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Fields\Field;
use UAMSWeb\Aether\Redirects\Tests\Support\IsolatesStache;

/**
 * The add-on's references to shared page-builder fields name the `aether-shared::` namespace
 * (UAMS-Web/aether-redirects#202).
 *
 * Statamic resolves a fieldset handle with no namespace only from the site's own
 * `resources/fieldsets`, so an unprefixed reference fails as a missing field once the site drops its
 * copy. An `aether-shared::` reference resolves only with `uams-web/aether-shared` installed.
 *
 * @command  vendor/bin/pest tests/Integration/SharedFieldReferencesTest.php
 */
uses(IsolatesStache::class);

/**
 * Every `field:` string reference found anywhere in a blueprint's contents.
 *
 * @param  array<mixed>  $contents  The blueprint's contents.
 * @return list<string> The referenced `<fieldset>.<handle>` strings, namespace included.
 */
function sharedFieldReferences(array $contents): array
{
    $found = [];
    array_walk_recursive($contents, function (mixed $value, int|string $key) use (&$found): void {
        if ($key === 'field' && is_string($value)) {
            $found[] = $value;
        }
    });

    return $found;
}

it('serves the shared url field from aether-shared', function (): void {
    // Read the field the references name
    $field = Fieldset::find('aether-shared::uamsweb_common')?->field('url');

    expect($field?->type())->toBe('url');
});

it('points each blueprint at the shared url field with its handle unchanged', function (string $location, string $collection): void {
    // Read the blueprint as the host serves it
    if ($collection !== '') {
        Collection::make($collection)->save();
        $blueprint = Collection::findByHandle($collection)?->entryBlueprint('redirect_domain');
    } else {
        $blueprint = Blueprint::find($location);
    }
    if (! $blueprint instanceof StatamicBlueprint) {
        throw new LogicException("The {$location} blueprint was not served.");
    }

    expect(sharedFieldReferences($blueprint->contents()))->toContain('aether-shared::uamsweb_common.url')
        ->and(sharedFieldReferences($blueprint->contents()))->not->toContain('uamsweb_common.url');
})->with([
    'redirects global set' => ['globals.redirects', ''],
    'redirect domains' => ['collections.redirect_domains.redirect_domain', 'redirect_domains'],
]);

it('resolves the redirect domain target URL to a url field', function (): void {
    // Make the collection, then read the resolved field
    Collection::make('redirect_domains')->save();
    $blueprint = Collection::findByHandle('redirect_domains')?->entryBlueprint('redirect_domain');
    if (! $blueprint instanceof StatamicBlueprint) {
        throw new LogicException('The redirect_domains collection served no redirect_domain blueprint.');
    }

    $field = $blueprint->field('target_url');
    if (! $field instanceof Field) {
        throw new LogicException('The redirect_domain blueprint has no target_url field.');
    }

    expect($field->type())->toBe('url');
});
