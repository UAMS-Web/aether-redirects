<?php

declare(strict_types=1);

use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use UAMSWeb\Aether\Redirects\ServiceProvider;
use UAMSWeb\Aether\Redirects\Support\TaggedUrlLookup;
use UAMSWeb\Aether\Redirects\Tests\Support\IsolatesStache;

/**
 * The `redirect_domains` and `redirect_hosts` collection blueprints are served from the add-on
 * (UAMS-Web/aether-redirects#170).
 *
 * Statamic finds a collection's blueprints only under the `collections.<handle>` namespace, and
 * reads an add-on's directory there only with the `statamic-blueprint-namespace-slash` patch from
 * `uams-web/patches-statamic-cms`; without it a collection lists none and fails with
 * `Undefined array key 0`. The handles, and each blueprint's field handles, are the ones the host
 * served before.
 *
 * @command  vendor/bin/pest tests/Integration/CollectionBlueprintsTest.php
 */
uses(IsolatesStache::class);

it("serves each collection blueprint under the collection's own namespace", function (string $collection, string $blueprint): void {
    // Make the collection, as the host's content does
    Collection::make($collection)->save();

    // List the blueprints the collection finds
    $listed = Collection::findByHandle($collection)?->entryBlueprints();
    if (! $listed instanceof Illuminate\Support\Collection) {
        throw new LogicException("The {$collection} collection listed no blueprints.");
    }

    expect($listed->map(fn (mixed $found): ?string => $found instanceof StatamicBlueprint ? $found->handle() : null)->all())->toBe([$blueprint])
        ->and(Blueprint::in("collections/{$collection}")->keys()->all())->toBe([$blueprint]);
})->with([
    'redirect domains' => ['redirect_domains', 'redirect_domain'],
    'redirect hosts' => ['redirect_hosts', 'redirect_host'],
    'lookup lists' => ['lookup_lists', 'lookup_list'],
    'lookup options' => ['lookup_options', 'lookup_option'],
]);

it('reads each collection blueprint from the add-on directory', function (string $collection): void {
    // Read the directory registered for the collection
    $registered = Blueprint::getAdditionalNamespaces()->get("collections.{$collection}");
    if (! is_string($registered)) {
        throw new LogicException("No directory is registered for the {$collection} collection.");
    }

    expect(realpath($registered))->toBe(realpath(__DIR__."/../../resources/collection-blueprints/{$collection}"))
        ->and(ServiceProvider::collectionBlueprintPath($collection))->toBe($registered);
})->with(ServiceProvider::COLLECTION_BLUEPRINT_DIRECTORIES);

it('keeps every field handle the host blueprints had', function (string $collection, string $blueprint, array $handles): void {
    // Make the collection, then read the blueprint it serves
    Collection::make($collection)->save();
    $served = Collection::findByHandle($collection)?->entryBlueprint($blueprint);
    if (! $served instanceof StatamicBlueprint) {
        throw new LogicException("The {$collection} collection served no {$blueprint} blueprint.");
    }

    // Read the handles from the blueprint's own contents: a field it imports from `aether-shared`'s
    // `uamsweb_common` fieldset is a reference here, so the resolved fields are not listed
    $found = [];
    $contents = $served->contents();
    array_walk_recursive($contents, function (mixed $value, int|string $key) use (&$found): void {
        if ($key === 'handle' && is_string($value)) {
            $found[] = $value;
        }
    });

    // Leave out the title and slug fields Statamic adds to every entry blueprint
    expect(array_values(array_diff($found, ['title', 'slug'])))->toBe($handles);
})->with([
    'redirect domains' => ['redirect_domains', 'redirect_domain', [
        'host', 'enabled', 'whole_domain', 'source', 'use_regex', 'target_type', 'target_entry',
        'target_query_string', 'target_url', 'response', 'order', 'notes', 'status', 'valid_from',
        'valid_until', 'requester', 'creative_services', 'job_number', 'submitted_by', 'reviewed_by',
        'rejection_reason', 'generated_back_half',
    ]],
    'redirect hosts' => ['redirect_hosts', 'redirect_host', ['host']],
    'lookup lists' => ['lookup_lists', 'lookup_list', ['members', 'excluded_values']],
    'lookup options' => ['lookup_options', 'lookup_option', ['value', 'list', ...TaggedUrlLookup::steps(), 'active', 'order']],
]);

// Scratch change for the changed-tests report.
