<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Redirects\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Statamic\Facades\URL;
use Statamic\View\View as StatamicView;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page that counts a redirect to another site before the visitor leaves
 * (UAMS-Web/uams-statamic#106).
 *
 * A redirect is an HTTP response with no page, so a tag manager never runs on it and
 * the hop to another site goes uncounted. A rule with **Count this click**
 * (`track_outbound`) on answers with a small page instead: it loads the site's own tag
 * manager, pushes one `outbound_redirect` event and moves the visitor on.
 *
 * The page is only for a visit it can count. {@see responseFor()} answers null, and the
 * rule redirects as any other does, when:
 *
 * - the rule does not ask for it;
 * - the request is not a `GET`, such as a link checker's `HEAD`;
 * - the target is not an `http` or `https` address outside this application; or
 * - the site has no tag manager to load: `aether-redirects.outbound.tag_manager_view` is
 *   not set, or the view it names prints nothing.
 */
class OutboundRedirectPage
{
    /**
     * The page for a matched rule, or null when the rule should redirect as usual.
     *
     * @param  Request  $request  The request the rule matched.
     * @param  array<string, mixed>  $rule  The matched rule.
     * @param  string  $target  The address the rule sends the visitor to, with its query string.
     */
    public function responseFor(Request $request, array $rule, string $target): ?Response
    {
        if (($rule['track_outbound'] ?? false) !== true || ! $request->isMethod('GET')) {
            return null;
        }

        // Only a web address on another site is an outbound click
        if (preg_match('#^https?://#i', $target) !== 1 || ! URL::isExternalToApplication($target)) {
            return null;
        }

        $tagManager = $this->tagManager();

        if ($tagManager === '') {
            return null;
        }

        /** @var view-string $view */
        $view = 'aether-redirects::outbound';

        return response(View::make($view, ['target' => $target, 'tagManager' => $tagManager])->render(), 200, [
            // Each visit has to reach the page to be counted, and the page carries a per-request nonce
            'Cache-Control' => 'no-store, private',
            // Statamic's static cache stores a 200 unless this header is present
            'X-Statamic-Uncacheable' => 'true',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /**
     * The site's tag manager markup, or an empty string when it has none.
     *
     * The view is rendered with Statamic's own data, so it can read the site's global sets.
     */
    private function tagManager(): string
    {
        $view = config('aether-redirects.outbound.tag_manager_view');

        if (! is_string($view) || $view === '') {
            return '';
        }

        // A wrong name must not turn a working redirect into an error page
        if (! View::exists($view)) {
            Log::warning('The view that loads the tag manager on tracked redirects does not exist, so they redirect uncounted.', ['view' => $view]);

            return '';
        }

        // As a statement, because template() has no return type upstream and a chain would be mixed
        $statamicView = app(StatamicView::class);
        $statamicView->template($view);

        return trim($statamicView->render());
    }
}
