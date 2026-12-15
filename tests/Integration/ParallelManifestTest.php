<?php

declare(strict_types=1);

use Illuminate\Foundation\PackageManifest;
use Statamic\Addons\Manifest;
use UAMSWeb\Aether\Redirects\Tests\TestCase;

/**
 * Pins the per-worker package manifest (#74): Testbench names the manifest file
 * after the worker only when `LARAVEL_PARALLEL_TESTING` is set, and Pest does not
 * set it for a package suite, so `TestCase::setUp()` sets it.
 */
it('names the package manifest after the worker in a parallel run', function (): void {
    $token = $_SERVER['TEST_TOKEN'] ?? null;
    if (! is_string($token) && ! is_int($token)) {
        $this->markTestSkipped('Only a parallel worker has a token.');
    }

    expect(basename((string) app(PackageManifest::class)->manifestPath))->toBe('test_'.$token.'_packages.php');
});

/*
 * Pins the per-worker add-on manifest (#267): Testbench keeps the package and
 * service manifests apart per worker, but not Statamic's `addons.php`, so
 * `TestCase::getPackageProviders()` points `STATAMIC_ADDONS_CACHE` at the worker's file.
 */
it('names an add-on manifest per parallel worker', function (): void {
    expect(TestCase::addonsCachePath('2'))->toBe('bootstrap/cache/test_2_addons.php')
        ->and(TestCase::addonsCachePath(3))->toBe('bootstrap/cache/test_3_addons.php')
        ->and(TestCase::addonsCachePath(null))->toBeNull();
});

it("boots Statamic on this worker's own add-on manifest", function (): void {
    // Boot again from a clean variable, as the first test in a worker does
    unset($_SERVER['STATAMIC_ADDONS_CACHE']);
    $this->refreshApplication();

    // In a parallel run the worker's own file, and Statamic's usual one in a serial run
    $expected = TestCase::addonsCachePath($_SERVER['TEST_TOKEN'] ?? null) ?? 'bootstrap/cache/addons.php';

    expect(app(Manifest::class)->manifestPath)->toBe(app()->basePath($expected));
});
