# Privacy notices supplied by other modules

`hh_legal_notice` can include privacy information supplied by other enabled
webtrees modules. This document describes the current lightweight contract for
module authors.

The contract is read-only. A supplying module reports facts about its own
behavior; `hh_legal_notice` decides how these facts are presented in the
generated privacy policy.

## Why the contract is method-based

A supplying module may be installed and used without `hh_legal_notice`.
Therefore it must not implement an interface that is defined only by
`hh_legal_notice`, as that would create a hard load-time dependency.

For now, a compatible module exposes a public callable method with this
signature:

```php
public function privacyNotices(): array;
```

`hh_legal_notice` discovers enabled modules through webtrees `ModuleService`
and calls the method when `is_callable([$module, 'privacyNotices'])` is true.
A future neutral shared contract is discussed separately in GitHub issue #124.

## Return structure

The method returns an array with any combination of these optional keys:

```php
[
    'third_party_services' => [
        // Service definitions: where data is sent
    ],
    'security_measures' => [
        // Plain-text descriptions: how data is protected
    ],
    'personal_data' => [
        // Data categories: what the module itself stores or processes
    ],
]
```

Unknown top-level keys are currently ignored. Returning an empty array is
valid.

### `third_party_services`

Each entry describes one external service contacted or embedded by the
supplying module:

| Field | Required | Type | Meaning |
| --- | --- | --- | --- |
| `service_id` | no | string | Stable provider identity used to merge reports from several modules, for example `wikimedia-foundation`. |
| `name` | yes | string | Human-readable service or provider name. |
| `url` | yes | string | Canonical service URL. It also identifies duplicate entries. |
| `operator` | no | string or list of strings | Organization that runs the service, for example `OpenStreetMap Foundation`. |
| `host` | no | string or list of strings | Host names contacted, for example `tile.openstreetmap.org`. Use `*` for a variable subdomain. |
| `country` | no | string | Country in which the service is provided, preferably a core-translatable English country name such as `Germany` or `United States`. |
| `privacy_url` | no | string | URL of the provider's privacy information. |
| `description` | no | string | Plain-text explanation of when and why the module uses the service. |
| `data` | no | list of strings | Plain-text categories of data transmitted or processed. |
| `group` | no | string | Presentation hint. Currently `map`, `place-search` (queries sent by the web server), and `transcription` receive specialized presentation; omit it for a general service. |

`name` and `url` must both contain non-whitespace text. Otherwise
`hh_legal_notice` ignores the complete service entry. Empty optional strings and
empty `data` entries are removed or treated as absent.

Services with the same non-empty `service_id` are consolidated. Services with
the same `url` are consolidated if at least one of them has no `service_id`, or
if their names are equal as well. The comparison ignores the scheme, a leading
`www.` and a trailing slash of the URL, and letter case and trademark signs of
the name. Similar names or related domains are not merged heuristically, because
that could combine distinct services accidentally.

A service that `hh_legal_notice` lists itself, for example GitHub or an enabled
webtrees map provider, is also recognised by its name alone. Its name, URL,
privacy URL and group take precedence over those of the report. A placeholder
such as "International" is dropped if an actual country is known.

GOV uses the canonical `service_id` `gov`, name `GOV`, service URL
`https://gov.genealogy.net/` and privacy URL
`https://www.compgen.de/datenschutzerklaerung/`. For that exact service host,
the historical identity `genealogy-net-gov` and URL-only reports are consolidated
with `gov`. Every module's usage and data description is retained. The name
alone is insufficient, and unrelated domains or other explicit service IDs are
not folded into this exception.

Consolidation never discards a later module report. The generated privacy
policy lists every supplying module together with its specific description and
data categories. Distinct descriptions and data categories are retained;
duplicates are removed. Conflicting non-empty names, URLs, operators, hosts,
countries, or privacy URLs are retained as lists. If any reported country is
outside the European Economic Area, the consolidated service is treated
conservatively as a possible third-country transfer.

Esri uses the canonical `service_id` `esri`, name `Esri/ArcGIS` and service URL
`https://www.arcgis.com/`. Reports whose URL belongs to `esri.com`, `arcgis.com`
or `arcgisonline.com` are consolidated with it, unless they use a different
explicit `service_id`.

The Wikimedia family is a deliberate special case. Reports for Wikimedia,
Wikidata, Wikipedia, and Wikimedia Commons are consolidated under
`service_id` `wikimedia-foundation` and the display name `Wikimedia Foundation
(Wikidata and Wikipedia)`. They use the single privacy notice
`https://foundation.wikimedia.org/wiki/Policy:Privacy_policy`.

Enabled map and place-search modules (`ModuleMapProviderInterface`,
`ModuleMapLinkInterface`, `ModuleMapAutocompleteInterface`) that
`hh_legal_notice` does not know are listed by their title, with the hosts of
their tile layers but without URL and country. If such a module reports at least
one third-party service through `privacyNotices()`, it is represented by its own
report instead. That report should therefore cover every service the module uses,
and its `description` should state whether maps are embedded or only linked.

The `country` value is used to determine whether a service may involve a
third-country transfer when EU data-protection law applies. It should describe
the relevant place of service provision, not the language of the provider's
website.

### `security_measures`

Each entry is a non-empty plain-text description of a technical or
organizational measure implemented by the supplying module. Examples include
encrypted credential storage or local caching that reduces external requests.

Do not report aspirations or generic security claims. Report only measures
that the module actually implements.

### `personal_data`

Each entry describes one category of personal data that the supplying module
itself stores or processes on this website, beyond the usual genealogical
records of webtrees. Typical examples are DNA test results, health records, or
other data for which a separate module provides storage or evaluation.

| Field | Required | Type | Meaning |
| --- | --- | --- | --- |
| `category_id` | no | string | Stable category identity used to merge reports from several modules, for example `genetic-data`. |
| `name` | yes | string | Short human-readable name of the data category. |
| `special_category` | no | bool | `true` if the category is a special category of personal data under Article 9 GDPR, such as genetic data, health data, or data revealing ethnic origin or religious beliefs. Default `false`. |
| `description` | no | string | Plain-text explanation of what the module stores or processes and why. |
| `data` | no | list of strings | Plain-text list of the concrete kinds of data stored or processed. |

`name` must contain non-whitespace text. Otherwise `hh_legal_notice` ignores
the complete entry.

Recommended `category_id` values for common cases are `genetic-data`,
`health-data`, `biometric-data`, `ethnic-origin`, `religious-beliefs`, and
`political-opinions`. Entries with the same non-empty `category_id` are
consolidated: every supplying module is listed with its own description and
data, and the consolidated category counts as special if any report marks it
as special. IDs are compared case-insensitively after trimming whitespace;
prefer lowercase ASCII IDs such as those above. Without a `category_id`, entries
of different modules are never merged. Within the same module, entries with the
same name (ignoring case) are consolidated while preserving distinct usages.

Presentation in the generated privacy policy:

- special categories are listed in the section *Special categories of personal
  data*, after the general text about sensitive genealogical data;
- other categories are listed in the section *Categories of data* after the
  general list of data categories;
- if the administrator disabled the section on special categories, special
  categories are listed with the other categories and marked as special.

The legal basis, retention periods, and protection periods after death are
stated by `hh_legal_notice` based on the administrator's settings. Do not
include them in `description`.

Use `personal_data` only for data stored or processed on this website. If the
module sends such data to an external service, also report that service under
`third_party_services`. Measures that specifically protect the reported data,
such as restricted visibility, belong in `security_measures`.
Reporting a category does not itself enforce privacy, access or retention rules
in the supplying module; these remain that module’s responsibility.

## Content rules

The supplying module knows its behavior better than `hh_legal_notice` and is
responsible for reporting it accurately.

- Report a third-party service only when the module can actually use it under
  the current site-wide configuration. If an optional provider is disabled,
  omit it.
- Describe server-side and browser-side transfers accurately. In particular,
  do not claim that a visitor IP address is transferred when only the web
  server contacts the provider. State whose IP address is transferred, for
  example "IP address of the visitor" if the browser contacts the service and
  "IP address of the web server" if webtrees contacts it.
- List concrete categories such as identifiers, search parameters, uploaded
  media, or technical request metadata.
- Do not include credentials, secrets, personal values, or live request data.
- Return plain text, not HTML. `hh_legal_notice` escapes supplied text for
  output.
- Prefer absolute HTTPS URLs for `url` and `privacy_url`.
- Keep notices concise enough for inclusion in a privacy policy.

The current method has no tree or user parameter. Its result is therefore
site-wide. A module should not report tree-specific or user-specific details
unless they are valid as a general description of the module's enabled
behavior.

## Translation

All user-facing descriptions and data categories should be translated by the
supplying module before they are returned. Use that module's normal
internationalization mechanism:

```php
I18N::translate('The module sends the selected record identifier to the external service.');
```

Provider names, trademarks, identifiers, and URLs normally remain untranslated.
For `country`, prefer a country name that webtrees can translate.

## Complete example

### Reporting personal data, external services and protection measures together

The following example reports all three kinds of notice. It assumes that the
reported features are enabled. If a feature is optional, include only its
corresponding entries; disabling an external service must not suppress notices
about personal data that the module still stores locally.

```php
/**
 * Privacy information consumed by hh_legal_notice.
 *
 * @return array{
 *     personal_data:list<array{
 *         category_id?:string,
 *         special_category?:bool,
 *         name:string,
 *         description:string,
 *         data:list<string>
 *     }>,
 *     third_party_services:list<array{
 *         service_id?:string,
 *         name:string,
 *         url:string,
 *         country:string,
 *         privacy_url:string,
 *         description:string,
 *         data:list<string>,
 *         group?:string
 *     }>,
 *     security_measures:list<string>
 * }
 */
public function privacyNotices(): array
{
    return [
        'personal_data' => [
            [
                'category_id'      => 'genetic-data',
                'special_category' => true,
                'name'             => I18N::translate('DNA test results'),
                'description'      => I18N::translate(
                    'The module stores DNA test results and DNA matches in the webtrees database.'
                ),
                'data'             => [
                    I18N::translate('Testing company and type of test.'),
                    I18N::translate('Shared DNA segments and centimorgan values of DNA matches.'),
                ],
            ],
        ],
        'third_party_services' => [
            [
                'service_id' => 'example-authority-service',
                'name'        => 'Example Authority Service',
                'url'         => 'https://example.org/',
                'country'     => 'Germany',
                'privacy_url' => 'https://example.org/privacy',
                'description' => I18N::translate(
                    'The module retrieves a public description when it is not available in the local cache.'
                ),
                'data'        => [
                    I18N::translate('Public record identifier.'),
                    I18N::translate('IP address of the web server and technical request metadata.'),
                ],
            ],
        ],
        'security_measures' => [
            I18N::translate(
                'Responses from the external service are cached locally for 24 hours.'
            ),
        ],
    ];
}
```

## Example: a module that stores DNA data

A module that stores DNA test results locally and contacts no external
service reports only `personal_data`, plus any protection it really
implements:

```php
public function privacyNotices(): array
{
    return [
        'personal_data' => [
            [
                'category_id'      => 'genetic-data',
                'special_category' => true,
                'name'             => I18N::translate('DNA test results'),
                'description'      => I18N::translate(
                    'The module stores DNA test results and DNA matches of individuals in the family tree in the webtrees database.'
                ),
                'data'             => [
                    I18N::translate('Testing company and type of test.'),
                    I18N::translate('Shared DNA segments and centimorgan values of DNA matches.'),
                    I18N::translate('Haplogroups.'),
                ],
            ],
        ],
        'security_measures' => [
            I18N::translate('DNA data is shown only to users with the role of a manager.'),
        ],
    ];
}
```

The descriptions and data kinds are illustrations; report exactly what the
module stores. Because the method has no tree parameter, it is enough to state
that the module can store such data when it is enabled.

## Defensive processing

`hh_legal_notice` treats supplying modules as optional:

- only enabled modules are inspected;
- only callable `privacyNotices()` methods are invoked;
- exceptions and other `Throwable` errors from a provider are caught, including
  failures while reading its metadata or normalizing its reported values;
- non-array return values are ignored;
- malformed service entries are ignored;
- missing top-level lists are treated as empty;
- for backwards compatibility, a scalar `data` string is treated as one data
  category, a scalar `security_measures` string as one measure, and one
  associative `third_party_services` service object as a one-element list;
  the same applies to a single associative `personal_data` entry.

This prevents one incompatible provider from breaking the generated legal
notice. It does not replace testing by the supplying module. Module authors
should still return the documented list forms and verify their notices with all
supported languages and with the relevant sections of `hh_legal_notice`
enabled.

## Compatibility

The current array contract is intentionally small and additive. Supplying
modules should:

- use only documented keys for behavior they rely on;
- tolerate `hh_legal_notice` ignoring unknown optional keys;
- avoid depending on a particular HTML layout or section order;
- keep their module functional when `hh_legal_notice` is absent.

Changes that reinterpret existing fields should be avoided. New optional fields
may be introduced later without invalidating existing suppliers.

## Regression checks

With a separate webtrees checkout and its Composer dependencies installed, run:

```sh
php tests/privacy-notices.php /path/to/webtrees
```

The checks exercise the collector and actual section templates with in-memory
provider fixtures, without using an installed database. They cover consolidation,
module provenance, special-category promotion and fallback, escaping, disabled
providers and provider failures. A full browser check in a running webtrees
installation remains a separate validation step.
