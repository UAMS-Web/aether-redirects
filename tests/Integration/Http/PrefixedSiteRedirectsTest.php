<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Assert;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Globals\GlobalSet as StatamicGlobalSet;
use Statamic\Globals\Variables;
use UAMSWeb\Aether\Redirects\Tags\FindRedirectRule;
use UAMSWeb\Aether\Redirects\Tests\Support\IsolatesStache;

// Stache-isolated: each test saves the redirects global set.
uses(IsolatesStache::class);

/**
 * Rules on a site whose URL carries a path prefix are written relative to the
 * site, and served under it (UAMS-Web/aether-redirects#328). Each request goes
 * through the kernel, so Statamic picks the current site from the URL as it does
 * for a visitor, and the `find_redirect_rule` tag is run on the same site.
 *
 * @command  vendor/bin/pest tests/Integration/Http/PrefixedSiteRedirectsTest.php
 */
beforeEach(function (): void {
    View::addLocation(__DIR__.'/../../Fixtures/views');

    config()->set(['statamic.system.multisite' => true, 'statamic.editions.pro' => true]);
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'health' => ['name' => 'Health', 'url' => '/health/', 'locale' => 'en_US'],
    ]);
});

/**
 * Store redirect rows on one site's localization of the `redirects` global set.
 *
 * @param  string  $site  The site handle.
 * @param  list<array<string, mixed>>  $rows  The rows.
 * @param  list<string>  $sites  The sites the global set is registered on.
 */
function prefixedRules(string $site, array $rows, array $sites = ['default', 'health']): void
{
    $global = GlobalSet::findByHandle('redirects');

    if ($global === null) {
        $global = GlobalSet::make('redirects');
        Assert::assertInstanceOf(StatamicGlobalSet::class, $global);
        $global->title('Redirects');
        $global->sites(array_fill_keys($sites, null));
        $global->save();
    }

    Assert::assertInstanceOf(StatamicGlobalSet::class, $global);

    $variables = $global->makeLocalization($site);
    Assert::assertInstanceOf(Variables::class, $variables);
    $variables->data(['redirects' => $rows]);
    $variables->save();
}

/**
 * A stored redirect row for a source, with overridable fields.
 *
 * @param  string  $source  The stored source.
 * @param  array<string, mixed>  $overrides  Fields to add or override.
 * @return array<string, mixed> The row.
 */
function prefixedRule(string $source, array $overrides = []): array
{
    return [
        'id' => 'rule-'.md5($source),
        'type' => 'redirect',
        'source' => $source,
        'target_type' => 'url',
        'target_url' => '/spine-care-new',
        'response' => '301',
        'order' => 30,
        'use_regex' => false,
        'enabled' => true,
        ...$overrides,
    ];
}

it('matches a site-relative source against a request under the prefix', function (): void {
    prefixedRules('health', [prefixedRule('/spine-care')]);

    $this->get('/health/spine-care')->assertStatus(301)->assertRedirect('/health/spine-care-new');
});

it('sends a root-relative target under the site URL and forwards the query string', function (): void {
    prefixedRules('health', [prefixedRule('/spine-care', ['target_query_string' => 'utm=a'])]);

    $this->get('/health/spine-care')->assertRedirect('/health/spine-care-new?utm=a');
});

it('leaves an absolute target unchanged on a prefixed site', function (): void {
    prefixedRules('health', [prefixedRule('/spine-care', ['target_url' => 'https://uamshealth.com/new'])]);

    $this->get('/health/spine-care')->assertRedirect('https://uamshealth.com/new');
});

it('no longer matches a source written with the prefix', function (): void {
    prefixedRules('health', [prefixedRule('/health/spine-care')]);

    $this->get('/health/spine-care')->assertNotFound();
});

it('does not match a request outside the site against a rule stored on it', function (): void {
    prefixedRules('health', [prefixedRule('/spine-care')]);

    // The same path on the root site is not the health site's page
    $this->get('/spine-care')->assertNotFound();
});

it('matches no rule for a request outside every site when no site is at the host root', function (): void {
    Site::setSites([
        'health' => ['name' => 'Health', 'url' => '/health/', 'locale' => 'en_US'],
        'clinics' => ['name' => 'Clinics', 'url' => '/clinics/', 'locale' => 'en_US'],
    ]);
    prefixedRules('health', [prefixedRule('/spine-care')], ['health', 'clinics']);

    // Statamic answers with the default site, whose URL this path is not under
    $this->get('/spine-care')->assertNotFound();
    $this->get('/health/spine-care')->assertRedirect('/health/spine-care-new');
});

it('keeps a root site rule matching and redirecting as before', function (): void {
    prefixedRules('default', [prefixedRule('/old')]);

    $this->get('/old')->assertStatus(301)->assertRedirect('/spine-care-new');
});

it('serves a root site request that shares the path with a rule on the prefixed site', function (): void {
    prefixedRules('health', [prefixedRule('/shared', ['target_url' => '/health-only'])]);
    prefixedRules('default', [prefixedRule('/shared', ['target_url' => '/root-only'])]);

    $this->get('/shared')->assertRedirect('/root-only');
    $this->get('/health/shared')->assertRedirect('/health/health-only');
});

it('finds with the tag the rule the resolver serves on a prefixed site', function (): void {
    prefixedRules('health', [prefixedRule('/spine-care')]);
    Site::setCurrent('health');

    $find = function (string $uri): array {
        $tag = new FindRedirectRule;
        $tag->setContext(['current_uri' => $uri]);
        $tag->setParameters([]);

        return $tag->index();
    };

    $found = $find('/health/spine-care');
    expect($found)->toHaveCount(1)
        ->and($found[0]['source'])->toBe('/spine-care')
        ->and($find('/spine-care'))->toBe([])
        ->and($find('/healthy/spine-care'))->toBe([]);
});
