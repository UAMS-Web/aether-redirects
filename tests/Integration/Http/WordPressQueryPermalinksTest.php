<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Assert;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Globals\GlobalSet as StatamicGlobalSet;
use Statamic\Globals\Variables;
use Statamic\Sites\Site as StatamicSite;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use UAMSWeb\Aether\Redirects\Exceptions\SiteHttpException;
use UAMSWeb\Aether\Redirects\Http\Middleware\RedirectWordPressQueryPermalinks;
use UAMSWeb\Aether\Redirects\ServiceProvider;
use UAMSWeb\Aether\Redirects\Support\RedirectSource;
use UAMSWeb\Aether\Redirects\Support\RedirectStatus;
use UAMSWeb\Aether\Redirects\Tests\Support\IsolatesStache;

uses(IsolatesStache::class);

/**
 * The redirects of WordPress's `?p=` and `?page_id=` permalinks
 * (UAMS-Web/aether-redirects#308).
 *
 * @command  vendor/bin/pest tests/Integration/Http/WordPressQueryPermalinksTest.php
 */
beforeEach(function (): void {
    seedPermalinkRules([]);
});

/**
 * Store the `redirects` global set holding these rules.
 *
 * @param  list<array<string, mixed>>  $rows
 */
function seedPermalinkRules(array $rows): void
{
    /** @var StatamicSite $site */
    $site = Site::default();
    /** @var StatamicGlobalSet $set */
    $set = GlobalSet::findByHandle('redirects') ?? GlobalSet::make('redirects');
    $set->title('Redirects');
    $set->save();

    $variables = $set->in($site->handle()) ?? $set->makeLocalization($site->handle());
    Assert::assertInstanceOf(Variables::class, $variables);
    $variables->data(['redirects' => $rows]);
    $variables->save();
}

/**
 * A rule for post 4207, overridable per case.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function permalinkRule(array $overrides = []): array
{
    return [
        'id' => 'generated',
        'type' => 'redirect',
        'enabled' => true,
        'status' => RedirectStatus::Approved->value,
        'source' => '/?p=4207',
        'target_type' => 'url',
        'target_url' => '/news/a-post',
        'response' => '301',
        ...$overrides,
    ];
}

/**
 * Run the middleware over a request, with a `200` behind it so a pass-through shows.
 */
function runPermalinkMiddleware(string $uri, string $method = 'GET'): SymfonyResponse
{
    return app(RedirectWordPressQueryPermalinks::class)->handle(
        Request::create($uri, $method),
        static fn (Request $request): SymfonyResponse => response('rendered', 200),
    );
}

/**
 * The error a targetless rule raises, or null when none is raised.
 */
function permalinkError(string $uri): ?SiteHttpException
{
    try {
        runPermalinkMiddleware($uri);
    } catch (SiteHttpException $siteHttpException) {
        return $siteHttpException;
    }

    return null;
}

it('writes the source of a post id as `/?p=<id>`', function (): void {
    expect(RedirectSource::wordPressPermalink(4207))->toBe('/?p=4207');
});

it('redirects `?p=` and `?page_id=` by the one rule, from any path', function (string $uri): void {
    seedPermalinkRules([permalinkRule()]);

    $response = runPermalinkMiddleware($uri);

    expect($response->getStatusCode())->toBe(301)
        ->and($response->headers->get('Location'))->toBe(url('/news/a-post'));
})->with([
    'p' => ['/?p=4207'],
    'page_id' => ['/?page_id=4207'],
    'another path' => ['/some/page?p=4207'],
    'a non-numeric p before page_id' => ['/?p=a-post&page_id=4207'],
    'a zero p before page_id' => ['/?p=0&page_id=4207'],
]);

it('passes on a request that no rule answers', function (string $uri): void {
    seedPermalinkRules([permalinkRule()]);

    expect(runPermalinkMiddleware($uri)->getContent())->toBe('rendered');
})->with([
    'no query string' => ['/'],
    'unrelated parameter' => ['/?page=2'],
    'another id' => ['/?p=9999'],
    'non-numeric id' => ['/?p=a-post'],
    'zero id' => ['/?p=0'],
    'signed id' => ['/?p=-4207'],
    'array id' => ['/?p[]=4207'],
    'padded id' => ['/?p=%204207'],
]);

it('leaves a POST alone', function (): void {
    seedPermalinkRules([permalinkRule()]);

    expect(runPermalinkMiddleware('/?p=4207', 'POST')->getContent())->toBe('rendered');
});

it('withholds a rule that is not allowed to serve', function (string $key, mixed $value): void {
    seedPermalinkRules([permalinkRule([$key => $value])]);

    expect(runPermalinkMiddleware('/?p=4207')->getContent())->toBe('rendered');
})->with([
    'disabled' => ['enabled', false],
    'pending approval' => ['status', RedirectStatus::Pending->value],
    'rejected' => ['status', RedirectStatus::Rejected->value],
    'not yet valid' => ['valid_from', '2999-01-01'],
    'expired' => ['valid_until', '2000-01-01'],
    'no target' => ['target_url', null],
    'blank target' => ['target_url', '   '],
    'non-string target' => ['target_url', 5],
]);

it('serves the first servable rule after rows it skips', function (array $skipped): void {
    /** @var array<string, mixed> $skipped */
    seedPermalinkRules([permalinkRule($skipped), permalinkRule(['target_url' => '/the-served-one'])]);

    expect(runPermalinkMiddleware('/?p=4207')->headers->get('Location'))->toBe(url('/the-served-one'));
})->with([
    'another source' => [['source' => '/?p=1', 'target_url' => '/other']],
    'disabled' => [['enabled' => false]],
    'expired' => [['valid_until' => '2000-01-01']],
    'pending approval' => [['status' => RedirectStatus::Pending->value]],
]);

it('serves the lowest post id, and a rule with no `enabled` flag', function (): void {
    $rule = permalinkRule(['source' => '/?p=1']);
    unset($rule['enabled']);
    seedPermalinkRules([$rule]);

    expect(runPermalinkMiddleware('/?p=1')->getStatusCode())->toBe(301);
});

it('redirects with the status the rule names, and 301 otherwise', function (mixed $response, int $status): void {
    seedPermalinkRules([permalinkRule(['response' => $response])]);

    expect(runPermalinkMiddleware('/?p=4207')->getStatusCode())->toBe($status);
})->with([
    '302' => ['302', 302],
    '303' => ['303', 303],
    '307' => ['307', 307],
    '308' => ['308', 308],
    'an integer' => [308, 308],
    'none' => [null, 301],
    'not a redirect' => ['200', 301],
    'a decimal spelling of a redirect' => ['308.0', 301],
    'a decimal spelling of a gone code' => ['410.0', 301],
]);

it('trims the target', function (): void {
    seedPermalinkRules([permalinkRule(['target_url' => '  /news/a-post  '])]);

    expect(runPermalinkMiddleware('/?p=4207')->headers->get('Location'))->toBe(url('/news/a-post'));
});

it('raises the site error for a targetless code, with the rule message', function (mixed $response, int $status): void {
    seedPermalinkRules([permalinkRule(['response' => $response, 'target_url' => null, 'message' => 'Closed in 2019.'])]);

    $error = permalinkError('/?p=4207');

    expect($error?->getStatusCode())->toBe($status)
        ->and($error?->getMessage())->toBe('Closed in 2019.');
})->with([
    'forbidden' => ['403', 403],
    'gone' => ['410', 410],
    'legal reasons' => ['451', 451],
    'an integer' => [410, 410],
]);

it('raises an empty message for a gone rule that carries none', function (): void {
    seedPermalinkRules([permalinkRule(['response' => '410', 'target_url' => null])]);

    expect(permalinkError('/?p=4207')?->getMessage())->toBe('');
});

it('answers a front-end request for the site root', function (): void {
    seedPermalinkRules([permalinkRule()]);

    $this->get('/?page_id=4207')->assertStatus(301)->assertRedirect('/news/a-post');
});

it('runs ahead of everything else in the `statamic.web` group', function (): void {
    $groups = app(Router::class)->getMiddlewareGroups();

    expect(Arr::first(Arr::wrap($groups['statamic.web'])))->toBe(RedirectWordPressQueryPermalinks::class);
});

it('stays at the front when the HTTP kernel owns the group and changes it later', function (): void {
    $kernel = app(HttpKernel::class);
    Assert::assertInstanceOf(Kernel::class, $kernel);
    $router = app(Router::class);

    // Give the kernel the group, as a host that appends to it in `bootstrap/app.php` does
    $kernel->setMiddlewareGroups([...$kernel->getMiddlewareGroups(), 'statamic.web' => ['host.middleware']]);
    $router->pushMiddlewareToGroup('statamic.web', 'statamic.middleware');
    $router->middlewarePriority = ['router.priority'];

    // Run the step the provider runs at boot, then change a kernel group
    new ReflectionMethod(ServiceProvider::class, 'redirectWordPressPermalinks')
        ->invoke(new ServiceProvider(app()), $kernel);

    // The router's priority survives the copy
    expect($router->middlewarePriority)->toBe(['router.priority']);

    $kernel->appendMiddlewareToGroup('statamic.web', 'later.middleware');

    expect($router->getMiddlewareGroups()['statamic.web'])->toBe([
        RedirectWordPressQueryPermalinks::class,
        'host.middleware',
        'statamic.middleware',
        'later.middleware',
    ]);
});
