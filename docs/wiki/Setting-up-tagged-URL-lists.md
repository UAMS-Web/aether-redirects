A tagged URL is a destination plus the campaign parameters a report reads. This page sets up the lists a requester chooses them from, and the parameters a tagged URL carries, so that editors add, change and retire entries in the Control Panel and no code changes. The add-on ships the mechanism and no data: its repository is public and the lists are the site's own content.

It assumes the add-on is installed (see [Installation (README)](https://github.com/UAMS-Web/aether-redirects#installation)).

## What the site creates

| What | Handle | Where it comes from |
| --- | --- | --- |
| A collection of lookup lists | `lookup_lists` | Created by the site; the add-on serves its blueprint, with the host patch in place |
| A collection of lookup options | `lookup_options` | Created by the site; the add-on serves its blueprint, with the host patch in place |
| A global set of parameters | `tagged_url_parameters` | Created by the site; the add-on serves its blueprint |
| A collection of tagged-only requests | `tagged_url_requests` | Created by the site; fields from [`tagged_url_request.yaml`](https://github.com/UAMS-Web/aether-redirects/blob/main/docs/blueprints/tagged_url_request.yaml) |

The handles are fixed: the add-on reads the data by them (`TaggedUrlLookup` and `TaggedUrlRequestStore` name them).

## 1. Create the two lookup collections

1. In the Control Panel, create the collections `lookup_lists` and `lookup_options`.
2. Leave the blueprints to the add-on, which serves both of these collections' entry blueprints when the host patch is in place (see [Blueprints and collections](Blueprints-and-collections.md)). A copy under `resources/blueprints/collections/<handle>/` is ignored.

A **list** has a title and, optionally, member lists and excluded values. An **option** belongs to one list and has:

| Field | Effect |
| --- | --- |
| Label (`title`) | The text a requester sees. |
| Value (`value`) | The text put in the tagged URL when the option is chosen. |
| List (`list`) | The one list the option belongs to. |
| A downstream list for each step | The list the next steps offer once this option is chosen: `source`, `source_platform`, `medium`, `creative_format`, `specifications`, `placement`, `term` and `content`. |
| Active (`active`) | Off retires the option. It is no longer offered, and a URL already issued with it is unchanged. |
| Order (`order`) | Position within its list, lowest first. Ties keep their stored order. |

Retire an option instead of deleting it. A request that was saved with a retired option still takes the option's value when it is approved.

## 2. Create the parameters global

Create the global set `tagged_url_parameters`. The add-on serves its blueprint, so nothing is copied, and a site that keeps its own blueprint under that handle wins. The values are read from the default site.

| Field | Effect |
| --- | --- |
| `channel_list` | The list of marketing channels a request starts from. |
| `fallback_<step>` | The generic list of a step, used when no choice made so far names a list for it. One field for each of the eight steps. |
| `parameters` | The parameters a tagged URL carries, one set each, in the order they appear in the URL. |

### The cascade

A requester starts with a channel. Each later step offers one list, chosen like this:

1. The deepest choice made so far that names a list for the step wins. A choice names a list through its downstream list field for that step.
2. A shallower choice that names a list is the fallback when no deeper choice does.
3. A choice made from a list parameter, such as a campaign or an organizational unit, names a list the same way. It ranks below the channel and every step choice, and the parameter that comes first in `parameters` outranks a later one.
4. A step no choice names offers its generic list (`fallback_<step>`).
5. A step with no generic list either offers nothing.

The steps are asked in this order: `source`, `source_platform`, `medium`, `creative_format`, `specifications`, `placement`, `term`, `content`. The channel option names the source list through its `source` field, so the source step works like every later one. A step no enabled parameter reads is not asked.

### Member lists

A list can include other lists. A composed list offers its own options first and then each member list's options in member order. An option whose value is already present is skipped, so a composed list shows no repeats. A member that leads back to a list already being read is not read again.

A composed list can leave options out with **Excluded values**: option values it does not offer from its own options or its members', at any depth. The options stay available in their own lists and in any other list that includes them. A list with no excluded values offers what it always did.

### The parameter list

`parameters` is one list of sets, and a URL carries them in the list's order: dragging a set moves its parameter. A set that is switched off is left out of every new URL. There are nine standard sets, one for each Google Analytics campaign parameter, and a **Custom parameter** set for the site's own.

Saving is refused when a standard parameter has more than one set, or when a custom set's `name` is the name of a standard set or of another custom set in the list. A set that is switched off counts.

### Standard parameters

The Google Analytics campaign parameters ([URL builders: Collect campaign data with custom URLs](https://support.google.com/analytics/answer/10917952)) are built in, and a set's type is the parameter's name. Their sources are fixed in code, except that the campaign can be chosen from a list. Google asks for `utm_source`, `utm_medium` and `utm_campaign` on every tagged URL.

| Parameter | Value comes from |
| --- | --- |
| `utm_source` | The source step. |
| `utm_source_platform`, `utm_medium`, `utm_creative_format`, `utm_term`, `utm_content` | The step of the same name. |
| `utm_marketing_tactic`, `utm_id` | The request field of the same name. |
| `utm_campaign` | The request field of the same name, or the option chosen from a lookup list. |

The `utm_campaign` set has two fields. `source_type` is **A typed request field** (the default) or **A lookup list**, and `list` names the list. A campaign chosen from a list can name the lists later steps offer, as any [list parameter's choice](#the-cascade) does.

Google notes that `utm_creative_format` and `utm_marketing_tactic` are not currently reported in Google Analytics.

### Custom parameters

Each **Custom parameter** set is one parameter. It can be added, renamed, moved, switched off or removed without a code change.

| Field | Effect |
| --- | --- |
| `name` | The name in the URL: letters, numbers and underscores. A set with any other name is ignored. |
| `source_type` | Where the value comes from: a request field, a lookup list, a fixed value, or a cascade step. A set with none counts as a lookup list. |
| `request_field`, `list`, `fixed_value`, `cascade_step` | The source that matches the type. A set with no source for its type is ignored. |
| `input_type` | Shown for a request field: **Text** (the default) or **Date**. With **Date** the request form shows a date picker, the URL carries the day as `YYYY-MM-DD`, and anything else is refused. A handle that any set asks for as a date is a date for every set that reads it. |

A set whose source is a cascade step carries the option chosen at that step, so `utm_placement` reads the `placement` step. The requester is asked for the step, and the parameter is left off a URL when the step has no answer.

## Parameters the system fills on a vanity request

Two request field handles are filled by the add-on when a vanity URL is requested with tagged URL choices, and the requester is never asked for them. A request that types one is refused.

| Handle | Value |
| --- | --- |
| `vanity_url` | The vanity domain and back-half, lowercased and percent-encoded, such as `uams.info%2Fflu`. Blank on a main-site request. Left off when the suppress option is on and the parameter's name starts with `utm_`. |
| `qr_code` | `false` on the vanity redirect, on a main-site request and on any redirect without a QR code; `true` on its `-QR` redirect. |

Add a parameter whose `source_type` is `request_field` and whose `request_field` is one of these handles, such as `utm_vanity` and `utm_qr`, to put the values on the URL. The vanity redirect and its `-QR` redirect are each issued their own URL when an approver approves the request, and a later change to a list or a parameter leaves both as issued.

## How the URL is built

- Parameters are added in the order of the `parameters` list, each name and value percent-encoded, so a value with a space or an `&` still yields a valid URL.
- A parameter with no value is left out.
- A parameter the destination already carries is replaced, not repeated, and the destination's fragment stays at the end.
- A free-text custom value typed beside a list choice is appended to the list's value with `_`, and the joined result is lowercased. With no custom value the list's value is used as it stands. With no option chosen, the custom value is used on its own, trimmed and lowercased, and it narrows nothing: later steps offer what they offer when that step has no choice.
- A request's suppress flag leaves every `utm_*` parameter out and keeps the others.

## A worked example

The lists:

| List | Option (value) | Names |
| --- | --- | --- |
| Channels | Social (`social`) | `social-sources` as its source list |
| Social sources | Facebook (`Facebook`) | `facebook-media` as its medium list |
| Facebook media | Paid social (`paid_social`) | |
| Generic media (the `medium` generic list) | Other (`other`) | |

`parameters` holds a `utm_source`, a `utm_medium` and a `utm_campaign` set, in that order. A request for `https://www.uams.edu/clinics/flu` chooses Social, then Facebook with the custom value `Spring Push`, then Paid social, and gives `utm_campaign` as `flu-2026`. The source step offered Social sources because the channel named it. The medium step offered Facebook media because Facebook, the deepest choice, named it; had Facebook named none, the generic list would have been offered. The URL is:

```text
https://www.uams.edu/clinics/flu?utm_source=facebook_spring%20push&utm_medium=paid_social&utm_campaign=flu-2026
```

The unit test `tests/Unit/Support/TaggedUrlWikiExampleTest.php` builds this example and fails if the page and the code disagree.

## Who can edit what

The lists, the options and the parameters are ordinary Statamic collections and a global set, so the native permissions apply: whoever may edit those entries and that global may add, change and retire them. The add-on adds no permission for the lists. Defining a list-manager role is the site's content repository's job.

## Requests that use the lists

A request for a tagged URL alone is saved as an entry of `tagged_url_requests`, and a vanity request carries the same choices on a site that has lookup data and that collection. The request stores the channel, the option chosen at each step, the options chosen from other lists, the typed custom values and the request field values, as ids and text only. Approval composes the URL from them and stores it, so a later change to a list or a parameter does not change a URL already issued. A choice the cascade does not offer, or an unread list or value, is refused when the request is submitted. [Requesting a tagged URL](Requesting-a-tagged-URL.md) walks through the request.

## Reading the cascade from a page

Since v0.5.0, a signed-in user who may request a tagged URL can read the cascade as JSON, which the request form uses to narrow each list as choices are made. The route is `marketing-redirects.tagged-url.cascade`, and its query and answer are in [Control Panel routes](Control-Panel-routes.md#the-cascade-endpoint).
