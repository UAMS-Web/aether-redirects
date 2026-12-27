A redirect rule is one row of the `redirects` global set, or one entry of the `redirect_domains` collection. This page lists the fields, the order rules are tried in, what a matched rule does, and the Antlers tag that reads them. For steps, see [Writing redirect rules](Writing-redirect-rules.md).

## Fields

| Field | Values | Default | Effect |
| --- | --- | --- | --- |
| `enabled` | on, off | on | Off means the rule is ignored. |
| `source` | a path such as `/old-url`, a path ending in `*`, or a regular expression | none | What the request path is compared with. |
| `use_regex` | on, off | off | Reads `source` as a regular expression and turns the `*` wildcard off. |
| `target_type` | `entry`, `url` | `entry` in the global set, `url` on a domain | Whether the target is a Statamic entry or a typed URL. |
| `target_entry` | an entry | none | The destination when `target_type` is `entry`. |
| `target_url` | a URL or path | none | The destination when `target_type` is `url`. A `*` at its end takes the rest of the path from a wildcard source. A `$1` takes a capture from a regular-expression source. |
| `target_query_string` | a query string | none | Added to the destination. |
| `track_outbound` | on, off | off | **Not in v0.14.0; it arrives in the next release.** Counts the click in the site's analytics before the visitor leaves. See [Counting clicks to another site](#counting-clicks-to-another-site). |
| `response` | `301`, `302`, `303`, `304`, `307`, `308`, `403`, `404`, `410`, `451` | `301` | The status. |
| `order` | an integer | `30` | Lower runs first. Equal values keep their stored order in the global set, and go by title on a domain. |
| `message` | text | none | Shown with a `403`, `410` or `451`. A 404 page can read it through the tag. |
| `valid_from`, `valid_until` | dates | none | The first and last day the rule serves, both inclusive. |
| `status` | `pending`, `approved`, `rejected` | approved when absent | Only an approved rule serves. The request workflow sets it. |

A rule on a domain adds `host` (a domain record) and `whole_domain`. Its form offers only the statuses `301`, `302`, `303`, `307` and `308`, and has no `message` field. The request workflow also writes `requester`, `notes`, `creative_services`, `job_number`, `submitted_by`, `reviewed_by`, `rejection_reason`, `generated_back_half`, `qr_role`, `qr_files` and `tagged_choices`.

## How a rule is chosen

1. Rules are sorted by `order`.
2. Rules that are off, outside their dates or not approved are skipped.
3. Exact sources are tried first, in order. A source is compared with the request path after trimming surrounding slashes, ignoring case. A source that contains a `?` is compared with the path and query together, so `/offer?src=mail` matches only that query.
4. Then pattern sources are tried in order: regular expressions, and sources ending in `*`. A wildcard source matches its base and everything below it.
5. The first match wins.

The query string of the request is added to the destination, after the rule's own `target_query_string`, unless the source itself named a query. A regular-expression rule always forwards it.

A regular expression is held to a pattern of 1024 bytes, a request path of 4096 bytes, and bounded backtracking. A source without delimiters is wrapped with a delimiter it does not use and the `i` modifier. A pattern that cannot compile is skipped.

On a site with several languages, the rules of the default site are merged beneath the current site's: a source on the current site wins, and the default site fills the rest.

## What a matched rule does

Applied to a request that is about to render a `404`:

| Status | Result |
| --- | --- |
| `403`, `410`, `451` | That status, rendered with the site's `errors/<code>` view, its layout and the rule's message. |
| `404` | Nothing: the site's 404 page renders. |
| `302`, `303`, `307`, `308` | A redirect with that status. |
| any other (`301`, `304`) | A `301` redirect. |

A rule with no target, or an entry target that is unpublished or has no URL, does nothing. On a redirect domain the same statuses apply with a bare, plain-text body, and a request no rule answers gets a bare `404`.

## Counting clicks to another site

**Not in v0.14.0.** This section describes a feature that arrives in the next release.

A redirect has no page, so analytics never see it. A rule with **Count this click** (`track_outbound`) on answers with a short page instead of the redirect. The page loads the site's tag manager, pushes one event to `dataLayer`, and replaces itself with the target when the tag manager reports the event sent, or after 1.5 seconds without an answer. The Back button skips the page. A visitor without JavaScript moves on at once and is not counted.

| `dataLayer` key | Value |
| --- | --- |
| `event` | `outbound_redirect` |
| `outbound_url` | The target, without its query string. |
| `outbound_host` | The target's host. |
| `redirect_source` | The path the visitor asked for. |

The site sets `outbound.tag_manager_view` (see [Configuration](Configuration.md)), and its tag manager container needs a trigger on `outbound_redirect` that sends the event to analytics, following the container's own consent settings.

**The page runs the site's whole container, so other tags can fire on it too.** Set exceptions for this page, whose title is `Redirecting`, on:

- tags that run on every page. A page view tag would count this page as a page of the site, with the address the visitor asked for and its query string.
- tags that track links to other sites. If the visitor clicks **Continue**, one could send the full target, with the query string the event leaves out.

The rule redirects as usual, with its own status, when the target is on this site or is not a web address, when the request is not a `GET`, and when the site has no tag manager. The page answers `200` and is neither cached nor indexed, so leave the field off for a page that moved for good. It has no effect on a redirect domain or on a `?p=` link.

To change the page, copy `resources/views/outbound.blade.php` from the add-on to `resources/views/vendor/aether-redirects/outbound.blade.php` and edit the copy.

## WordPress `?p=` and `?page_id=` links

WordPress addressed a post as `/?p=123` or a page as `/?page_id=123`. The path of such a link is the site root, so it renders the home page rather than a `404`, and the add-on answers it before the page is served.

A rule with the source `/?p=123` answers both `?p=123` and `?page_id=123`, on any path. A rule whose source is written with `page_id` is not looked up this way. The add-on registers this itself, so a site has nothing to add.

- Only a read, such as a `GET` or `HEAD` request (not a `POST`), with a positive whole number as the id is looked up. Any other request passes through, as does one with no rule.
- The rule must be on, inside its dates and approved.
- The source must match exactly, and only the default site's rules are read.
- `403`, `410` and `451` render the site's error page with the rule's message. `302`, `303`, `307` and `308` redirect with that status, and any other response redirects with `301`.
- The destination is `target_url`. An entry target and `target_query_string` are not applied, and the request's query string is not forwarded.

## The `find_redirect_rule` tag

```antlers
{{ find_redirect_rule handle="redirects" in="default" }}
    {{ target_url }}
{{ /find_redirect_rule }}
```

The tag returns the rule that matches the current request, or nothing. Both parameters are optional.

| Parameter | Default | Effect |
| --- | --- | --- |
| `handle` | `redirects` | The handle of the global set that holds the rules. |
| `in` | the current site | The site whose rules are read. |

The result is the matched rule, so it holds the stored fields, including `source`, `target_type`, `target_entry`, `target_url`, `target_query_string`, `response`, `order`, `message`, `notes`, `use_regex`, `enabled`, `type` and `id`. Its `target_url` already has a wildcard remainder or a capture filled in, and its `target_query_string` already includes the query of the request, unless the source itself named a query. The tag and the add-on's own 404 handling use the same engine, so they cannot disagree.

## Reference

- [Writing redirect rules](Writing-redirect-rules.md)
- [Publishing the edge manifest](Publishing-the-edge-manifest.md)
