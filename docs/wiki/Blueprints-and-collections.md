The add-on serves some blueprints itself and leaves the rest to the site. A global set's blueprint has a fallback hook, which the add-on uses. A collection's entry blueprints are read from an add-on directory only with the `statamic-blueprint-namespace-slash` patch from `uams-web/patches-statamic-cms`, so the add-on serves the `redirect_domains`, `redirect_hosts`, `lookup_lists` and `lookup_options` blueprints to a host that registers the patch, and ships the `tagged_url_requests` blueprint as a reference file to copy.

## Served by the add-on

| Blueprint | Used when |
| --- | --- |
| `globals/redirects` | The site has no `globals/redirects.yaml` of its own. A site that keeps or saves its own copy, as the Control Panel's blueprint editor does, overrides this one. |
| `globals/tagged_url_parameters` | The site has no `globals/tagged_url_parameters.yaml` of its own. |
| `collections/redirect_domains/redirect_domain` | The host has registered the `statamic-blueprint-namespace-slash` patch. |
| `collections/redirect_hosts/redirect_host` | The host has registered the same patch. |
| `collections/lookup_lists/lookup_list` | The host has registered the same patch. |
| `collections/lookup_options/lookup_option` | The host has registered the same patch. |

The `redirects` blueprint's `target_url` field reads the `uamsweb_common` fieldset of `aether-shared`, as the redirect domains blueprint does.

Without the patch a collection lists no blueprints and fails with `Undefined array key 0`. The patch package is a development requirement of the add-on, and `cweagans/composer-patches` applies a patch only from the root package, so the host requires `uams-web/patches-statamic-cms` and registers the patch in its own `patches.json` or `extra.patches`, then runs `composer patches-relock` and `composer patches-repatch`.

## Copied by the site

These files are in [`docs/blueprints/`](https://github.com/UAMS-Web/aether-redirects/tree/main/docs/blueprints) of the repository. Copy the blueprint into the site's blueprint directory, and each `_collection.yaml` file to `content/collections/<handle>.yaml`.

| File | Becomes | Needed for |
| --- | --- | --- |
| `redirect_hosts_collection.yaml` | The settings of the `redirect_hosts` collection | The domain list |
| `tagged_url_requests_collection.yaml` | The settings of the `tagged_url_requests` collection | Tagged-only requests, and the tagged URL choices on a vanity request |
| `tagged_url_request.yaml` | `collections/tagged_url_requests/tagged_url_request` | The same |

The `redirect_domains`, `redirect_hosts`, `lookup_lists` and `lookup_options` collections belong to the site; the add-on serves their blueprints, with the host patch in place. A blueprint in `resources/blueprints/collections/<handle>/` is ignored once the add-on serves the collection. A site that wants its own copy puts it in `resources/blueprints/vendor/collections/<handle>/` with an `order` above the add-on's, because Statamic lists both and keeps the one that sorts last. The request workflow writes its fields to an entry whether or not the blueprint shows them.

## Reference

- [Setting up a site](Setting-up-a-site.md)
- [Setting up redirect domains](Setting-up-redirect-domains.md)
- [Setting up tagged URL lists](Setting-up-tagged-URL-lists.md)
