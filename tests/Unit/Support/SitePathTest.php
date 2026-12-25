<?php

declare(strict_types=1);

use UAMSWeb\Aether\Redirects\Support\SitePath;

/**
 * Reading redirect paths relative to a site whose URL carries a path prefix
 * (UAMS-Web/aether-redirects#328).
 *
 * @command  vendor/bin/pest tests/Unit/Support/SitePathTest.php
 */
it('reads the path prefix of a site URL', function (string $siteUrl, string $prefix): void {
    expect(SitePath::prefix($siteUrl))->toBe($prefix);
})->with([
    'the root' => ['/', ''],
    'an empty URL' => ['', ''],
    'a relative prefix' => ['/health/', '/health'],
    'a relative prefix with no trailing slash' => ['/health', '/health'],
    'a nested prefix' => ['/health/clinics/', '/health/clinics'],
    'an absolute root' => ['https://example.com/', ''],
    'an absolute host only' => ['https://example.com', ''],
    'an absolute prefix' => ['https://example.com/health/', '/health'],
]);

it('reads a request path relative to the site', function (string $path, string $siteUrl, ?string $relative): void {
    expect(SitePath::relative($path, $siteUrl))->toBe($relative);
})->with([
    'a root site keeps the path' => ['/spine-care', '/', '/spine-care'],
    'a root site tidies the path' => ['spine-care/', '/', '/spine-care'],
    'a path below the prefix' => ['/health/spine-care', '/health/', '/spine-care'],
    'a nested path below the prefix' => ['/health/a/b', '/health/', '/a/b'],
    'a trailing slash below the prefix' => ['/health/spine-care/', '/health/', '/spine-care'],
    'a path with no leading slash' => ['health/spine-care', '/health/', '/spine-care'],
    'the site root' => ['/health', '/health/', '/'],
    'the site root with a slash' => ['/health/', '/health/', '/'],
    'a path outside the site' => ['/spine-care', '/health/', null],
    'a sibling that begins with the prefix' => ['/healthy/spine-care', '/health/', null],
    'an absolute site URL' => ['/health/spine-care', 'https://example.com/health/', '/spine-care'],
]);

it('places a root-relative target under the site', function (string $target, string $siteUrl, string $expected): void {
    expect(SitePath::target($target, $siteUrl))->toBe($expected);
})->with([
    'a root-relative target on a prefixed site' => ['/spine-care-new', '/health/', '/health/spine-care-new'],
    'the site root' => ['/', '/health/', '/health/'],
    'a query string' => ['/new?a=1', '/health/', '/health/new?a=1'],
    'an absolute site URL' => ['/new', 'https://example.com/health/', '/health/new'],
    'an absolute target' => ['https://uamshealth.com/new', '/health/', 'https://uamshealth.com/new'],
    'a protocol-relative target' => ['//uamshealth.com/new', '/health/', '//uamshealth.com/new'],
    'a target with no leading slash' => ['new', '/health/', 'new'],
    'the root site' => ['/new', '/', '/new'],
]);

it('leaves a source that carries the prefix below it, not matched as written', function (): void {
    // The path /health/health/x is the only request a source `/health/x` now answers on /health/
    expect(SitePath::relative('/health/health/x', '/health/'))->toBe('/health/x')
        ->and(SitePath::relative('/health/x', '/health/'))->toBe('/x');
});
