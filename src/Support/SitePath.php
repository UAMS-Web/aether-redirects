<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Redirects\Support;

/**
 * Reads redirect paths relative to a site whose URL carries a path prefix
 * (UAMS-Web/aether-redirects#328).
 *
 * A rule is stored on a site and written relative to that site, the way it is on
 * the root site: for a site at `/health/`, a source of `/spine-care` is the page
 * at `/health/spine-care`, and a target of `/spine-care-new` is a page under the
 * same site. The request path and a root-relative target both start at the host
 * root, so this class moves the one into the site and the other under it. A site
 * whose URL has no path is the identity case, so a root site behaves as it did.
 */
final class SitePath
{
    /**
     * The path prefix of a site URL, with no trailing slash.
     *
     * @param  string  $siteUrl  The site's URL: relative (`/health/`) or absolute (`https://example.com/health`).
     * @return string The prefix (`/health`), or an empty string for a site at the host root.
     */
    public static function prefix(string $siteUrl): string
    {
        $path = parse_url($siteUrl, PHP_URL_PATH);

        return \is_string($path) ? rtrim($path, '/') : '';
    }

    /**
     * A request path relative to a site.
     *
     * @param  string  $requestPath  The request path from the host root, such as `/health/spine-care`.
     * @param  string  $siteUrl  The site's URL.
     * @return string|null The site-relative path (`/spine-care`, or `/` for the site's own root), or null when the path is outside the site.
     */
    public static function relative(string $requestPath, string $siteUrl): ?string
    {
        $path = RedirectSource::normalize($requestPath);
        $prefix = self::prefix($siteUrl);

        // A root site has an empty prefix, so the checks below return the path itself
        if ($path === $prefix) {
            return '/';
        }

        // A sibling path that merely begins with the prefix (`/healthy`) is outside the site
        return str_starts_with($path, $prefix.'/') ? substr($path, \strlen($prefix)) : null;
    }

    /**
     * A redirect target placed under a site.
     *
     * A root-relative target (starting with a single `/`) is sent under the site's
     * URL (a root site has no prefix, so it is unchanged); an absolute or
     * protocol-relative target, and anything else, is unchanged.
     *
     * @param  string  $target  The stored target URL.
     * @param  string  $siteUrl  The site's URL.
     * @return string The URL to redirect to.
     */
    public static function target(string $target, string $siteUrl): string
    {
        $prefix = self::prefix($siteUrl);

        if (! str_starts_with($target, '/') || str_starts_with($target, '//')) {
            return $target;
        }

        return $prefix.$target;
    }
}
