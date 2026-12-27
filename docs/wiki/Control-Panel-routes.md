The marketing-redirect workflow adds one Tools navigation entry with two screens beneath it, and a set of Control Panel routes. Every route sits under `<cp>/redirects/marketing` and is named `marketing-redirects.<name>`, so `cp_route('marketing-redirects.review')` builds a link.

## Navigation

| Item | Route | Shown to |
| --- | --- | --- |
| Marketing Redirects, with the number waiting for an approver when it is above zero | `marketing-redirects.index` | A user who sees either child below |
| Request a Redirect (child) | `marketing-redirects.create` | A user who holds any request permission or *Create short links* |
| Review Redirects (child) | `marketing-redirects.review` | A user who holds *Approve marketing redirects* |

The Marketing Redirects entry opens a landing page with a card for each screen the user may open. A user who may open neither screen sees no entry, and the landing page answers `403`.

The number adds the pending rules of the `redirects` global set, of `redirect_domains`, and of `tagged_url_requests`.

## Routes

| Method and path | Name | What it does |
| --- | --- | --- |
| `GET overview` | `index` | The landing page: a card for each screen the user may open. |
| `GET /` | `create` | The request screen. |
| `POST /` | `store` | Validates and saves a request as pending, or a short link to a trusted host as approved. |
| `POST short-code` | `short-code` | Draws a short-link code for the screen. |
| `GET review` | `review` | The review queue. |
| `POST {redirect}/approve` | `approve` | Approves a pending request. |
| `POST {redirect}/reject` | `reject` | Rejects a pending request; a `reason` is required. |
| `GET {redirect}/qr` | `qr` | The QR code screen of a vanity redirect. |
| `POST {redirect}/qr` | `qr.generate` | Makes the QR code files, or makes them again in place. |
| `GET {redirect}/qr/{format}` | `qr.download` | Downloads one file: `svg`, `png`, `pdf` or `eps`. |
| `GET tagged-url/cascade` | `tagged-url.cascade` | The options each cascade step offers, as JSON. |

Each route checks the permission in [Permissions](Permissions.md). Without it, a JSON request is answered `403`. In a browser, the review queue sends the user back to the page they came from, or to another Control Panel page. `{redirect}` is the id of the request: an entry id for a domain rule or a tagged-only request, and the id of the row in the `redirects` global set for a main-site rule. The QR routes take the id of the vanity redirect, an entry of `redirect_domains` that has a QR redirect; any other id answers `404`.

## The cascade endpoint

```text
GET <cp>/redirects/marketing/tagged-url/cascade?channel=<option id>&steps[source]=<option id>
```

The query takes `channel`, `steps[<step>]` and `lists[<list id>]`, each an option id. The answer holds `channel` (the channel options), `steps` (each step an enabled parameter reads, with its options), `lists` (each list-sourced parameter, its list and options), `fields` (the request field handles the parameters read) and `date_fields` (those of them filled with a date). An option is its `id` and `label`. A step no enabled parameter reads is left out, an id that no longer exists is ignored, and a site with no lookup data gets an empty answer with a `200`. The request form calls it to narrow each list as choices are made.

## Reference

- [Permissions](Permissions.md)
- [Setting up tagged URL lists](Setting-up-tagged-URL-lists.md)
