# Legal links supplied to other modules and external clients

Other modules and external clients (apps, desktop programs, a module with its own
footer) want to link the legal notice, the privacy policy and similar pages of a
webtrees website – without knowing which module provides them. This document
describes the lightweight contract for that. `hh_legal_notice` is the first
module to offer it.

The contract is read-only. A providing module reports where its legal pages
are; the consumer decides where and how the links are shown.

## Why the contract is method-based

A providing module may be installed without `hh_legal_notice`, and a consumer
may run on a website that has no providing module at all. Therefore neither
side implements an interface defined by another custom module, as that would
create a hard load-time dependency. A proposal for an interface in the webtrees
core is discussed in `fisharebest/webtrees#5520`; the long-term shared contract
is the subject of GitHub issue #124.

A providing module exposes a public callable method with this signature:

```php
/**
 * Links to the legal pages provided by this module.
 *
 * @return list<array{types:list<string>,title:string,url:string}>
 */
public function legalLinks(): array;
```

## Return structure

The method returns a list with one entry per page:

```php
[
    [
        'types' => ['imprint', 'privacy'],
        'title' => 'Legal Notice and Privacy Policy',
        'url'   => 'https://example.org/index.php?route=%2Fmodule%2F_hh_legal_notice_%2FPage',
    ],
]
```

| Field | Required | Type | Meaning |
| --- | --- | --- | --- |
| `types` | yes | list of strings | What the page covers: `imprint` (legal notice), `privacy` (privacy policy), `terms` (terms of use). One page can cover several. |
| `title` | yes | string | Link text as plain text, translated into the current language. |
| `url` | yes | string | Absolute `http(s)` URL of the page. |

## Rules for providing modules

- The method is public, has no required parameters and no side effects.
- It reports only pages that are set up and can be opened without signing in.
- The links are valid for the whole website. The URL works without a tree.
- If there is nothing to link, the result is an empty list.
- The method does not require `hh_legal_notice` to be installed.

## Rules for consuming modules and applications

- Find the enabled modules through webtrees `ModuleService::all()` and check
  each with `is_callable([$module, 'legalLinks'])`.
- Catch exceptions per module and skip invalid entries one by one, so that one
  faulty provider does not hide the links of the others.
- Several providers are allowed. Show all valid links.
- Ignore unknown fields. Show an entry with unknown `types` by its title.
- Escape `title` on output.

## Example: a consumer

```php
$links = [];

foreach ($module_service->all() as $module) {
    if (!is_callable([$module, 'legalLinks'])) {
        continue;
    }

    try {
        $entries = $module->legalLinks();
    } catch (Throwable) {
        continue;
    }

    foreach (is_array($entries) ? $entries : [] as $entry) {
        if (
            is_array($entry)
            && is_array($entry['types'] ?? null) && $entry['types'] !== []
            && is_string($entry['title'] ?? null) && trim($entry['title']) !== ''
            && is_string($entry['url'] ?? null) && preg_match('~^https?://~i', $entry['url']) === 1
        ) {
            $links[] = ['types' => $entry['types'], 'title' => $entry['title'], 'url' => $entry['url']];
        }
    }
}
```

## What hh_legal_notice reports

`hh_legal_notice` reports its one page:

- `types` always contains `imprint`, and additionally `privacy` when the chapter
  “Data protection” is enabled.
- `title` is the text of the footer link, from the same source: “Legal Notice”,
  or “Legal Notice and Privacy Policy” with the chapter enabled.
- `url` is the address of the page without a tree.

Opened without a tree, the page names the analytics modules, map providers and
map links that are enabled on the website – not only those available in one
tree – so that the privacy policy for the whole website stays complete. Tree
contacts belong to a tree and are therefore not listed there. The contact link
of webtrees (contact form or internal message) needs a tree as well; without
one, an administrator who chose e-mail as contact method is linked by e-mail and
any other administrator is shown by name.

## Consumers

- `api4webtrees` (from API level 70) collects the links of all providing
  modules in the field `legalLinks` of its public route `Info`, together with
  addresses entered by the administrator and the privacy policy of the webtrees
  core, and so hands them to the apps that use it.

## Compatibility

The contract is additive. New optional fields and new values of `types` may be
added; consumers ignore what they do not know. Existing fields keep their
meaning.
