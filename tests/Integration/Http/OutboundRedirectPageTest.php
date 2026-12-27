<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Assert;
use Statamic\Facades\GlobalSet;
use Statamic\Globals\GlobalSet as StatamicGlobalSet;
use Statamic\Globals\Variables;
use UAMSWeb\Aether\Redirects\Tests\Support\IsolatesStache;

// Stache-isolated: each test saves the redirects global set.
uses(IsolatesStache::class);

/**
 * A redirect rule that counts its clicks answers with a page the site's tag manager runs
 * on, and every other rule redirects as before (UAMS-Web/uams-statamic#106). Each test
 * sends a real request through the kernel. The tag manager views are fixtures standing in
 * for the host's.
 *
 * @command  vendor/bin/pest tests/Integration/Http/OutboundRedirectPageTest.php
 */
beforeEach(function (): void {
    View::addLocation(__DIR__.'/../../Fixtures/views');
    config()->set('aether-redirects.outbound.tag_manager_view', 'tag_manager');
});

/**
 * Store one rule for `/old` that counts its clicks, with overridable fields.
 *
 * @param  array<string, mixed>  $overrides  Fields to add or override.
 */
function outboundRule(array $overrides = []): void
{
    $global = GlobalSet::make('redirects');
    Assert::assertInstanceOf(StatamicGlobalSet::class, $global);
    $global->title('Redirects');
    $global->save();

    $variables = $global->makeLocalization('default');
    Assert::assertInstanceOf(Variables::class, $variables);
    $variables->data(['redirects' => [[
        'id' => 'rule-old',
        'type' => 'redirect',
        'source' => '/old',
        'target_type' => 'url',
        'target_url' => 'https://example.org/destination',
        'track_outbound' => true,
        'response' => '302',
        'order' => 30,
        'use_regex' => false,
        'enabled' => true,
        ...$overrides,
    ]]]);
    $variables->save();
}

it('answers a counted rule with a page that loads the tag manager and names the target', function (): void {
    outboundRule();

    $this->get('/old')
        ->assertOk()
        ->assertSee('/* TAG MANAGER default */', false)
        ->assertSee('<a id="outbound-link" href="https://example.org/destination">Continue to example.org</a>', false)
        ->assertSee('<noscript><meta http-equiv="refresh" content="0;url=https://example.org/destination"></noscript>', false)
        ->assertSee("event: 'outbound_redirect'", false);
});

it('keeps the page out of the static cache, the browser cache and search engines', function (): void {
    outboundRule();

    $response = $this->get('/old');

    $response->assertHeader('X-Statamic-Uncacheable', 'true')->assertHeader('X-Robots-Tag', 'noindex');

    expect($response->headers->get('Cache-Control'))->toContain('no-store', 'private');
});

it("carries the site's nonce on its script when the site shares one", function (): void {
    outboundRule();

    $this->get('/old')->assertDontSee('nonce="abc123"', false);

    View::share('csp_nonce', 'abc123');

    expect(substr_count((string) $this->get('/old')->getContent(), 'nonce="abc123"'))->toBe(2);
});

it('sends the visitor on with the query string, escaped', function (): void {
    outboundRule(['target_url' => 'https://example.org/destination?q="><script>x</script>']);

    $this->get('/old?a=1&b=2')
        ->assertOk()
        ->assertSee('&quot;&gt;&lt;script&gt;x&lt;/script&gt;&amp;a=1&amp;b=2"', false)
        ->assertDontSee('<script>x</script>', false);
});

it('redirects with its own status when the click cannot be counted', function (array $overrides, string $target): void {
    /** @var array<string, mixed> $overrides */
    outboundRule($overrides);

    $this->get('/old')->assertStatus(302)->assertRedirect($target);
})->with([
    'the field is off' => [['track_outbound' => false], 'https://example.org/destination'],
    'the field was never saved' => [['track_outbound' => null], 'https://example.org/destination'],
    'the target is on this site' => [['target_url' => '/destination'], 'http://localhost/destination'],
    'the target is a full address on this site' => [['target_url' => 'http://localhost/destination'], 'http://localhost/destination'],
    'the target is not a web address' => [['target_url' => 'mailto:kirk@example.org'], 'mailto:kirk@example.org'],
]);

it('redirects and logs nothing when the site has no tag manager to load', function (?string $view): void {
    $log = Log::spy();
    config()->set('aether-redirects.outbound.tag_manager_view', $view);
    outboundRule();

    $this->get('/old')->assertStatus(302)->assertRedirect('https://example.org/destination');

    // Only a wrong name is worth a warning, and having no tag manager is a normal setup
    $log->shouldNotHaveReceived('warning');
})->with([
    'no view set' => [null],
    'an empty name' => [''],
    'a view that prints nothing' => ['tag_manager_off'],
]);

it('redirects and logs the name when the configured view does not exist', function (): void {
    $log = Log::spy();
    config()->set('aether-redirects.outbound.tag_manager_view', 'no_such_view');
    outboundRule();

    $this->get('/old')->assertStatus(302)->assertRedirect('https://example.org/destination');

    $log->shouldHaveReceived('warning')->once()->with(
        'The view that loads the tag manager on tracked redirects does not exist, so they redirect uncounted.',
        ['view' => 'no_such_view'],
    );
});

it('redirects a request that only asks for the headers', function (): void {
    outboundRule();

    $this->head('/old')->assertStatus(302)->assertRedirect('https://example.org/destination');
});
