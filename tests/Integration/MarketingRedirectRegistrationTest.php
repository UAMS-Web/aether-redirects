<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;
use Statamic\Auth\File\User as FileStatamicUser;
use Statamic\Contracts\Auth\RoleRepository as RoleRepositoryContract;
use Statamic\CP\Navigation\Nav as Navigation;
use Statamic\CP\Navigation\NavItem;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Facades\Blueprint as BlueprintFacade;
use Statamic\Facades\Collection;
use Statamic\Facades\CP\Nav;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Permission;
use Statamic\Facades\Role;
use Statamic\Facades\Site;
use Statamic\Facades\Stache;
use Statamic\Facades\User;
use Statamic\Globals\Variables;
use Statamic\Stache\Stores\CollectionsStore;
use Statamic\Statamic as StatamicApplication;
use UAMSWeb\Aether\Redirects\Http\Controllers\CP\MarketingRedirectController;
use UAMSWeb\Aether\Redirects\ServiceProvider;
use UAMSWeb\Aether\Redirects\Services\MarketingRedirectStore;
use UAMSWeb\Aether\Redirects\Services\RedirectDomainList;
use UAMSWeb\Aether\Redirects\Services\RedirectDomainStore;
use UAMSWeb\Aether\Redirects\Services\TaggedUrlRequestStore;
use UAMSWeb\Aether\Redirects\Support\MarketingRedirect;
use UAMSWeb\Aether\Redirects\Support\TaggedUrlRequest;
use UAMSWeb\Aether\Redirects\Tests\Support\IsolatesStache;
use UAMSWeb\Aether\Redirects\Tests\Support\RedirectDomainRecords;

// Stache-isolated: every Stache store, users included, is re-rooted into this
// process's throwaway directory, and roles go to a per-test path below.
uses(IsolatesStache::class);

/**
 * What the provider registers for the marketing-redirect workflow
 * (UAMS-Web/uams-statamic#398): its two permissions, and the Tools nav items
 * each shown only to a user holding the matching permission, the review queue
 * with the number of requests awaiting approval as a badge.
 *
 * @command  vendor/bin/pest tests/Integration/MarketingRedirectRegistrationTest.php
 */
beforeEach(function (): void {
    // A role-holding user alongside others needs Statamic Pro, the edition the host runs
    config()->set('statamic.editions.pro', true);

    // Re-point the file role repository at a throwaway path so persisting a test
    // role never writes into the Testbench skeleton's roles file
    $rolesDir = storage_path('framework/testing/marketing-redirect-roles/'.uniqid('', true));
    File::ensureDirectoryExists($rolesDir);
    app(RoleRepositoryContract::class)->path($rolesDir.'/roles.yaml');

    // Provide the shared redirects global the pending count reads
    /** @var Statamic\Globals\GlobalSet $set */
    $set = GlobalSet::make('redirects');
    $set->title('Redirects');
    $set->save();

    /** @var Statamic\Sites\Site $site */
    $site = Site::default();
    /** @var Variables $vars */
    $vars = $set->makeLocalization($site->handle());
    $vars->data(['redirects' => []]);
    $vars->save();

    // Provide the redirect domains collection the pending count also reads
    $blueprint = 'collections/redirect_domains/redirect_domain.yaml';
    File::ensureDirectoryExists(dirname(BlueprintFacade::directory().'/'.$blueprint));
    File::copy(__DIR__.'/../Fixtures/blueprints/'.$blueprint, BlueprintFacade::directory().'/'.$blueprint);

    $path = __DIR__.'/../Fixtures/redirect_domains.yaml';
    $store = Stache::store('collections');
    Assert::assertInstanceOf(CollectionsStore::class, $store);

    $collection = $store->makeItemFromFile($path, File::get($path));
    Assert::assertInstanceOf(StatamicCollection::class, $collection);

    $collection->save();
});

/**
 * Persist a user holding `access cp` and the given permissions, through a role
 * of their own, and sign them in.
 *
 * @param  list<string>  $permissions  The permissions the user's role grants.
 * @return FileStatamicUser The signed-in user.
 */
function marketingRedirectRegistrationSignIn(array $permissions): FileStatamicUser
{
    // Grant the permissions through a role named for this user
    $handle = 'marketing-redirect-registration-'.Str::lower(Str::random(8));
    $role = Role::make($handle);
    $role->permissions(array_merge(['access cp'], $permissions));
    $role->save();

    // Persist the user with that role
    $user = User::make();
    Assert::assertInstanceOf(FileStatamicUser::class, $user);
    $user->id((string) Str::uuid());
    $user->email($handle.'@example.test');
    $user->assignRole($handle);
    $user->save();

    // Sign the user in for the nav build
    test()->actingAs($user);

    return $user;
}

/**
 * The Tools nav items the add-on adds for the signed-in user, keyed by label.
 *
 * Statamic's `AddonTestCase` replaces the `Nav` facade with a mock once the
 * application has booted, so the extension registered at boot cannot be read
 * back. The provider's boot is run again against that mock instead, which must
 * receive exactly one extension, and the extension is applied to a real nav.
 *
 * @return array<string, NavItem> The items the extension adds, keyed by label.
 */
function marketingRedirectRegistrationNavItems(): array
{
    $extension = null;

    // Capture the one extension the provider's boot registers
    Nav::shouldReceive('extend')->once()->andReturnUsing(function (Closure $callback) use (&$extension): void {
        $extension = $callback;
    });

    $provider = app()->getProvider(ServiceProvider::class);
    Assert::assertInstanceOf(ServiceProvider::class, $provider);
    $provider->bootAddon();
    Assert::assertInstanceOf(Closure::class, $extension);

    // Apply it to a real nav for the signed-in user
    $nav = new Navigation;
    $extension($nav);

    $items = [];

    // Key every item the extension added by its label
    foreach ($nav->items() as $item) {
        Assert::assertInstanceOf(NavItem::class, $item);

        /** @var string $label */
        $label = $item->display();
        $items[$label] = $item;

        // Key each child by its label too, so a test reads a screen wherever it sits
        $children = $item->children() ?? [];
        Assert::assertIsIterable($children);

        foreach ($children as $child) {
            Assert::assertInstanceOf(NavItem::class, $child);

            /** @var string $childLabel */
            $childLabel = $child->display();
            $items[$childLabel] = $child;
        }
    }

    return $items;
}

/**
 * The pending count the Marketing Redirects entry carries for its badge, or null with none.
 */
function marketingRedirectRegistrationBadge(): ?string
{
    $attributes = marketingRedirectRegistrationNavItems()['Marketing Redirects']->attributes();

    return is_array($attributes) && is_string($attributes['data-aether-pending'] ?? null)
        ? $attributes['data-aether-pending']
        : null;
}

/**
 * The icon directory of the `statamic/cms` this run installed.
 */
function marketingRedirectRegistrationIconDirectory(): string
{
    return dirname((string) new ReflectionClass(StatamicApplication::class)->getFileName(), 2).'/resources/svg/icons';
}

it('registers the permission to manage redirect domains with a label', function (): void {
    expect(Permission::get(RedirectDomainList::PERMISSION)->label())->toBe('Manage redirect domains');
});

it('registers the request and approval permissions', function (): void {
    expect(Permission::get(MarketingRedirectController::PERMISSION))->not->toBeNull()
        ->and(Permission::get(MarketingRedirectController::APPROVE_PERMISSION))->not->toBeNull();
});

it('shows a requester the entry and the request form, each linked and given an icon, and not the review queue', function (): void {
    marketingRedirectRegistrationSignIn([MarketingRedirectController::PERMISSION]);

    $items = marketingRedirectRegistrationNavItems();

    expect($items)->toHaveKey('Marketing Redirects')
        ->and($items)->not->toHaveKey('Review Redirects')
        ->and($items['Marketing Redirects']->section())->toBe('Tools')
        ->and($items['Marketing Redirects']->url())->toBe(cp_route('marketing-redirects.index'))
        ->and($items['Marketing Redirects']->icon())->toBe('link')
        ->and($items['Request a Redirect']->url())->toBe(cp_route('marketing-redirects.create'))
        ->and($items['Request a Redirect']->icon())->toBe('share-link');
});

it('shows the creation utility to a user who can request only generated vanity URLs', function (): void {
    marketingRedirectRegistrationSignIn([MarketingRedirectController::VANITY_PERMISSION]);

    $items = marketingRedirectRegistrationNavItems();

    expect($items)->toHaveKey('Marketing Redirects')
        ->and($items)->not->toHaveKey('Review Redirects');
});

it('shows the creation utility to a user who can request only custom vanity URLs', function (): void {
    marketingRedirectRegistrationSignIn([MarketingRedirectController::CUSTOM_VANITY_PERMISSION]);

    $items = marketingRedirectRegistrationNavItems();

    expect($items)->toHaveKey('Marketing Redirects')
        ->and($items)->not->toHaveKey('Review Redirects');
});

it('registers the tagged URL permission with a label and a description', function (): void {
    $permission = Permission::get(MarketingRedirectController::TAGGED_PERMISSION);

    expect(MarketingRedirectController::TAGGED_PERMISSION)->toBe('request tagged urls')
        ->and($permission)->not->toBeNull()
        ->and($permission->label())->toBe('Request tagged URLs')
        ->and($permission->description())->toContain('tagged URL');
});

it('shows the creation utility to a user who can request only tagged URLs', function (): void {
    marketingRedirectRegistrationSignIn([MarketingRedirectController::TAGGED_PERMISSION]);

    $items = marketingRedirectRegistrationNavItems();

    expect($items)->toHaveKey('Marketing Redirects')
        ->and($items)->not->toHaveKey('Review Redirects');
});

it('shows an approver the entry and the review queue, each linked and given an icon, and not the request form', function (): void {
    marketingRedirectRegistrationSignIn([MarketingRedirectController::APPROVE_PERMISSION]);

    $items = marketingRedirectRegistrationNavItems();

    expect($items)->toHaveKey('Review Redirects')
        ->and($items)->toHaveKey('Marketing Redirects')
        ->and($items)->not->toHaveKey('Request a Redirect')
        ->and($items['Review Redirects']->url())->toBe(cp_route('marketing-redirects.review'))
        ->and($items['Review Redirects']->icon())->toBe('checkbox');
});

it('nests the screens under the Marketing Redirects entry', function (): void {
    marketingRedirectRegistrationSignIn([MarketingRedirectController::PERMISSION, MarketingRedirectController::APPROVE_PERMISSION]);

    $items = marketingRedirectRegistrationNavItems();
    $children = [];

    // Read the labels of the entry's children
    $entryChildren = $items['Marketing Redirects']->children();
    Assert::assertIsIterable($entryChildren);

    foreach ($entryChildren as $child) {
        Assert::assertInstanceOf(NavItem::class, $child);
        $children[] = $child->display();
    }

    expect($children)->toBe(['Request a Redirect', 'Review Redirects']);
});

it('gives every navigation item an icon that is a file in the installed Statamic icon set', function (): void {
    marketingRedirectRegistrationSignIn([MarketingRedirectController::PERMISSION, MarketingRedirectController::APPROVE_PERMISSION]);

    $iconDirectory = marketingRedirectRegistrationIconDirectory();
    $items = marketingRedirectRegistrationNavItems();

    expect($items)->toHaveCount(3);

    foreach ($items as $label => $item) {
        $icon = $item->icon();
        Assert::assertIsString($icon, "{$label} has no icon");

        expect(is_file($iconDirectory.'/'.$icon.'.svg'))->toBeTrue("{$label} icon `{$icon}` is not in {$iconDirectory}");
    }
});

it('names icons from the installed set for the landing page', function (): void {
    $iconDirectory = marketingRedirectRegistrationIconDirectory();

    foreach ([MarketingRedirectController::ICON, MarketingRedirectController::ICON_REQUEST, MarketingRedirectController::ICON_REVIEW] as $icon) {
        expect(is_file($iconDirectory.'/'.$icon.'.svg'))->toBeTrue("icon `{$icon}` is not in {$iconDirectory}");
    }
});

it('shows neither item to a user holding neither permission', function (): void {
    marketingRedirectRegistrationSignIn([]);

    $items = marketingRedirectRegistrationNavItems();

    expect($items)->not->toHaveKey('Marketing Redirects')
        ->and($items)->not->toHaveKey('Review Redirects');
});

it('badges the entry with the pending count only when requests await approval', function (int $pending, ?string $badge): void {
    // Store the given number of pending requests
    for ($i = 0; $i < $pending; $i++) {
        app(MarketingRedirectStore::class)->create(
            MarketingRedirect::fromInput(['source' => '/pending-'.$i, 'destination' => '/target'])
        );
    }

    marketingRedirectRegistrationSignIn([MarketingRedirectController::APPROVE_PERMISSION]);

    expect(marketingRedirectRegistrationBadge())->toBe($badge);
})->with([
    'none pending' => [0, null],
    'one pending' => [1, '1'],
    'two pending' => [2, '2'],
]);

it('adds the pending domain requests to the pending count', function (int $global, int $domain, string $badge): void {
    // Store the given number of pending requests on each path
    for ($i = 0; $i < $global; $i++) {
        app(MarketingRedirectStore::class)->create(
            MarketingRedirect::fromInput(['source' => '/pending-'.$i, 'destination' => '/target'])
        );
    }

    RedirectDomainRecords::idFor('uams.info');

    for ($i = 0; $i < $domain; $i++) {
        app(RedirectDomainStore::class)->create(
            MarketingRedirect::fromInput(['source' => '/domain-'.$i, 'destination' => '/target', 'host' => 'uams.info'])
        );
    }

    marketingRedirectRegistrationSignIn([MarketingRedirectController::APPROVE_PERMISSION]);

    expect(marketingRedirectRegistrationBadge())->toBe($badge);
})->with([
    'domain only' => [0, 2, '2'],
    'both' => [1, 2, '3'],
]);

it('counts a pending tagged-only request in the badge', function (): void {
    // The host keeps tagged-only requests (UAMS-Web/aether-redirects#18)
    $collection = Collection::make(TaggedUrlRequestStore::COLLECTION);
    Assert::assertInstanceOf(StatamicCollection::class, $collection);
    $collection->save();

    app(TaggedUrlRequestStore::class)->create(new TaggedUrlRequest('https://www.uams.edu/'), null, null, 'creator', false, null);
    app(MarketingRedirectStore::class)->create(MarketingRedirect::fromInput(['source' => '/pending', 'destination' => '/target']));

    marketingRedirectRegistrationSignIn([MarketingRedirectController::APPROVE_PERMISSION]);

    expect(marketingRedirectRegistrationBadge())->toBe('2');
});

it('drops a reviewed request from the badge', function (): void {
    $store = app(MarketingRedirectStore::class);
    $first = $store->create(MarketingRedirect::fromInput(['source' => '/first', 'destination' => '/target']));
    $second = $store->create(MarketingRedirect::fromInput(['source' => '/second', 'destination' => '/target']));
    $user = marketingRedirectRegistrationSignIn([MarketingRedirectController::APPROVE_PERMISSION]);

    $reviewer = $user->id();
    Assert::assertIsString($reviewer);
    Assert::assertIsString($first['id']);
    Assert::assertIsString($second['id']);

    $store->approve($first['id'], $reviewer);

    expect(marketingRedirectRegistrationBadge())->toBe('1');

    $store->reject($second['id'], $reviewer, 'No');

    expect(marketingRedirectRegistrationBadge())->toBeNull();
});

it('shows no badge to a user who cannot review requests', function (): void {
    app(MarketingRedirectStore::class)->create(MarketingRedirect::fromInput(['source' => '/pending', 'destination' => '/target']));
    marketingRedirectRegistrationSignIn([MarketingRedirectController::PERMISSION]);

    expect(marketingRedirectRegistrationBadge())->toBeNull();
});
