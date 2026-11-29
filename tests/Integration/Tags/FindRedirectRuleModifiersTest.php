<?php

declare(strict_types=1);

use PHPUnit\Framework\Assert;
use Statamic\Facades\Antlers;
use Statamic\Facades\GlobalSet;
use Statamic\Globals\GlobalSet as StatamicGlobalSet;
use Statamic\Globals\Variables;
use UAMSWeb\Aether\Redirects\Tests\Support\IsolatesStache;

// Stache-isolated: each test saves the redirects global set.
uses(IsolatesStache::class);

/**
 * The values `{{ find_redirect_rule }}` returns, rendered through an Antlers template with a modifier applied.
 *
 * `statamic/cms` 6.43.0 changed how Antlers applies a modifier to a value a tag returns (statamic/cms#15874),
 * and the other tests render the tag's plain values or call the tag directly, so none reaches this path.
 * The tag returns the stored rule, so a 404 template can pipe any of its fields through a modifier.
 *
 * @command  vendor/bin/pest tests/Integration/Tags/FindRedirectRuleModifiersTest.php
 */

/**
 * Store one redirect rule on the default site's `redirects` global set.
 *
 * @param  array<string, mixed>  $overrides  Fields to add to the rule.
 */
function modifierRule(array $overrides = []): void
{
    $global = GlobalSet::make('redirects');
    Assert::assertInstanceOf(StatamicGlobalSet::class, $global);
    $global->title('Redirects');
    $global->save();

    $variables = $global->makeLocalization('default');
    Assert::assertInstanceOf(Variables::class, $variables);
    $variables->data(['redirects' => [[
        'id' => 'rule-gone',
        'type' => 'redirect',
        'source' => '/gone',
        'target_type' => 'url',
        'target_url' => 'https://uamshealth.com/destination',
        'response' => '410',
        'order' => 30,
        'use_regex' => false,
        'enabled' => true,
        ...$overrides,
    ]]]);
    $variables->save();
}

/**
 * Render a template body inside the tag for the `/gone` request, as the 404 template would.
 *
 * @param  string  $body  The template between the tag's pair.
 */
function renderModifiedRule(string $body): string
{
    return (string) Antlers::parse(
        '{{ find_redirect_rule }}'.$body.'{{ /find_redirect_rule }}',
        ['current_uri' => '/gone'],
        // Trusted: parsed as a template rather than user content, so no content-tag allow-list can refuse the tag.
        true,
    );
}

it('renders a returned message through raw with its markup unescaped', function (): void {
    modifierRule(['message' => 'Moved to <b>Giving</b>']);

    expect(renderModifiedRule('{{ message | raw }}'))->toBe('Moved to <b>Giving</b>');
});

it('renders a returned message through sanitize with its markup escaped', function (): void {
    modifierRule(['message' => 'Moved to <b>Giving</b>']);

    expect(renderModifiedRule('{{ message | sanitize }}'))->toBe('Moved to &lt;b&gt;Giving&lt;/b&gt;');
});

it('renders a returned target through another modifier', function (): void {
    modifierRule();

    expect(renderModifiedRule('{{ target_url | upper }}'))->toBe('HTTPS://UAMSHEALTH.COM/DESTINATION');
});
