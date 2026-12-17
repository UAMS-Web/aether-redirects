<?php

declare(strict_types=1);

require_once __DIR__.'/../../Support/TaggedUrlSets.php';

use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Assert;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Facades\Blink;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fields\Validator as FieldsValidator;
use Statamic\Globals\GlobalSet as StatamicGlobalSet;
use Statamic\Globals\Variables;
use UAMSWeb\Aether\Redirects\Support\TaggedUrlLookup;
use UAMSWeb\Aether\Redirects\Support\TaggedUrlParameter;
use UAMSWeb\Aether\Redirects\Tests\Support\IsolatesStache;

// Stache-isolated: each test points the blueprint directory at its own and saves collections.
uses(IsolatesStache::class);

/**
 * The blueprints of the tagged URL builder's lookup data (UAMS-Web/aether-redirects#51).
 * This package serves the `tagged_url_parameters` global set's, and the lists and options
 * collections' entry blueprints (UAMS-Web/aether-redirects#234), the way it serves the
 * redirect collections' (#170). The host defines the collections and the global set; each
 * test makes the ones it reads.
 *
 * @command  vendor/bin/pest tests/Integration/Redirects/LookupBlueprintsTest.php
 */

/**
 * A lookup collection's entry blueprint, as the collection serves it from this package.
 *
 * @param  string  $handle  The collection's handle.
 * @param  string  $blueprint  The entry blueprint's handle.
 */
function lookupEntryBlueprint(string $handle, string $blueprint): StatamicBlueprint
{
    $collection = Collection::make($handle);
    Assert::assertInstanceOf(StatamicCollection::class, $collection);
    $collection->save();

    $served = $collection->entryBlueprint($blueprint);
    Assert::assertInstanceOf(StatamicBlueprint::class, $served);

    return $served;
}

/**
 * The lists collection's entry blueprint.
 */
function lookupListBlueprint(): StatamicBlueprint
{
    return lookupEntryBlueprint(TaggedUrlLookup::LISTS_COLLECTION, 'lookup_list');
}

/**
 * The options collection's entry blueprint.
 */
function lookupOptionBlueprint(): StatamicBlueprint
{
    return lookupEntryBlueprint(TaggedUrlLookup::OPTIONS_COLLECTION, 'lookup_option');
}

/**
 * The `tagged_url_parameters` global set's blueprint, as its variables resolve it.
 */
function lookupParametersBlueprint(): StatamicBlueprint
{
    $global = GlobalSet::make(TaggedUrlLookup::PARAMETERS_GLOBAL);
    Assert::assertInstanceOf(StatamicGlobalSet::class, $global);
    $global->title('Tagged URL parameters');
    $global->save();

    $variables = $global->makeLocalization('default');
    Assert::assertInstanceOf(Variables::class, $variables);

    $blueprint = $variables->blueprint();
    Assert::assertInstanceOf(StatamicBlueprint::class, $blueprint);

    return $blueprint;
}

/**
 * A field of a blueprint.
 *
 * @param  StatamicBlueprint  $blueprint  The blueprint.
 * @param  string  $handle  The field's handle.
 */
function lookupField(StatamicBlueprint $blueprint, string $handle): Field
{
    $field = $blueprint->field($handle);
    Assert::assertInstanceOf(Field::class, $field);

    return $field;
}

/**
 * The handles of a blueprint's fields, in order.
 *
 * @param  StatamicBlueprint  $blueprint  The blueprint.
 * @return list<string> The handles.
 */
function lookupFieldHandles(StatamicBlueprint $blueprint): array
{
    return array_values(array_map(strval(...), $blueprint->fields()->all()->keys()->all()));
}

/**
 * The parameter list's sets, by handle, each with its fields' configs by handle.
 *
 * @return array<string, array<string, array<string, mixed>>> The sets.
 */
function lookupParameterSets(): array
{
    $groups = lookupField(lookupParametersBlueprint(), 'parameters')->get('sets');
    Assert::assertIsArray($groups);
    Assert::assertIsArray($groups['parameters']);
    $sets = $groups['parameters']['sets'];
    Assert::assertIsArray($sets);

    $found = [];

    foreach ($sets as $handle => $set) {
        Assert::assertIsArray($set);
        Assert::assertIsArray($set['fields']);

        /** @var array<string, array<string, mixed>> $fields */
        $fields = array_column($set['fields'], 'field', 'handle');
        $found[(string) $handle] = $fields;
    }

    return $found;
}

/**
 * Validate a `parameters` value against the served blueprint, as saving the global does.
 *
 * @param  list<array<string, mixed>>  $sets  The sets.
 * @return array<mixed> The error messages, by field.
 */
function lookupParameterErrors(array $sets): array
{
    $fields = lookupParametersBlueprint()->fields()->addValues(['parameters' => $sets]);
    Assert::assertInstanceOf(Fields::class, $fields);

    $validator = $fields->validator();
    Assert::assertInstanceOf(FieldsValidator::class, $validator);

    try {
        $validator->validate();
    } catch (ValidationException $validationException) {
        return $validationException->errors();
    }

    return [];
}

it("gives the lists collection's entry blueprint a title and member lists", function (): void {
    $blueprint = lookupListBlueprint();

    expect(lookupFieldHandles($blueprint))->toBe(['title', 'members', 'excluded_values', 'slug'])
        ->and(lookupField($blueprint, 'title')->get('required'))->toBeTrue();
});

it('lets a composed list name the option values it leaves out', function (): void {
    $excluded = lookupField(lookupListBlueprint(), 'excluded_values');

    expect($excluded->type())->toBe('taggable')
        ->and($excluded->isRequired())->toBeFalse();
});

it('lets a composed list name its member lists, in order, from the lists collection only', function (): void {
    $members = lookupField(lookupListBlueprint(), 'members');

    expect($members->type())->toBe('entries')
        ->and($members->get('collections'))->toBe([TaggedUrlLookup::LISTS_COLLECTION])
        ->and($members->get('max_items'))->toBeNull();
});

it("gives the options collection's entry blueprint its label, value, list, pointers, flag and order", function (): void {
    $blueprint = lookupOptionBlueprint();

    expect(lookupFieldHandles($blueprint))->toBe(['title', 'value', 'list', ...TaggedUrlLookup::steps(), 'active', 'order', 'slug'])
        ->and(lookupField($blueprint, 'title')->display())->toBe('Label')
        ->and(lookupField($blueprint, 'value')->get('required'))->toBeTrue()
        ->and(lookupField($blueprint, 'active')->defaultValue())->toBeTrue()
        ->and(lookupField($blueprint, 'order')->type())->toBe('integer');
});

it('makes an option belong to exactly one list', function (): void {
    $list = lookupField(lookupOptionBlueprint(), 'list');

    expect($list->type())->toBe('entries')
        ->and($list->get('collections'))->toBe([TaggedUrlLookup::LISTS_COLLECTION])
        ->and($list->get('max_items'))->toBe(1)
        ->and($list->get('required'))->toBeTrue();
});

it('gives an option one optional downstream list pointer for each cascade step', function (string $step): void {
    $pointer = lookupField(lookupOptionBlueprint(), $step);

    expect($pointer->type())->toBe('entries')
        ->and($pointer->get('collections'))->toBe([TaggedUrlLookup::LISTS_COLLECTION])
        ->and($pointer->get('max_items'))->toBe(1)
        ->and($pointer->isRequired())->toBeFalse();
})->with(TaggedUrlLookup::steps());

it("serves the parameters global set's blueprint from this package", function (): void {
    $blueprint = lookupParametersBlueprint();

    expect($blueprint->hasField('parameters'))->toBeTrue()
        ->and($blueprint->hasField('standard_parameters'))->toBeFalse()
        ->and($blueprint->hasField('custom_parameters'))->toBeFalse();
});

it('offers one list of sets: each standard parameter and the custom one', function (): void {
    expect(lookupField(lookupParametersBlueprint(), 'parameters')->type())->toBe('replicator')
        ->and(array_keys(lookupParameterSets()))->toBe([...array_keys(TaggedUrlParameter::standard()), 'custom']);
});

it('gives no standard set a field of its own except the campaign', function (): void {
    $sets = lookupParameterSets();

    expect(array_keys(array_filter($sets)))->toBe(['utm_campaign', 'custom'])
        ->and(array_keys($sets['utm_campaign']))->toBe(['source_type', 'list'])
        ->and($sets['utm_campaign']['source_type']['default'])->toBe('request_field')
        ->and($sets['utm_campaign']['source_type']['options'])->toBe(['request_field' => 'A typed request field', 'list' => 'A lookup list'])
        ->and($sets['utm_campaign']['list']['if'])->toBe(['source_type' => 'equals list']);
});

it('offers a custom set its name and each source, showing only the matching value field', function (): void {
    $fields = lookupParameterSets()['custom'];
    $sources = $fields['source_type']['options'];
    $steps = $fields['cascade_step']['options'];
    Assert::assertIsArray($sources);
    Assert::assertIsArray($steps);

    expect(array_keys($fields))->toBe(['name', 'source_type', 'request_field', 'input_type', 'list', 'fixed_value', 'cascade_step'])
        ->and(array_keys($sources))->toBe(['request_field', 'list', 'fixed_value', 'cascade_step'])
        ->and($fields['name']['validate'])->toContain('required')
        ->and($fields['list']['collections'])->toBe([TaggedUrlLookup::LISTS_COLLECTION])
        ->and(array_keys($steps))->toBe(TaggedUrlLookup::steps());

    foreach (['request_field', 'list', 'fixed_value', 'cascade_step'] as $source) {
        expect($fields[$source]['if'])->toBe(['source_type' => 'equals '.$source]);
    }
});

// A collapsed row's header lists the fields whose `replicator_preview` is on, so the name alone
// identifies the row (UAMS-Web/aether-redirects#292)
it('previews only the name in a collapsed custom set', function (): void {
    $previews = array_map(
        fn (array $field): mixed => $field['replicator_preview'] ?? null,
        lookupParameterSets()['custom'],
    );

    expect($previews)->toBe([
        'name' => true,
        'source_type' => false,
        'request_field' => false,
        'input_type' => false,
        'list' => false,
        'fixed_value' => false,
        'cascade_step' => false,
    ]);
});

it("leaves the campaign set's previews at Statamic's default", function (): void {
    foreach (lookupParameterSets()['utm_campaign'] as $field) {
        expect($field)->not->toHaveKey('replicator_preview');
    }
});

it('accepts a list of distinct parameters', function (): void {
    expect(lookupParameterErrors(taggedSets(['utm_source', 'utm_medium'], [
        ['name' => 'org_unit', 'source_type' => 'fixed_value', 'fixed_value' => 'x'],
        ['name' => 'utm_campaign', 'source_type' => 'fixed_value', 'fixed_value' => 'x'],
    ])))->toBe([]);
});

it('refuses a second set of one standard parameter, naming it', function (): void {
    expect(lookupParameterErrors(taggedSets(['utm_source', 'utm_medium', 'utm_source'])))
        ->toBe(['parameters' => ['The utm_source parameter is in the list more than once.']]);
});

it('refuses a custom name another set already writes', function (array $sets, string $name): void {
    /** @var list<array<string, mixed>> $sets */
    expect(lookupParameterErrors($sets))
        ->toBe(['parameters' => ["The parameter name {$name} is used more than once."]]);
})->with([
    'a standard name' => [taggedSets(['utm_campaign'], [['name' => 'utm_campaign', 'source_type' => 'fixed_value', 'fixed_value' => 'x']]), 'utm_campaign'],
    'another custom name' => [taggedSets([], [['name' => 'job', 'source_type' => 'fixed_value', 'fixed_value' => 'x'], ['name' => 'job', 'source_type' => 'fixed_value', 'fixed_value' => 'y']]), 'job'],
]);

it('requires the list or the step a source choice needs', function (array $set, string $field): void {
    /** @var array<string, mixed> $set */
    expect(array_keys(lookupParameterErrors([$set])))->toBe(['parameters.0.'.$field]);
})->with([
    'a campaign list' => [['type' => 'utm_campaign', 'enabled' => true, 'source_type' => 'list'], 'list'],
    'a cascade step' => [['type' => 'custom', 'enabled' => true, 'name' => 'job', 'source_type' => 'cascade_step'], 'cascade_step'],
]);

it('lets the generic fallback list of each cascade step be chosen', function (string $step): void {
    $fallback = lookupField(lookupParametersBlueprint(), 'fallback_'.$step);

    expect($fallback->type())->toBe('entries')
        ->and($fallback->get('collections'))->toBe([TaggedUrlLookup::LISTS_COLLECTION])
        ->and($fallback->get('max_items'))->toBe(1);
})->with(TaggedUrlLookup::steps());

it('lets the channel list, the first choice of the cascade, be chosen', function (): void {
    $channel = lookupField(lookupParametersBlueprint(), TaggedUrlLookup::CHANNEL_LIST_FIELD);

    expect($channel->type())->toBe('entries')
        ->and($channel->get('collections'))->toBe([TaggedUrlLookup::LISTS_COLLECTION])
        ->and($channel->get('max_items'))->toBe(1)
        ->and(TaggedUrlLookup::steps()[0])->toBe('source');
});

it('offers a fallback field for exactly the steps an option can point at', function (): void {
    $fallbacks = collect(lookupFieldHandles(lookupParametersBlueprint()))
        ->filter(fn (string $handle): bool => str_starts_with($handle, 'fallback_'))
        ->map(fn (string $handle): string => substr($handle, strlen('fallback_')))
        ->values()
        ->all();

    expect($fallbacks)->toBe(TaggedUrlLookup::steps());
});

it('defines no collection, global set or entry of its own', function (): void {
    expect(Collection::findByHandle(TaggedUrlLookup::LISTS_COLLECTION))->toBeNull()
        ->and(Collection::findByHandle(TaggedUrlLookup::OPTIONS_COLLECTION))->toBeNull()
        ->and(GlobalSet::findByHandle(TaggedUrlLookup::PARAMETERS_GLOBAL))->toBeNull()
        ->and(Entry::all()->count())->toBe(0);
});

it("uses the host's own parameters blueprint when it has one", function (): void {
    File::ensureDirectoryExists(Blueprint::directory().'/globals');
    File::put(Blueprint::directory().'/globals/'.TaggedUrlLookup::PARAMETERS_GLOBAL.'.yaml', "fields:\n  -\n    handle: host_field\n    field:\n      type: text\n");
    Blink::flush();

    $blueprint = lookupParametersBlueprint();

    expect($blueprint->hasField('host_field'))->toBeTrue()
        ->and($blueprint->hasField('parameters'))->toBeFalse();
});

it("serves each lookup collection exactly one entry blueprint, from this package's directory", function (string $handle, string $blueprint): void {
    Collection::make($handle)->save();

    $registered = Blueprint::getAdditionalNamespaces()->get("collections.{$handle}");

    expect(Blueprint::in("collections/{$handle}")->keys()->all())->toBe([$blueprint])
        ->and(is_string($registered) ? realpath($registered) : null)->toBe(realpath(__DIR__."/../../../resources/collection-blueprints/{$handle}"));
})->with([
    'the lists collection' => [TaggedUrlLookup::LISTS_COLLECTION, 'lookup_list'],
    'the options collection' => [TaggedUrlLookup::OPTIONS_COLLECTION, 'lookup_option'],
]);

// Statamic lists the served file and the override under one handle and keeps the one that sorts
// last by `order` (a blueprint with none counts as 99999), then by title, so a host's copy
// wins only with a higher `order`
it('lets a host replace a served blueprint from `vendor/collections/<handle>` in its blueprint directory', function (string $handle, string $blueprint): void {
    $directory = Blueprint::directory().'/vendor/collections/'.$handle;
    File::ensureDirectoryExists($directory);
    File::put($directory.'/'.$blueprint.'.yaml', "title: Host copy\norder: 100000\nfields:\n  -\n    handle: host_field\n    field:\n      type: text\n");
    Blink::flush();

    expect(lookupEntryBlueprint($handle, $blueprint)->hasField('host_field'))->toBeTrue();
})->with([
    'the lists collection' => [TaggedUrlLookup::LISTS_COLLECTION, 'lookup_list'],
    'the options collection' => [TaggedUrlLookup::OPTIONS_COLLECTION, 'lookup_option'],
]);

it('builds the publish form and field meta the Control Panel renders for each blueprint', function (Closure $blueprint): void {
    // The entries fields read the lists collection, which the host defines
    $lists = Collection::make(TaggedUrlLookup::LISTS_COLLECTION);
    Assert::assertInstanceOf(StatamicCollection::class, $lists);
    $lists->save();

    $resolved = $blueprint();
    Assert::assertInstanceOf(StatamicBlueprint::class, $resolved);

    $fields = $resolved->fields()->addValues([]);
    Assert::assertInstanceOf(Fields::class, $fields);

    $processed = $fields->preProcess();
    Assert::assertInstanceOf(Fields::class, $processed);

    $meta = $processed->meta();
    Assert::assertInstanceOf(Illuminate\Support\Collection::class, $meta);
    $meta = $meta->all();

    expect($resolved->toPublishArray())->toHaveKey('tabs')
        ->and(array_keys($meta))->toBe(lookupFieldHandles($resolved));
})->with([
    'the lists collection' => [lookupListBlueprint(...)],
    'the options collection' => [lookupOptionBlueprint(...)],
    'the parameters global set' => [lookupParametersBlueprint(...)],
]);

it('offers a request field a text or a date input, text by default', function (): void {
    $input = lookupParameterSets()['custom']['input_type'];

    expect($input['options'])->toBe(['text' => 'Text', 'date' => 'Date'])
        ->and($input['default'])->toBe('text')
        ->and($input['if'])->toBe(['source_type' => 'equals request_field']);
});
