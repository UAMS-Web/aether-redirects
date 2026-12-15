<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Redirects\Tests;

use Illuminate\Foundation\Application;
use Statamic\Addons\Manifest;
use Statamic\Testing\AddonTestCase;
use UAMSWeb\Aether\Redirects\ServiceProvider;
use UAMSWeb\Aether\Redirects\Tests\Support\UrlFieldtype;
use UAMSWeb\Aether\Shared\ServiceProvider as SharedServiceProvider;

/**
 * Base class for the Integration suite: boots a minimal Statamic through
 * Orchestra Testbench with this add-on's provider registered.
 */
abstract class TestCase extends AddonTestCase
{
    /**
     * The add-on provider Statamic's test case registers before each test.
     *
     * @var string Class name of this add-on's service provider.
     */
    protected string $addonServiceProvider = ServiceProvider::class;

    /**
     * Register the shared add-on's provider after Statamic's own, so the `aether-shared::`
     * fieldset namespace the blueprints reference resolves (UAMS-Web/aether-redirects#202).
     *
     * This method also gives each parallel worker its own add-on manifest.
     * Testbench's workers share one application skeleton, and Testbench gives each
     * its own `services.php` and `packages.php` but not Statamic's `addons.php`.
     * On Windows two workers rewriting that file at once fail with "Access is
     * denied" (UAMS-Web/aether-logo-list#89). Statamic reads `STATAMIC_ADDONS_CACHE`
     * when its provider registers, so it must be set ahead of that on every boot.
     * Testbench calls this method before registering providers, while
     * `getEnvironmentSetUp()` runs after they have registered (#267).
     *
     * @param  Application  $app  The application being configured.
     * @return array<int, class-string> The providers Testbench registers.
     */
    #[\Override]
    protected function getPackageProviders($app): array
    {
        // Point Statamic's add-on manifest at this worker's file, if any
        $manifest = self::addonsCachePath($_SERVER['TEST_TOKEN'] ?? null);
        if ($manifest !== null) {
            $_SERVER['STATAMIC_ADDONS_CACHE'] = $manifest;
        }

        return [...parent::getPackageProviders($app), SharedServiceProvider::class];
    }

    /**
     * Tell Testbench it is running in a parallel worker, before it builds the application.
     *
     * Testbench gives each worker its own package and service manifests only when
     * `LARAVEL_PARALLEL_TESTING` is set, as Laravel's parallel runner sets it. Pest
     * sets it only for a Laravel application, not for a package, where Testbench's
     * test case exists. Without it every worker rebuilds the one shared
     * `bootstrap/cache/packages.php`, and on Windows a cold run fails when a worker
     * replaces it while another holds it open (#74).
     */
    #[\Override]
    protected function setUp(): void
    {
        // Pest's paratest workers carry a token and nothing else that marks them parallel
        if (isset($_SERVER['TEST_TOKEN'])) {
            $_SERVER['LARAVEL_PARALLEL_TESTING'] = $_ENV['LARAVEL_PARALLEL_TESTING'] = '1';
        }

        parent::setUp();

        // Offer the `url` fieldtype the shared fieldset names, which the site provides
        UrlFieldtype::register();
    }

    /**
     * Give each parallel worker its own license-check cache, after Statamic's
     * test case sets the shared one.
     *
     * Every authenticated Control Panel page asks Statamic's license check, which
     * takes a file lock in the `outpost` cache store. Statamic's `AddonTestCase`
     * points that store at one directory for every worker, so on Windows a worker
     * opening the lock file while another holds it fails with "Permission denied",
     * failing whichever test was rendering a page (#126). A directory per worker
     * keeps the lock and the cached response apart, and still keeps the response
     * between tests, so the check does not reach the network on every test.
     *
     * Statamic sets the store here rather than in `defineEnvironment()`, which runs
     * first, so the override must follow the parent call.
     *
     * @param  Application  $app  The application being configured.
     */
    #[\Override]
    protected function getEnvironmentSetUp($app): void
    {
        // Let Statamic's test case configure the environment first
        parent::getEnvironmentSetUp($app);

        // List the shared add-on beside this one, which Statamic's test case does not, so its
        // `aether-shared::` fieldset namespace registers (UAMS-Web/aether-redirects#202)
        $manifest = $app->make(Manifest::class);
        $manifest->manifest = [
            ...($manifest->manifest ?? []),
            'uams-web/aether-shared' => [
                'id' => 'uams-web/aether-shared',
                'slug' => null,
                'version' => 'dev-main',
                'namespace' => 'UAMSWeb\\Aether\\Shared',
                'autoload' => 'src/',
                'provider' => SharedServiceProvider::class,
            ],
        ];

        // Point the license-check cache at this worker's directory, if any
        $path = self::outpostCachePath($_SERVER['TEST_TOKEN'] ?? null);
        if ($path !== null) {
            $app['config']->set('cache.stores.outpost.path', $path);
        }
    }

    /**
     * The license-check cache directory for a parallel worker token, or null
     * outside a parallel run.
     *
     * @param  mixed  $token  The parallel worker token, or null outside a parallel run.
     * @return ?string The worker's cache directory, or null without a usable token.
     */
    public static function outpostCachePath(mixed $token): ?string
    {
        return is_string($token) || is_int($token) ? storage_path("framework/cache/outpost-data-{$token}") : null;
    }

    /**
     * The add-on manifest path for a parallel worker token, or null outside a
     * parallel run. It is relative to the application's base path, because
     * Statamic treats a Windows drive path as relative.
     *
     * @param  mixed  $token  The parallel worker token, or null outside a parallel run.
     * @return ?string The worker's manifest path, or null without a usable token.
     */
    public static function addonsCachePath(mixed $token): ?string
    {
        return is_string($token) || is_int($token) ? "bootstrap/cache/test_{$token}_addons.php" : null;
    }

    /**
     * Give the application an encryption key, which a Control Panel request
     * needs for its session, and register the REST and GraphQL routes.
     *
     * @param  Application  $app  The application being configured.
     */
    protected function defineEnvironment($app): void
    {
        // Set an encryption key for the session
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));

        // Statamic registers the REST and GraphQL routes while booting, and only when
        // enabled, so they are enabled here; which resources they expose, and the Pro
        // edition they require, are read per request and left to each test.
        $app['config']->set('statamic.api.enabled', true);
        $app['config']->set('statamic.graphql.enabled', true);
    }
}
