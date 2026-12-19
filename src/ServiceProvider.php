<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Redirects;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Foundation\Http\Kernel as FoundationKernel;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Statamic\CP\Navigation\NavItem;
use Statamic\Exceptions\NotFoundHttpException;
use Statamic\Facades\Blueprint;
use Statamic\Facades\CP\Nav;
use Statamic\Facades\Permission;
use Statamic\Facades\User;
use Statamic\Facades\YAML;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Fields\BlueprintRepository;
use Statamic\Providers\AddonServiceProvider;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException as SymfonyNotFoundHttpException;
use UAMSWeb\Aether\Redirects\Http\Controllers\CP\MarketingRedirectController;
use UAMSWeb\Aether\Redirects\Http\Middleware\RedirectWordPressQueryPermalinks;
use UAMSWeb\Aether\Redirects\Http\Middleware\ServeRedirectDomainRequests;
use UAMSWeb\Aether\Redirects\Services\MarketingRedirectStore;
use UAMSWeb\Aether\Redirects\Services\NotFoundRedirectResolver;
use UAMSWeb\Aether\Redirects\Services\RedirectDomainList;
use UAMSWeb\Aether\Redirects\Services\RedirectDomainStore;
use UAMSWeb\Aether\Redirects\Services\TaggedUrlRequestStore;
use UAMSWeb\Aether\Redirects\Support\BackHalf;
use UAMSWeb\Aether\Redirects\Support\RandomCode;
use UAMSWeb\Aether\Redirects\Support\ShortCode;
use UAMSWeb\Aether\Redirects\Support\TaggedUrlLookup;

/**
 * Service provider for the add-on.
 *
 * The host application discovers it through `extra.laravel.providers` in
 * `composer.json`. Register the add-on's tags, fieldtypes, listeners, routes and
 * the like here, using the properties `AddonServiceProvider` documents, or in
 * `bootAddon()` for anything that needs Statamic booted first.
 */
class ServiceProvider extends AddonServiceProvider
{
    /**
     * The collections whose entry blueprints this package serves: one directory each
     * under `resources/collection-blueprints`, added as the `collections.<handle>` namespace.
     */
    public const array COLLECTION_BLUEPRINT_DIRECTORIES = ['redirect_domains', 'redirect_hosts', 'lookup_lists', 'lookup_options'];

    /**
     * The Vite build of the Control Panel assets. `input` and `publicDirectory`
     * must match `vite.config.js`; the built files are committed under
     * `resources/dist`.
     *
     * @var array{input: list<string>, publicDirectory: string}
     */
    // PCOV attributes no coverage to a constant's initializer, so Pest selects no test for its mutants and
    // reports them uncovered. A changed value is observable, and `ViteBuildTest` and `ServiceProviderTest` pins it.
    // @pest-mutate-ignore:RemoveArrayItem
    protected $vite = [
        'input' => [
            'resources/js/cp.js',
            'resources/css/cp.css',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    /**
     * Register the add-on's container bindings.
     *
     * Binds the generator a vanity URL request draws its back-half with
     * (UAMS-Web/aether-redirects#15), so a host or a test can replace it.
     */
    public function register(): void
    {
        $this->app->bind(BackHalf::GENERATOR, static fn (): RandomCode => BackHalf::generator());
        $this->app->bind(ShortCode::GENERATOR, static fn (): RandomCode => ShortCode::generator());
    }

    /**
     * Boot the add-on once Statamic has booted.
     *
     * Registers the middleware that answers the redirect domains' requests, the one
     * that answers WordPress's `?p=` and `?page_id=` permalinks, the
     * hooks that answer a 404 with the `redirects` global set's rule for its path,
     * and the marketing-redirect workflow's permissions, Control Panel routes and
     * Tools nav items.
     * The host owns the `redirect_domains` collection, the `redirects` global set,
     * their config and their blueprints, and its error views.
     */
    public function bootAddon(): void
    {
        // Answer a redirect domain's request on the global stack, after the host's own
        // global middleware, so it runs before routing and never reaches Statamic's
        // catch-all route
        // Every Laravel HTTP kernel extends the framework's, which has pushMiddleware()
        $kernel = $this->app->make(HttpKernel::class);
        $kernel->pushMiddleware(ServeRedirectDomainRequests::class);

        $this->redirectWordPressPermalinks($kernel);

        $this->answerNotFoundWithRedirects();
        $this->provideRedirectsBlueprint();
        $this->provideParametersBlueprint();
        $this->provideCollectionBlueprints();

        $this->bootMarketingRedirectPermissions();
        $this->bootMarketingRedirectRoutes();
        $this->bootMarketingRedirectNav();
    }

    /**
     * Put the WordPress permalink redirects at the front of the `statamic.web` group
     * (UAMS-Web/aether-redirects#308).
     *
     * They go ahead of Statamic's own middleware, so a moved URL redirects before the
     * static cache can serve the home page for it, and ahead of an access gate on that
     * page. `$middlewareGroups` can only append. A host that changes the group in
     * `bootstrap/app.php` makes the HTTP kernel own it, and the kernel's next change
     * copies its groups over the router's, so the router's groups are copied into the
     * kernel.
     *
     * @param  HttpKernel  $kernel  The application's HTTP kernel.
     */
    private function redirectWordPressPermalinks(HttpKernel $kernel): void
    {
        $router = $this->app->make(Router::class);
        $router->prependMiddlewareToGroup('statamic.web', RedirectWordPressQueryPermalinks::class);

        // Every Laravel HTTP kernel extends the framework's, so this only narrows the type
        // for static analysis
        // @pest-mutate-ignore:InstanceOfToTrue
        if ($kernel instanceof FoundationKernel) {
            // Read the router before either setter runs, because each one overwrites it
            $routerGroups = $router->getMiddlewareGroups();
            $priority = $router->middlewarePriority;
            $groups = [];

            foreach ($kernel->getMiddlewareGroups() as $name => $middleware) {
                $groups[$name] = $routerGroups[$name] ?? $middleware;
            }

            $kernel->setMiddlewareGroups($groups);
            $kernel->setMiddlewarePriority($priority);
        }
    }

    /**
     * Register the marketing-redirect workflow's permissions
     * (UAMS-Web/uams-statamic#398).
     *
     * Requesting and approving are separate permissions, so a requester can be
     * kept from approving their own request (a super admin excepted). Making a `go.uams.edu` short link is
     * its own permission (UAMS-Web/aether-redirects#84).
     */
    private function bootMarketingRedirectPermissions(): void
    {
        Permission::group('redirects', 'Redirects', function (): void {
            Permission::register(MarketingRedirectController::PERMISSION)
                ->label(__('Create marketing redirects'));
            Permission::register(MarketingRedirectController::VANITY_PERMISSION)
                ->label(__('Request vanity URLs'))
                ->description(__('Request a vanity URL on a vanity domain, with a back-half the system generates, and a tagged URL. Holding Create marketing redirects includes this.'));
            Permission::register(MarketingRedirectController::CUSTOM_VANITY_PERMISSION)
                ->label(__('Request custom vanity URLs'))
                ->description(__('Request a vanity URL on a vanity domain with a back-half the requester types, or one the system generates, and a tagged URL. Holding Create marketing redirects includes this.'));
            Permission::register(MarketingRedirectController::TAGGED_PERMISSION)
                ->label(__('Request tagged URLs'))
                ->description(__('Request a tagged URL through the marketing redirect form, without a vanity URL. Holding Create marketing redirects includes this.'));
            Permission::register(MarketingRedirectController::APPROVE_PERMISSION)
                ->label(__('Approve marketing redirects'));
            Permission::register(MarketingRedirectController::SHORT_LINK_PERMISSION)
                ->label(__('Create short links'));
            Permission::register(RedirectDomainList::PERMISSION)
                ->label(__('Manage redirect domains'));
        });
    }

    /**
     * Register the create screen, the review queue and their endpoints as
     * Control Panel routes, under the `marketing-redirects.` route names
     * (UAMS-Web/uams-statamic#398).
     */
    private function bootMarketingRedirectRoutes(): void
    {
        $this->registerCpRoutes(function (): void {
            Route::prefix('redirects/marketing')->name('marketing-redirects.')->group(function (): void {
                Route::get('/', [MarketingRedirectController::class, 'create'])->name('create');
                Route::post('/', [MarketingRedirectController::class, 'store'])->name('store');
                Route::post('short-code', [MarketingRedirectController::class, 'shortCode'])->name('short-code');
                Route::get('overview', [MarketingRedirectController::class, 'overview'])->name('index');
                Route::get('review', [MarketingRedirectController::class, 'index'])->name('review');
                Route::post('{redirect}/approve', [MarketingRedirectController::class, 'approve'])->name('approve');
                Route::post('{redirect}/reject', [MarketingRedirectController::class, 'reject'])->name('reject');
                require __DIR__.'/../routes/marketing-qr.php';
                require __DIR__.'/../routes/marketing-tagged-url.php';
            });
        });
    }

    /**
     * Add the Marketing Redirects entry to the Tools nav, with its screens as children
     * (UAMS-Web/uams-statamic#398, UAMS-Web/aether-redirects#221).
     *
     * The entry links to a landing page that lists the screens as cards. Requesters see the
     * creation utility; approvers see the review queue, and on the entry itself the number of
     * requests awaiting approval, as a badge (UAMS-Web/aether-redirects#299). The entry shows
     * to a user who sees at least one of them.
     */
    private function bootMarketingRedirectNav(): void
    {
        Nav::extend(function ($nav): void {
            /** @var \Statamic\Auth\File\User|null $user */
            $user = User::current();

            // Show nothing to a request with no signed-in user
            if ($user === null) {
                return;
            }

            /** @var \Statamic\CP\Navigation\Nav $nav */
            $children = [];
            // Stays null for a user with no review queue
            $pending = null;

            // Show the creation utility to users who can request redirects or tagged URLs, or make short links
            if (array_any(MarketingRedirectController::REQUEST_PERMISSIONS, fn (string $permission): bool => $user->can($permission))) {
                /** @var NavItem $item */
                $item = $nav->item(__('Request a Redirect'));
                $item->route('marketing-redirects.create');
                $item->icon(MarketingRedirectController::ICON_REQUEST);
                $children[] = $item;
            }

            // Show the review queue to approvers
            if ($user->can(MarketingRedirectController::APPROVE_PERMISSION)) {
                // Read the pending count once so approvers see outstanding work in the nav
                $pending = app(MarketingRedirectStore::class)->pendingCount()
                    + count(app(RedirectDomainStore::class)->pending())
                    + count(app(TaggedUrlRequestStore::class)->pending());

                /** @var NavItem $reviewItem */
                $reviewItem = $nav->item(__('Review Redirects'));
                $reviewItem->route('marketing-redirects.review');
                $reviewItem->icon(MarketingRedirectController::ICON_REVIEW);
                $children[] = $reviewItem;
            }

            // The entry shows only to a user who sees at least one child
            if ($children === []) {
                return;
            }

            /** @var NavItem $tools */
            $tools = $nav->tools(__('Marketing Redirects')); // @phpstan-ignore method.notFound
            $tools->route('marketing-redirects.index');
            $tools->icon(MarketingRedirectController::ICON);
            $tools->children($children);

            // Statamic binds these to the entry's link, where `resources/css/cp.css` draws the
            // badge. A child cannot carry a view, and a view on this entry would replace the
            // child list, so neither can hold Statamic's own badge component
            if ($pending > 0) {
                $tools->attributes(['data-aether-pending' => (string) $pending]);
            }
        });
    }

    /**
     * Serve the `redirects` global set's blueprint from this package when the host
     * has none of its own (UAMS-Web/uams-statamic#398).
     *
     * Statamic looks a global set's blueprint up only in the host's blueprint
     * directory, as `globals/<handle>.yaml`, so an add-on namespace cannot serve it.
     * A fallback can: Statamic uses it only when that file is absent, so a host that
     * keeps or saves its own copy, as the Control Panel's blueprint editor does,
     * overrides this one. Its `target_url` field reads `aether-shared`'s `uamsweb_common`
     * fieldset, as the redirect domains blueprint does.
     */
    private function provideRedirectsBlueprint(): void
    {
        $this->provideGlobalBlueprint(NotFoundRedirectResolver::GLOBAL_HANDLE);
    }

    /**
     * Serve the `tagged_url_parameters` global set's blueprint from this package when
     * the host has none of its own (UAMS-Web/aether-redirects#51).
     *
     * Unlike a global set, a collection's entry blueprints have no fallback to fall back
     * on, so the lists and options collections' blueprints are served as namespaces by
     * `provideCollectionBlueprints()` (UAMS-Web/aether-redirects#234). A host's own
     * `resources/blueprints/collections/<handle>` is then ignored; its override goes in
     * `resources/blueprints/vendor/collections/<handle>`.
     */
    private function provideParametersBlueprint(): void
    {
        $this->provideGlobalBlueprint(TaggedUrlLookup::PARAMETERS_GLOBAL);
    }

    /**
     * Serve the `redirect_domains`, `redirect_hosts`, `lookup_lists` and `lookup_options`
     * collections' entry blueprints from this package (UAMS-Web/aether-redirects#170,
     * UAMS-Web/aether-redirects#234).
     *
     * Each collection's directory under `resources/collection-blueprints` is added as
     * the `collections.<handle>` namespace, with the handles and field handles
     * unchanged. Statamic reads a collection's blueprints from that namespace only
     * when the host carries the `statamic-blueprint-namespace-slash` patch from
     * `uams-web/patches-statamic-cms`, which `composer-patches` applies from the
     * root package alone. A host without the patch fails with `Undefined array key 0`.
     */
    private function provideCollectionBlueprints(): void
    {
        foreach (self::COLLECTION_BLUEPRINT_DIRECTORIES as $collection) {
            Blueprint::addNamespace("collections.{$collection}", self::collectionBlueprintPath($collection));
        }
    }

    /**
     * The directory holding a collection's entry blueprints in this package.
     */
    public static function collectionBlueprintPath(string $collection): string
    {
        return \dirname(__DIR__)."/resources/collection-blueprints/{$collection}";
    }

    /**
     * Serve a global set's blueprint from `resources/blueprints/globals`, which
     * Statamic uses only when the host has no blueprint file of its own for the set.
     *
     * @param  string  $handle  The global set's handle.
     */
    private function provideGlobalBlueprint(string $handle): void
    {
        $path = __DIR__.'/../resources/blueprints/globals/'.$handle.'.yaml';

        // Resolved as the concrete repository rather than through the `Blueprint`
        // facade, whose `setFallback()` docblock leaves `Closure` unimported
        app(BlueprintRepository::class)->setFallback(
            'globals.'.$handle,
            function () use ($path): StatamicBlueprint {
                $blueprint = new StatamicBlueprint;
                $blueprint->setContents(YAML::file($path)->parse());

                return $blueprint;
            },
        );
    }

    /**
     * Answer a 404 with the stored redirect rule for its path, before the 404 page
     * renders (UAMS-Web/uams-statamic#398).
     *
     * Statamic's own 404, which its routes raise for a URL with no content, runs
     * its render hook first, ahead of any cached error page. A plain `abort(404)`
     * raises Symfony's exception, which has no render of its own, so Laravel's
     * handler reaches the `renderable()` callback for it. Either way a null from
     * the resolver lets the 404 render as before.
     */
    private function answerNotFoundWithRedirects(): void
    {
        // Statamic binds the hook to the exception, so it reads the request it is given
        NotFoundHttpException::renderUsing(
            fn (Request $request): ?Response => app(NotFoundRedirectResolver::class)->responseFor($request)
        );

        // Every Laravel exception handler extends the framework's, which has renderable().
        // Typed as the contract, since a dev tool may bind its own adapter in its place
        /** @var ExceptionHandler $handler */
        $handler = $this->app->make(ExceptionHandler::class);

        // Laravel's handler and every application's extend the framework's, so this
        // only narrows the type for static analysis
        // @pest-mutate-ignore:InstanceOfToTrue
        if ($handler instanceof Handler) {
            $handler->renderable(
                fn (SymfonyNotFoundHttpException $exception, Request $request): ?Response => app(NotFoundRedirectResolver::class)->responseFor($request)
            );
        }
    }
}
