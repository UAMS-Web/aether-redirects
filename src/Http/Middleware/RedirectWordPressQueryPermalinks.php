<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Redirects\Http\Middleware;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use UAMSWeb\Aether\Redirects\Exceptions\SiteHttpException;
use UAMSWeb\Aether\Redirects\Services\MarketingRedirectStore;
use UAMSWeb\Aether\Redirects\Support\RedirectSource;
use UAMSWeb\Aether\Redirects\Support\RedirectStatus;
use UAMSWeb\Aether\Redirects\Support\ValidityWindow;

/**
 * Serves the redirects of WordPress's ugly permalinks, `?p=` and `?page_id=`
 * (UAMS-Web/aether-redirects#308).
 *
 * The 404 handling cannot serve these: a rule is matched there against the request
 * path, and the path of `/?p=123` is the site root, which renders the home page with
 * a `200`. So this middleware runs ahead of the response, at the front of the
 * `statamic.web` group.
 *
 * WordPress resolves `?p=` and `?page_id=` alike, its post ids being unique across
 * post types, so both are looked up under one source,
 * {@see RedirectSource::wordPressPermalink()}. The rule is an ordinary row of the
 * `redirects` global set, so an editor can change its target or disable it, and the same
 * `enabled`, validity-window and approval gates apply.
 *
 * The global set is read only for a request that carries a numeric id parameter.
 *
 * The target is taken from the row as stored: a redirect may send a visitor to
 * another site, and the store is the trust boundary.
 */
class RedirectWordPressQueryPermalinks
{
    /**
     * @param  MarketingRedirectStore  $store  Reads the stored redirect rules.
     */
    public function __construct(private readonly MarketingRedirectStore $store) {}

    /**
     * Answer a WordPress ugly permalink with its rule, or pass the request on.
     *
     * @param  Request  $request  The incoming request.
     * @param  Closure(Request): Response  $next  The rest of the pipeline.
     * @return Response The redirect, or the pipeline's response.
     *
     * @throws SiteHttpException For a rule that answers `403`, `410` or `451`.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Leave any other request untouched, without reading the rules
        $postId = $this->wordPressPostId($request);

        if ($postId === null) {
            return $next($request);
        }

        // Pass on an id with no servable rule. A null row carries no response and no
        // target, so the code below passes it on as well
        $row = $this->servableRow(RedirectSource::wordPressPermalink($postId));

        // @pest-mutate-ignore:RemoveEarlyReturn
        if ($row === null) {
            return $next($request);
        }

        $response = $this->responseCode($row['response'] ?? null);

        // A targetless response renders the site's error page with the rule's message,
        // the same set `NotFoundRedirectResolver` renders on a 404
        if (\in_array($response, ['403', '410', '451'], true)) {
            throw new SiteHttpException((int) $response, $this->stringValue($row['message'] ?? null) ?? '');
        }

        // A move with nowhere to go is not servable
        $target = $this->stringValue($row['target_url'] ?? null);

        if ($target === null) {
            return $next($request);
        }

        return redirect()->to($target, $this->redirectStatus($response));
    }

    /**
     * The WordPress post id this request is an ugly permalink for.
     *
     * @param  Request  $request  The incoming request.
     * @return int|null The positive id, or null when the request is not an ugly permalink.
     */
    private function wordPressPostId(Request $request): ?int
    {
        // Only a read can be a permalink; a POST carrying `p` is something else
        if (! $request->isMethodSafe()) {
            return null;
        }

        foreach (['p', 'page_id'] as $parameter) {
            $value = $request->query($parameter);

            // An array, a slug, a signed or padded value and `0` are not post ids
            if (! \is_string($value) || ! ctype_digit($value)) {
                continue;
            }

            $id = (int) $value;

            if ($id > 0) {
                return $id;
            }
        }

        return null;
    }

    /**
     * The first rule stored for a source that is allowed to serve.
     *
     * Reads the default site's list, so a rule another site's localization holds for
     * an ugly permalink is not consulted.
     *
     * @param  string  $source  The source to match exactly.
     * @return array<string, mixed>|null The rule, or null when none serves.
     */
    private function servableRow(string $source): ?array
    {
        foreach ($this->store->all() as $row) {
            if (($row['source'] ?? null) !== $source) {
                continue;
            }

            if (! ($row['enabled'] ?? true)) {
                continue;
            }

            if (! ValidityWindow::fromRow($row)->contains(CarbonImmutable::now())) {
                continue;
            }

            if (! RedirectStatus::fromRow($row)->servesTraffic()) {
                continue;
            }

            return $row;
        }

        return null;
    }

    /**
     * A row's stored response as a string. The editor stores a string, and a
     * hand-edited row can hold an integer.
     *
     * @param  mixed  $value  The row's `response` value.
     * @return string The response code, or `301` when the row carries none.
     */
    private function responseCode(mixed $value): string
    {
        if (\is_int($value)) {
            return (string) $value;
        }

        return $this->stringValue($value) ?? '301';
    }

    /**
     * The status a redirect is sent with.
     *
     * @param  string  $response  The row's response code.
     * @return int `302`, `303`, `307` or `308` when the row names it, and `301` otherwise.
     */
    private function redirectStatus(string $response): int
    {
        return \in_array($response, ['302', '303', '307', '308'], true)
            ? (int) $response
            : 301;
    }

    /**
     * A row value as a trimmed, non-empty string.
     *
     * @param  mixed  $value  The row value.
     * @return string|null The trimmed string, or null when it is empty or not a string.
     */
    private function stringValue(mixed $value): ?string
    {
        if (! \is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
