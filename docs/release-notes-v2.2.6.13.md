# Legal Notice and Privacy Policy 2.2.6.13

Apps and other modules can now find the legal notice and privacy policy of a
website. The new public method `legalLinks()` reports the type, translated title
and URL of the page. api4webtrees 1.50.0 and later passes these links on to
clients. Other module authors can use the same contract; see
[docs/legal-links-contract.md](https://github.com/hartenthaler/hh_legal_notice/blob/main/docs/legal-links-contract.md).

The legal notice and privacy policy can now be opened without a family tree. The
footer link therefore also appears on the login page of websites that only have
private trees. Without a tree, the page lists the analytics, map and map-link
services enabled anywhere on the website. Administrators are shown with an e-mail
link if they chose this contact method, and by name only otherwise.

GOV services reported by several modules are now combined under one name, with a
link to the CompGen privacy policy. The Dutch translation has been refined; thanks
to TheDutchJewel.

No new configuration is required. This release was tested with webtrees 2.2.8.

Many thanks to thobgg for implementing `legalLinks()` in
[#178](https://github.com/hartenthaler/hh_legal_notice/pull/178), addressing
[#177](https://github.com/hartenthaler/hh_legal_notice/issues/177).
