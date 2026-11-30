# Legal Notice and Privacy Policy 2.2.6.11

The privacy policy can now include categories of personal data stored or processed
locally by other enabled modules, such as DNA test results. Providers can report
these through the optional `personal_data` key in `privacyNotices()`.

Reports with the same category ID are consolidated while retaining each module’s
name, description and data kinds. Special categories appear in their dedicated
subsection. If that subsection is disabled, the entries remain visible in the
general data-category list and are explicitly marked as special.

Errors in a provider’s metadata or while normalizing its reported values no
longer prevent the privacy policy from being generated.

No new configuration is required to receive reports from compatible modules.
The module continues to target webtrees 2.2 and 2.3.

Implemented in [#170](https://github.com/hartenthaler/hh_legal_notice/pull/170),
addressing [#169](https://github.com/hartenthaler/hh_legal_notice/issues/169).
