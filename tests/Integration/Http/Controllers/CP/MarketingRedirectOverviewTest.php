<?php

declare(strict_types=1);

require_once __DIR__.'/../../../../Support/MarketingRedirectDomainHelpers.php';

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Inertia\Testing\AssertableInertia;
use UAMSWeb\Aether\Redirects\Http\Controllers\CP\MarketingRedirectController;
use UAMSWeb\Aether\Redirects\ServiceProvider;
use UAMSWeb\Aether\Redirects\Tests\Support\IsolatesStache;

uses(IsolatesStache::class);

covers(MarketingRedirectController::class, ServiceProvider::class);

/**
 * HTTP tests for the Marketing Redirects landing page (UAMS-Web/aether-redirects#221): a card
 * for each screen the user may open, and a refusal for a user who may open neither.
 *
 * @command  vendor/bin/pest tests/Integration/Http/Controllers/CP/MarketingRedirectOverviewTest.php
 */
beforeEach(function (): void {
    test()->withoutMiddleware(PreventRequestForgery::class);
    test()->withoutVite();
    mrdSetUp();
    mrdMainSiteGlobal();
});

it('lists the request form and no review card for a requester', function (): void {
    test()->actingAs(mrdUser([MarketingRedirectController::PERMISSION]));

    test()->get(mrdRoute('marketing-redirects.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('aether-redirects::MarketingRedirectIndex')
            ->has('screens', 1)
            ->where('screens.0.title', 'Request a redirect')
            ->where('screens.0.description', 'Request a redirect, a vanity URL, a tagged URL or a short link.')
            ->where('screens.0.url', mrdRoute('marketing-redirects.create'))
            ->where('screens.0.icon', MarketingRedirectController::ICON_REQUEST));
});

it('lists the review queue and no request card for an approver', function (): void {
    test()->actingAs(mrdUser([MarketingRedirectController::APPROVE_PERMISSION]));

    test()->get(mrdRoute('marketing-redirects.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->has('screens', 1)
            ->where('screens.0.title', 'Review Redirects')
            ->where('screens.0.description', 'Approve or reject the requests that await approval.')
            ->where('screens.0.url', mrdRoute('marketing-redirects.review'))
            ->where('screens.0.icon', MarketingRedirectController::ICON_REVIEW));
});

it('lists both screens for a user who may open both', function (): void {
    test()->actingAs(mrdUser([MarketingRedirectController::PERMISSION, MarketingRedirectController::APPROVE_PERMISSION]));

    test()->get(mrdRoute('marketing-redirects.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->has('screens', 2));
});

it('refuses a user who may open neither screen', function (): void {
    test()->actingAs(mrdUser([]));

    test()->get(mrdRoute('marketing-redirects.index'))->assertForbidden();
});

it('keeps the request form and the review queue at their current URLs', function (): void {
    expect(parse_url(mrdRoute('marketing-redirects.create'), PHP_URL_PATH))->toEndWith('/redirects/marketing')
        ->and(parse_url(mrdRoute('marketing-redirects.review'), PHP_URL_PATH))->toEndWith('/redirects/marketing/review');
});
