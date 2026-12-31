# Change Log

## 2.2.8.1 - 2026-12-31

Third-party services in the privacy policy:

* The three operators behind the map layers of the OpenStreetMap module are named separately: OpenStreetMap Foundation, FOSSGIS e.V., and OpenStreetMap France (#184).
* The operator and the contacted servers are shown where known (#184).
* A new introduction explains that map data is transferred only when a page with a map is opened, and only to the provider of the selected map (#185).
* Embedded maps and links to maps are described separately (#188).
* Enabled place-search modules such as GeoNames and openrouteservice are listed, with the explanation that the web server sends the query (#189).
* Enabled map and place-search modules with an unknown provider are listed by their title. The settings page names them, so that the administrator can add the URL and country (#187, #189).
* The list of services is sorted alphabetically by name.
* A service that is reported by several modules with different IDs or slightly different URLs is listed only once, in the table as well as among the third-country transfers. The data transferred by webtrees itself is stated separately from the use by other modules.
* Esri and ArcGIS are listed as one service, whichever of the two URLs is reported or configured.
* For each service listed by the module itself, the privacy policy states whether the IP address of the visitor or of the web server is transferred (#186).

For module developers:

* The `privacyNotices()` contract accepts the optional fields `operator` and `host` and the group `place-search`; see `docs/privacy-notices-contract.md` (#184, #189).

Release package:

* Reduced the size of the release package from 13 MB to less than 1 MB; the README loads its screenshots from GitHub.

## 2.2.6.13 - 2026-12-31

* Added a public `legalLinks()` method that reports type, translated title and URL of the legal notice and privacy-policy page to other modules and external clients; the contract is documented in `docs/legal-links-contract.md` (#177).
* The page can be opened without a tree in its URL; it then lists the analytics modules, map providers and map links enabled on the website (#177).
* The footer link is also shown on pages without a tree, for example the login page of a website with private trees only (#177).
* Refined Dutch module and control-panel terminology; thanks to TheDutchJewel (#175).
* Consolidated GOV service reports under one name, retaining each module's usage and the CompGen privacy-policy link.
* Corrected the README legal-notice citation and link from § 4 to § 18 MStV (#174).

## 2.2.6.12 - 2026-11-30

* Completed the privacy-notices contract example with personal_data and clarified reporting of optional features.
* Removed release-history sections from the README; changes remain documented in the changelog and release notes.

## 2.2.6.11 - 2026-11-30

Privacy policies now include local personal-data categories reported by enabled
modules. Category consolidation preserves each module’s contribution and keeps
special categories visible when the dedicated subsection is disabled (#169, #170).
Faulty provider metadata or normalization no longer aborts notice collection.
This version also includes a Dutch source-string correction (#167).

## 2.2.6.10 - 2026-09-26

* Added compatibility with webtrees 2.2 and 2.3 (#158, #159), including container-based `UserService` resolution, the 2.3 translation stream API, and removal of the jQuery dependency from the settings page.
* Decoupled the module from the concrete Core `PrivacyPolicy` implementation by using `AbstractModule` and module-owned privacy-policy and footer behavior (#148).
* Removed the obsolete Google Charts privacy-service option and notice when running on webtrees 2.3; the setting remains available for webtrees 2.2 (#155).
* Added administrator-controlled selection of applicable legal jurisdictions, independent of the physical server location (#151).
* Adopted clearer Core-compatible wording for genealogical data sources, GEDCOM exports, retention, breach notifications, and protection of minors (#152).
* Made privacy-notice provider input tolerant of scalar values as well as the documented list format (#150).
* Clarified in the privacy policy how the current registration agreement notice depends on the Core `SHOW_REGISTER_CAUTION` setting; the module does not claim to store an acceptance record (#143).
* Updated Dutch translations; thanks to TheDutchJewel (#154, #157).

## 2.2.6.9 - 2026-07-15

* Consolidated duplicate third-party service reports while retaining every supplying module, its specific usage, data categories, and differing provider details.
* Added stable service identifiers to the privacy-notice contract, with URL-based compatibility matching and a shared Wikimedia Foundation entry for Wikidata, Wikipedia, and Wikimedia Commons.
* Reordered third-party service details into webtrees core services, map providers, external transcription providers, and additional services, followed by third-country transfers.
* Clarified that hh_legal_notice itself may use Gravatar to display an optional representative image.
* Moved the data-export and version-check sections directly before hosting and shortened the version-check explanation.
* Fixed detection of hh-family-trees-list so its configured per-tree research purposes are shown in the module settings.
* Improved the German wording for the webtrees administration menu in the version-check information.

## 2.2.6.8 - 2026-07-14

* Added an optional summary of per-tree research purposes supplied by hh-family-trees-list to the module settings.
* Updated Dutch translations; thanks to TheDutchJewel.

## 2.2.6.7 - 2026-07-10

* Added a privacy-policy section explaining that exported data is no longer protected by the technical protection mechanisms of webtrees.
* Documented GEDCOM exports, reports, and screenshots as ways data can leave webtrees.
* Updated the German translation for the new data-export wording.
