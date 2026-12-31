<?php
/*
 * webtrees - Legal Notice
 * custom footer with a link to a page of information containing "Legal Notice / Privacy Policy"
 * (in German: "Impressum / Datenschutzerklärung")
 *
 * based on custom footer module of Josef Prause for Czech locale environment, see
 * https://github.com/jpretired/jp-privacy-policy
 *
 * Partly inspired by mp, see:
 * https://www.webtrees.net/index.php/en/forum/help-for-2-0/35233-how-to-edit-the-privacy-policy-and-the-footer#82090
 *
 * Later adopted the MikeT's way of contact the administrator, see:
 * https://www.webtrees.net/index.php/en/forum/help-for-2-0/35233-how-to-edit-the-privacy-policy-and-the-footer#84085
 *
 * Diskussionen mit Peter Schulz und Burkhard Spiegel (inkl Antworten der Datenschutzbeauftragten, Link zur ct)
 *
 * Diskussionen mit Lars van Ravenzwaaij
 *
 * webtrees: online genealogy / web based family history software
 * Copyright (C) 2023 Hermann Hartenthaler. All rights reserved.
 * Copyright (C) 2023 webtrees development team.
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * footer with a link to a "Legal Notice" page
 */

declare(strict_types=1);

namespace Hartenthaler\Webtrees\Module\LegalNotice;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Module\ModuleCustomTrait;
use Fisharebest\Webtrees\Module\ModuleFooterInterface;
use Fisharebest\Webtrees\Module\ModuleFooterTrait;
use Fisharebest\Webtrees\Module\ModuleAnalyticsInterface;
use Fisharebest\Webtrees\Module\ModuleConfigInterface;
use Fisharebest\Webtrees\Module\ModuleConfigTrait;
use Fisharebest\Webtrees\Module\ModuleInterface;
use Fisharebest\Webtrees\Module\ModuleMapAutocompleteInterface;
use Fisharebest\Webtrees\Module\ModuleMapLinkInterface;
use Fisharebest\Webtrees\Module\ModuleMapProviderInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Site;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Fisharebest\Webtrees\View;
use Fisharebest\Webtrees\Webtrees;
use Hartenthaler\Webtrees\Module\LegalNotice\Internationalization\MoreI18N;
use Illuminate\Database\Capsule\Manager as DB;
use Illuminate\Support\Collection;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

use function class_exists;
use function constant;
use function count;
use function date;
use function defined;
use function filter_var;
use function floor;
use function is_array;
use function is_callable;
use function in_array;
use function max;
use function method_exists;
use function preg_match;
use function preg_replace;
use function preg_split;
use function strnatcasecmp;
use function time;
use function trim;
use function usort;
use function file_exists;
use function assert;
use function array_map;
use function array_values;
use function fclose;
use function fopen;
use function view;

class LegalNoticeFooterModule extends AbstractModule
                              implements ModuleCustomInterface, ModuleFooterInterface, ModuleConfigInterface {
    use ModuleCustomTrait;
    use ModuleFooterTrait;
    use ModuleConfigTrait;

    /**
     * list of const for module administration
     */
    public const CUSTOM_TITLE       = 'Legal Notice and Privacy Policy';
    public const CUSTOM_MODULE      = 'hh_legal_notice';
    public const CUSTOM_AUTHOR      = 'Hermann Hartenthaler';
    public const GITHUB_USER        = 'hartenthaler';
    public const CUSTOM_WEBSITE     = 'https://github.com/' . self::GITHUB_USER . '/' . self::CUSTOM_MODULE . '/';
    public const CUSTOM_VERSION     = '2.2.6.13';
    public const CUSTOM_LAST        = 'https://raw.githubusercontent.com/' . self::GITHUB_USER . '/' .
                                            self::CUSTOM_MODULE . '/main/latest-version.txt';
    public const CUSTOM_RELEASE_DATE = '2026-12-31';

    private const PRIVACY_POLICY_DATE_SOURCE_RELEASE = 'release';
    private const PRIVACY_POLICY_DATE_SOURCE_MANUAL = 'manual';
    private const PRIVACY_POLICY_DATE_SOURCE_CURRENT = 'current';

    private const RESEARCH_SECTION_FAMILY = 'ResearchFamily';
    private const RESEARCH_SECTION_ONS = 'ResearchOns';
    private const RESEARCH_SECTION_PLACE = 'ResearchPlace';
    private const RESEARCH_SECTION_FARM = 'ResearchFarm';
    private const RESEARCH_SECTION_TOPIC = 'ResearchTopic';
    private const RESEARCH_SECTION_MIGRATION = 'ResearchMigration';
    private const RESEARCH_SECTION_COMMUNITY = 'ResearchCommunity';
    private const RESEARCH_SECTION_TEST = 'ResearchTest';

    /** @var array{third_party_services:list<array<string,mixed>>,security_measures:list<string>,personal_data:list<array<string,mixed>>}|null */
    private ?array $modulePrivacyNoticesCache = null;

    // old module name
    public const OLD_MODULE_NAME_FOR_PREFERENCES = 'hh_imprint';

    // Google Charts is loaded by webtrees statistics pages when these charts are viewed.
    private const GOOGLE_CHARTS_SERVICE = [
        'name' => 'Google Charts',
        'url' => 'https://www.gstatic.com/charts/loader.js',
        'country' => 'United States',
        'privacy_url' => 'https://developers.google.com/chart/interactive/docs/security_privacy',
        'data' => [
            'IP address of the visitor',
            'Browser request metadata',
            'Chart data shown on statistics pages',
        ],
    ];

    private const GRAVATAR_SERVICE = [
        'name' => 'Gravatar',
        'url' => 'https://gravatar.com/',
        'country' => 'United States',
        'privacy_url' => 'https://automattic.com/privacy/',
        'data' => [
            'IP address of the visitor',
            'Browser request metadata',
            'E-mail address hash',
        ],
    ];

    private const WEBTREES_VERSION_CHECK_SERVICE = [
        'name' => 'webtrees update server',
        'url' => 'https://dev.webtrees.net/build/latest-version.txt',
        'country' => 'Ireland',
        'privacy_url' => 'https://webtrees.net/user/privacy/',
        'description' => 'webtrees may contact the webtrees update server to check whether a newer webtrees version is available.',
        'data' => [
            'IP address of the web server',
            'Technical request metadata',
            'Installed webtrees version',
            'PHP version',
            'Site identifier',
            'Database driver',
        ],
    ];

    private const GITHUB_VERSION_CHECK_SERVICE = [
        'name' => 'GitHub',
        'url' => 'https://github.com/',
        'country' => 'United States',
        'privacy_url' => 'https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement',
        'description' => 'webtrees may contact GitHub to check whether a newer version of a custom module is available.',
        'data' => [
            'IP address of the web server',
            'Technical request metadata',
        ],
    ];

    private const UNKNOWN_SERVICE_PREFIX = 'module:';

    private const MAP_USAGE_EMBEDDED = 'embedded';
    private const MAP_USAGE_LINKED = 'linked';

    // Data transferred when a visitor clicks a map link.
    private const MAP_LINK_DATA = [
        'IP address of the visitor',
        'Coordinates of the selected place',
    ];

    private const OPENSTREETMAP_SERVICE = [
        'name' => 'OpenStreetMap',
        'url' => 'https://www.openstreetmap.org/',
        'operator' => 'OpenStreetMap Foundation',
        'country' => 'United Kingdom',
        'privacy_url' => 'https://osmfoundation.org/wiki/Privacy_Policy',
        'group' => 'map',
        'data' => [
            'IP address of the visitor',
            'Location data shown on maps',
            'Map display settings',
        ],
    ];

    private const OPENSTREETMAP_GERMANY_SERVICE = [
        'name' => 'OpenStreetMap Deutschland',
        'url' => 'https://www.openstreetmap.de/',
        'operator' => 'FOSSGIS e.V.',
        'country' => 'Germany',
        'privacy_url' => 'https://www.fossgis.de/datenschutzerkl%C3%A4rung/',
        'group' => 'map',
        'data' => [
            'IP address of the visitor',
            'Location data shown on maps',
            'Map display settings',
        ],
    ];

    private const OPENSTREETMAP_FRANCE_SERVICE = [
        'name' => 'OpenStreetMap France',
        'url' => 'https://www.openstreetmap.fr/',
        'operator' => 'OpenStreetMap France',
        'country' => 'France',
        'info_url' => 'https://www.openstreetmap.fr/mentions-legales/',
        'group' => 'map',
        'data' => [
            'IP address of the visitor',
            'Location data shown on maps',
            'Map display settings',
        ],
    ];

    /**
     * Known map services. A module whose map layers are served by several
     * operators has a list of services; "host" assigns the tile servers to them.
     */
    private const MAP_SERVICES_BY_MODULE = [
        'bing-maps' => [
            'name' => 'Bing™ maps',
            'url' => 'https://www.bing.com/maps',
            'country' => 'United States',
            'privacy_url' => 'https://privacy.microsoft.com/privacystatement',
            'group' => 'map',
            'data' => [
                'IP address of the visitor',
                'Location data shown on maps',
                'Map display settings',
            ],
        ],
        'map-link-bing' => [
            'name' => 'Bing™ maps',
            'url' => 'https://www.bing.com/maps',
            'country' => 'United States',
            'privacy_url' => 'https://privacy.microsoft.com/privacystatement',
            'group' => 'map',
            'data' => [
                'IP address of the visitor',
                'Location data shown on maps',
                'Map display settings',
            ],
        ],
        'esri-maps' => [
            'name' => 'Esri/ArcGIS',
            'url' => 'https://www.arcgis.com/',
            'country' => 'United States',
            'privacy_url' => 'https://www.esri.com/en-us/privacy/privacy-statements/privacy-statement',
            'group' => 'map',
            'data' => [
                'IP address of the visitor',
                'Location data shown on maps',
                'Map display settings',
            ],
        ],
        'google-maps' => [
            'name' => 'Google™ maps',
            'url' => 'https://www.google.com/maps',
            'country' => 'United States',
            'privacy_url' => 'https://policies.google.com/privacy',
            'group' => 'map',
            'data' => [
                'IP address of the visitor',
                'Location data shown on maps',
                'Map display settings',
            ],
        ],
        'map-link-google' => [
            'name' => 'Google™ maps',
            'url' => 'https://www.google.com/maps',
            'country' => 'United States',
            'privacy_url' => 'https://policies.google.com/privacy',
            'group' => 'map',
            'data' => [
                'IP address of the visitor',
                'Location data shown on maps',
                'Map display settings',
            ],
        ],
        'here-maps' => [
            'name' => 'Here maps',
            'url' => 'https://www.here.com/',
            'country' => 'Netherlands',
            'privacy_url' => 'https://legal.here.com/privacy/policy',
            'group' => 'map',
            'data' => [
                'IP address of the visitor',
                'Location data shown on maps',
                'Map display settings',
            ],
        ],
        'mapbox' => [
            'name' => 'Mapbox',
            'url' => 'https://www.mapbox.com/',
            'country' => 'United States',
            'privacy_url' => 'https://www.mapbox.com/legal/privacy',
            'group' => 'map',
            'data' => [
                'IP address of the visitor',
                'Location data shown on maps',
                'Map display settings',
            ],
        ],
        'openstreetmap' => [
            ['host' => 'tile.openstreetmap.org'] + self::OPENSTREETMAP_SERVICE,
            ['host' => 'tile.openstreetmap.de'] + self::OPENSTREETMAP_GERMANY_SERVICE,
            ['host' => 'tile.openstreetmap.fr'] + self::OPENSTREETMAP_FRANCE_SERVICE,
        ],
        'map-link-openstreetmap' => self::OPENSTREETMAP_SERVICE,
        '_webtrees-lantmateriet_' => [
            'name' => 'Lantmäteriet',
            'url' => 'https://www.lantmateriet.se/',
            'country' => 'Sweden',
            'privacy_url' => 'https://www.lantmateriet.se/en/about-lantmateriet/processing-of-personal-data-at-lantmateriet/',
            'group' => 'map',
            'data' => [
                'IP address of the visitor',
                'Location data shown on maps',
                'Map display settings',
            ],
        ],
    ];

    private const PLACE_SEARCH_DATA = [
        'IP address of the web server',
        'Search text entered for a place',
        'Access identifier of this website',
    ];

    private const PLACE_SEARCH_SERVICES_BY_MODULE = [
        'geonames' => [
            'name' => 'GeoNames',
            'url' => 'https://www.geonames.org/',
            'operator' => 'Unxos GmbH',
            'host' => 'secure.geonames.org',
            'country' => 'Switzerland',
            'info_url' => 'https://www.geonames.org/export#terms',
            'group' => 'place-search',
            'data' => self::PLACE_SEARCH_DATA,
        ],
        'openrouteservice' => [
            'name' => 'openrouteservice',
            'url' => 'https://openrouteservice.org/',
            'operator' => 'HeiGIT gGmbH',
            'host' => 'api.openrouteservice.org',
            'country' => 'Germany',
            'privacy_url' => 'https://heigit.org/privacy-policy/',
            'group' => 'place-search',
            'data' => self::PLACE_SEARCH_DATA,
        ],
    ];

    private const TRACKING_SERVICES_BY_MODULE = [
        'google-analytics' => [
            'name' => 'Google™ Analytics',
            'url' => 'https://www.google.com/analytics',
            'country' => 'United States',
        ],
        'google-webmaster-tools' => [
            'name' => 'Google™ Search Console',
            'url' => 'https://search.google.com/search-console',
            'country' => 'United States',
        ],
        'bing-webmaster-tools' => [
            'name' => 'Bing™ Webmaster Tools',
            'url' => 'https://www.bing.com/webmasters',
            'country' => 'United States',
            'type' => 'webmaster-tool',
        ],
        'matomo-analytics' => [
            'name' => 'Matomo™ Analytics',
            'url' => 'https://matomo.org',
            'country' => 'local',
        ],
        'statcounter' => [
            'name' => 'Statcounter™',
            'url' => 'https://statcounter.com',
            'country' => 'United States',
        ],
    ];

    private const LEGAL_JURISDICTION_MODE_AUTOMATIC = 'automatic';
    private const LEGAL_JURISDICTION_MODE_MANUAL = 'manual';

    private const LEGAL_JURISDICTION_EU_EEA = 'eu-eea';
    private const LEGAL_JURISDICTION_GERMANY = 'germany';
    private const LEGAL_JURISDICTION_AUSTRIA = 'austria';
    private const LEGAL_JURISDICTION_SWITZERLAND = 'switzerland';

    private const LEGAL_JURISDICTIONS = [
        self::LEGAL_JURISDICTION_EU_EEA,
        self::LEGAL_JURISDICTION_GERMANY,
        self::LEGAL_JURISDICTION_AUSTRIA,
        self::LEGAL_JURISDICTION_SWITZERLAND,
    ];

    private const LEGAL_REFERENCES = [
        'germany' => [
            'ddg' => [
                'abbreviation' => 'DDG',
                'title' => 'Digitale-Dienste-Gesetz',
            ],
            'mstv' => [
                'abbreviation' => 'MStV',
                'title' => 'Medienstaatsvertrag',
            ],
            'bdsg' => [
                'abbreviation' => 'BDSG',
                'title' => 'Bundesdatenschutzgesetz',
            ],
            'tdddg' => [
                'abbreviation' => 'TDDDG',
                'title' => 'Telekommunikation-Digitale-Dienste-Datenschutz-Gesetz',
            ],
        ],
        'austria' => [
            'ecg' => [
                'abbreviation' => 'ECG',
                'title' => 'E-Commerce-Gesetz',
            ],
        ],
        'switzerland' => [
            'uwg' => [
                'abbreviation' => 'UWG',
                'title' => 'Bundesgesetz gegen den unlauteren Wettbewerb',
            ],
        ],
    ];

    private const EU_GDPR_COUNTRIES = [
        'austria',
        'belgium',
        'bulgaria',
        'croatia',
        'cyprus',
        'czech republic',
        'czechia',
        'denmark',
        'estonia',
        'finland',
        'france',
        'germany',
        'greece',
        'hungary',
        'iceland',
        'ireland',
        'italy',
        'latvia',
        'liechtenstein',
        'lithuania',
        'luxembourg',
        'malta',
        'netherlands',
        'norway',
        'poland',
        'portugal',
        'romania',
        'slovakia',
        'slovenia',
        'spain',
        'sweden',
    ];

    /** @var ModuleService */
    private ModuleService $moduleService;

    /** @var UserService */
    private UserService $userService;

    /**
     * constructor
     */
    public function __construct() {
        // Resolve services through the core container.  The module owns its
        // privacy-policy implementation and therefore does not depend on the
        // constructor or private implementation details of PrivacyPolicy.
        $this->moduleService = Registry::container()->get(ModuleService::class);
        $this->userService   = Registry::container()->get(UserService::class);
    }

    /**
     * How should this module be identified in the control panel, etc.?
     *
     * @return string
     */
    public function title(): string
    {
        return /* I18N: Name of this module */ I18N::translate(self::CUSTOM_TITLE);
    }

    /**
     * A sentence describing what this module does. Used in the list of all installed modules.
     *
     * @return string
     */
    public function description(): string
    {
        return /* I18N: Description of this module */ I18N::translate('Legal notice as a footer element for this site.');
    }

    /**
     * The person or organisation who created this module.
     *
     * {@inheritDoc}
     * @see ModuleCustomInterface::customModuleAuthorName()
     */
    public function customModuleAuthorName(): string
    {
        return self::CUSTOM_AUTHOR;
    }

    /**
     * The version of this module.
     *
     * {@inheritDoc}
     * @see ModuleCustomInterface::customModuleVersion()
     *
     * This module uses a system where the version number is equal to the latest stable version of webtrees.
     * Interim versions get an extra sub number.
     *
     * The dev version is always one step above the latest stable version of this module.
     * The subsequent stable version depends on the version number of the latest stable version of webtrees
     *
     */
    public function customModuleVersion(): string
    {
        return self::CUSTOM_VERSION;
    }

    /**
     * A URL that will provide the latest version of this module.
     *
     * @return string
     */
    public function customModuleLatestVersionUrl(): string
    {
        return self::CUSTOM_LAST;
    }

    /**
     * Where to get support for this module?
     *
     * @return string
     */
    public function customModuleSupportUrl(): string
    {
        return self::CUSTOM_WEBSITE;
    }

    /**
     * Where does this module store its resources?
     *
     * @return string
     */
    public function resourcesFolder(): string
    {
        return __DIR__ . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR;
    }

    /**
     * {@inheritDoc}
     *
     * @param string $language
     *
     * @return array
     *
     * @see \Fisharebest\Webtrees\Module\ModuleCustomInterface::customTranslations()
     */
    public function customTranslations(string $language): array
    {
        $lang_dir = $this->resourcesFolder() . 'lang' . DIRECTORY_SEPARATOR;
        $file = $lang_dir . $language . '.mo';

        if (!file_exists($file)) {
            return [];
        }

        // webtrees 2.3 moved the parser to its own namespace and exposes
        // stream-based factory methods. webtrees 2.2 still uses the
        // localization package and a filename constructor.
        if (class_exists('Fisharebest\\Webtrees\\I18N\\Translation')) {
            $stream = fopen($file, 'rb');
            if ($stream === false) {
                return [];
            }

            try {
                return \Fisharebest\Webtrees\I18N\Translation::fromMoStream($stream)->toArray();
            } finally {
                fclose($stream);
            }
        }

        if (class_exists('Fisharebest\\Localization\\Translation')) {
            return (new \Fisharebest\Localization\Translation($file))->asArray();
        }

        return [];
    }

    /**
     * Bootstrap the module
     *
     * Here is also a good place to register any views (templates) used by the module.
     * This command allows the module to use: view($this->name() . '::', 'fish')
     * to access the file ./resources/views/fish.phtml
     */
    public function boot(): void
    {
        // Register a namespace for our views.
        View::registerNamespace($this->name(), strtr($this->resourcesFolder() . 'views' . DIRECTORY_SEPARATOR, DIRECTORY_SEPARATOR, '/'));
    }

    /**
     * generate list of preferences (control panel options)
     * there are more options like order of chapters or options to show or not to show a chapter
     *
     * @return array<int,string>
     */
    private function listOfPreferences(): array
    {
        $preferences = [
            'showCopyRight',
            'copyRightStartYear',
            'copyRightName',
            'responsibleFirst',
            'responsibleSurname',
            'responsibleSex',
            'showGravatar',
            'showEditorialResp',
            'organization',
            'additionalAddress',
            'street',
            'city',
            'phone',
            'fax',
            'email',
            'simpleEmail',
            'vatNumberLabel',
            'vatNumber',
            'showTreeContacts',
            'showAdministrators',
            'dpoNamed',
            'dpoName',
            'dpoCompany',
            'dpoAddress',
            'dpoEmail',
            'researchFamily',
            'researchOns',
            'researchPlace',
            'researchFarm',
            'researchTopic',
            'researchMigration',
            'researchCommunity',
            'registeredUsersAreRelatives',
            'inactiveUserYears',
            'sensitiveDataYears',
            'minorProtectionAge',
            'supervisoryAuthorityName',
            'supervisoryAuthorityUrl',
            'legalJurisdictionMode',
            'hostingCountry',
            'hostingCompanyName',
            'hostingCompanyUrl',
            'hostingPrivacyNotice',
            'orderProcessing',
            'hostingStartDate',
            'hostingEndDate',
            'privacyPolicyDateSource',
            'privacyPolicyManualDate',
            'additionalThirdPartyServices',
        ];

        if ($this->supportsLegacyGoogleCharts()) {
            $preferences[] = 'showGoogleCharts';
        }

        return $preferences;
    }

    /**
     * Open control panel page with options
     *
     * @param ServerRequestInterface $request
     * @return ResponseInterface
     */
    public function getAdminAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->layout = 'layouts/administration';
        return $this->viewResponse($this->name() . '::' . 'settings', $this->getInitializedOptions($request));
    }

    /**
     * @param ServerRequestInterface $request
     *
     * @return array
     */
    private function getInitializedOptions(ServerRequestInterface $request): array
    {
        $response = [];

        $response['title'] = $this->moduleTitle();
        $response['description'] = $this->description();
        $response['chapters'] = $this->getChapters($request);
        $response['dataProtectionSectionKeys'] = LegalNoticeSupport::listDataProtectionSectionKeys();
        $response['registeredUserNames'] = $this->registeredUserNames();
        $response['inactiveUserAccountSummaries'] = $this->inactiveUserAccountSummaries();
        $response['researchTypePrompts'] = $this->researchTypePrompts();
        $response['researchTypeDetailPreferences'] = $this->researchTypeDetailPreferences();
        $response['researchPurposeTreeSummaries'] = $this->researchPurposeTreeSummaries();
        $response['incompleteServices'] = $this->incompleteServiceNames();

        $preferences = $this->listOfPreferences();
        foreach ($preferences as $preference) {
            $response[$preference] = $this->getPreference($preference);
        }
        $this->checkOptions($request, $response);

        $response['availableLegalJurisdictions'] = $this->legalJurisdictionLabels();
        $response['inferredLegalJurisdictions'] = $this->inferredLegalJurisdictions();
        $response['selectedLegalJurisdictions'] = $this->legalJurisdictionsForSettings();

        return $response;
    }

    /**
     * check options and set default e.g. if the module is called the first time
     *
     * @param ServerRequestInterface $request
     * @param array $response
     */
    private function checkOptions(ServerRequestInterface $request, array & $response): void
    {
        // check if this module is called the first time; then transfer the preferences from the former module hh_imprint
        $this->checkModuleVersionUpdate();
        $this->syncResponsiblePersonPreferences($response);
        $this->initializeResponsiblePersonFromFirstAdministrator($response);

        if ($response['responsibleSex'] == '') {
            $response['responsibleSex'] = 'U';
        }

        if ($this->supportsLegacyGoogleCharts() && $response['showGoogleCharts'] === '') {
            $response['showGoogleCharts'] = '1';
        }

        if ($response['dpoNamed'] === '') {
            $response['dpoNamed'] = '0';
        }

        if ($response['privacyPolicyDateSource'] === '') {
            $response['privacyPolicyDateSource'] = self::PRIVACY_POLICY_DATE_SOURCE_RELEASE;
        }

        if ($response['legalJurisdictionMode'] === '') {
            $response['legalJurisdictionMode'] = self::LEGAL_JURISDICTION_MODE_AUTOMATIC;
        }

        $response['hostingStartDate'] = $this->normalizedAgreementDate($response['hostingStartDate']);
        $response['hostingEndDate'] = $this->normalizedAgreementDate($response['hostingEndDate']);

        if ($response['inactiveUserYears'] === '') {
            $response['inactiveUserYears'] = '0';
        }

        if ($response['sensitiveDataYears'] === '') {
            $response['sensitiveDataYears'] = '10';
        }

        if ($response['minorProtectionAge'] === '') {
            $response['minorProtectionAge'] = '0';
        }

    }

    /**
     * Sync values that may have been migrated after the initial preference read.
     *
     * @param array<string,string> $response
     */
    private function syncResponsiblePersonPreferences(array &$response): void
    {
        foreach (['responsibleFirst', 'responsibleSurname', 'responsibleSex', 'email'] as $preference) {
            $response[$preference] = $this->getPreference($preference, $response[$preference] ?? '');
        }
    }

    /**
     * Initialize the responsible person from the first administrator only when no responsible person exists yet.
     *
     * @param array<string,string> $response
     */
    private function initializeResponsiblePersonFromFirstAdministrator(array &$response): void
    {
        if (!$this->responsiblePersonSettingsAreEmpty($response)) {
            return;
        }

        $administrator = $this->userService->administrators()->first();

        if (!$administrator instanceof UserInterface) {
            return;
        }

        $nameParts = $this->splitResponsiblePersonName($administrator->realName());

        if ($nameParts === null) {
            return;
        }

        $response['responsibleFirst'] = $nameParts['first'];
        $response['responsibleSurname'] = $nameParts['surname'];

        if (($response['email'] ?? '') === '') {
            $response['email'] = $administrator->email();
        }
    }

    /**
     * @param array<string,string> $response
     */
    private function responsiblePersonSettingsAreEmpty(array $response): bool
    {
        return ($response['responsibleFirst'] ?? '') === ''
            && ($response['responsibleSurname'] ?? '') === '';
    }

    /**
     * Split a real name into first name(s) and surname.
     *
     * @return array{first:string,surname:string}|null
     */
    private function splitResponsiblePersonName(string $realName): ?array
    {
        $name = trim($realName);

        if ($name === '') {
            return null;
        }

        $parts = array_values(preg_split('/\s+/', $name) ?: []);

        if (count($parts) < 2) {
            return [
                'first' => '',
                'surname' => $name,
            ];
        }

        $surname = array_pop($parts);

        return [
            'first' => trim(implode(' ', $parts)),
            'surname' => $surname,
        ];
    }

    /**
     * Check if module is started the first time and then start update activities
     *
     * @return void
     */
    public function checkModuleVersionUpdate(): void
    {
        // if started for the very first time, try to migrate preferences of former module
        if ($this->getPreference('versionImprintLegalNotice', '') === '') {
            $this->migratePreferencesFromFormerModule();
            $this->setPreference('versionImprintLegalNotice', self::CUSTOM_VERSION);
        }
    }

    /**
     * Migration from former module hh_imprint to current module hh_legal_notice
     * Transfer the user preferences for all settings if the new module is called the first time
     *
     * @return void
     */
    public function migratePreferencesFromFormerModule(): void {

        $updated_settings = false;

        // set new values for preferences based on old values
        $preferences = $this->listOfPreferences();
        foreach($preferences as $preference) {
            $setting_value = $this->getPreferenceForModule(self::OLD_MODULE_NAME_FOR_PREFERENCES, $preference, '');

            if ($setting_value !== '') {
                $this->setPreference($preference, $setting_value);
                $updated_settings = true;
            }
        }

        // set new value for order of chapters based on old values
        $setting_value = $this->getPreferenceForModule(self::OLD_MODULE_NAME_FOR_PREFERENCES, 'order', '');
        if ($setting_value !== '') {
            $this->setPreference('order', $setting_value);
            $updated_settings = true;
        }

        $chapterKeys = LegalNoticeSupport::listChapterKeys();
        foreach ($chapterKeys as $chapterKey) {
            $this->setPreference('status-' . $chapterKey, '0');
            $setting_value = $this->getPreferenceForModule(self::OLD_MODULE_NAME_FOR_PREFERENCES, 'status-' . $chapterKey, '');
            if ($setting_value !== '') {
                $this->setPreference('status-' . $chapterKey, $setting_value);
                $updated_settings = true;
            }
        }

        // inform user
        if ($updated_settings) {
            //Show flash message for update of preferences
            $message = I18N::translate('The preferences for the custom module "%s" were imported from the earlier custom module "%s".',
                                    $this->title(), self::OLD_MODULE_NAME_FOR_PREFERENCES);
            FlashMessages::addMessage($message, 'success');
        }
    }

    /**
     * Get a module setting for a module. Return a default if the setting is not set.
     *
     * @param string $module_name (without '_' at the beginning and end of the name)
     * @param string $setting_name name of setting
     * @param string $default default value
     *
     * @return string
     */
    final public function getPreferenceForModule(string $module_name, string $setting_name, string $default = ''): string
    {
        //Code from: webtrees AbstractModule->getPreference
        return DB::table('module_setting')
            ->where('module_name', '=', '_' . $module_name . '_')
            ->where('setting_name', '=', $setting_name)
            ->value('setting_value') ?? $default;
    }

    /**
     * Save the user preferences in the database
     *
     * @param ServerRequestInterface $request
     * @return ResponseInterface
     */
    public function postAdminAction(ServerRequestInterface $request): ResponseInterface
    {
        if (Validator::parsedBody($request)->string('save') === '1') {
            $this->postAdminActionSave($request);
            FlashMessages::addMessage(MoreI18N::xlate('The preferences for the module “%s” have been updated.',
                $this->title()), 'success');
        }
        return redirect($this->getConfigLink());
    }

    /**
     * Save the user preferences for all parameters
     *
     * @param ServerRequestInterface $request
     */
    private function postAdminActionSave(ServerRequestInterface $request)
    {
        $body = Validator::parsedBody($request);
        $preferences = $this->listOfPreferences();
        $validatedPreferences = [];

        foreach ($preferences as $preference) {
            $validatedPreferences[$preference] = $this->validatedPreference($preference, $body->string($preference, ''));
        }

        if (
            $validatedPreferences['hostingStartDate'] !== ''
            && $validatedPreferences['hostingEndDate'] !== ''
            && $validatedPreferences['hostingStartDate'] >= $validatedPreferences['hostingEndDate']
        ) {
            $validatedPreferences['hostingEndDate'] = '';
            FlashMessages::addMessage(I18N::translate('Invalid date in setting “%s”. The first date must be before the last date. The last date was ignored.', 'hostingEndDate'), 'warning');
        }

        foreach ($validatedPreferences as $preference => $value) {
            $this->setPreference($preference, $value);
        }

        if ($validatedPreferences['legalJurisdictionMode'] === self::LEGAL_JURISDICTION_MODE_MANUAL) {
            $this->setPreference(
                'legalJurisdictions',
                implode(',', $this->validatedLegalJurisdictions($body->array('legalJurisdictions')))
            );
        }

        $this->postAdminActionChapter($request);
    }

    private function validatedPreference(string $preference, string $value): string
    {
        $value = trim($value);

        return match ($preference) {
            'showCopyRight',
            'showGravatar',
            'showEditorialResp',
            'simpleEmail',
            'showTreeContacts',
            'showAdministrators',
            'orderProcessing',
            'registeredUsersAreRelatives',
            'dpoNamed',
            'showGoogleCharts' => $value === '1' ? '1' : '0',

            'responsibleSex' => in_array($value, ['M', 'F', 'X', 'U'], true) ? $value : 'U',

            'inactiveUserYears' => in_array($value, ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '10'], true) ? $value : '0',
            'sensitiveDataYears' => $this->validatedSensitiveDataYears($value),
            'minorProtectionAge' => $this->validatedMinorProtectionAge($value),

            'copyRightStartYear' => $this->validatedYear($value),

            'privacyPolicyDateSource' => in_array($value, [
                self::PRIVACY_POLICY_DATE_SOURCE_RELEASE,
                self::PRIVACY_POLICY_DATE_SOURCE_MANUAL,
                self::PRIVACY_POLICY_DATE_SOURCE_CURRENT,
            ], true) ? $value : self::PRIVACY_POLICY_DATE_SOURCE_RELEASE,

            'privacyPolicyManualDate' => $this->validatedIsoDate($value, $preference),

            'legalJurisdictionMode' => in_array($value, [
                self::LEGAL_JURISDICTION_MODE_AUTOMATIC,
                self::LEGAL_JURISDICTION_MODE_MANUAL,
            ], true) ? $value : self::LEGAL_JURISDICTION_MODE_AUTOMATIC,

            'hostingStartDate',
            'hostingEndDate' => $this->validatedAgreementDate($value, $preference),

            'email',
            'dpoEmail' => $this->validatedEmail($value),

            'hostingCompanyUrl',
            'hostingPrivacyNotice' => $this->validatedUrl($value, $preference),
            'supervisoryAuthorityUrl' => $this->validatedUrl($value, $preference),

            'additionalThirdPartyServices' => $this->validatedThirdPartyServices($value),

            'hostingCountry' => $this->normalizeHostingCountry($value),

            default => $value,
        };
    }

    /**
     * @return array<string,string>
     */
    private function researchTypePrompts(): array
    {
        return [
            self::RESEARCH_SECTION_FAMILY => I18N::translate('Names, e.g. "Smith, Miller"'),
            self::RESEARCH_SECTION_ONS => I18N::translate('Name(s), e.g. "Smith"'),
            self::RESEARCH_SECTION_PLACE => I18N::translate('Place(s) or region, e.g. "Bautzen, Löbau"'),
            self::RESEARCH_SECTION_FARM => I18N::translate('Region or farm type, e.g. "Black Forest farms, Wolfach district"'),
            self::RESEARCH_SECTION_TOPIC => I18N::translate('Topic, e.g. "Students of the Bautzen grammar school 1600-1900"'),
            self::RESEARCH_SECTION_MIGRATION => I18N::translate('Origin or destination, e.g. "Emigrants from Vogtland to Pennsylvania"'),
            self::RESEARCH_SECTION_COMMUNITY => I18N::translate('Group, e.g. "Huguenots in Brandenburg"'),
        ];
    }

    /**
     * @return array<string,string>
     */
    private function researchTypeDetailPreferences(): array
    {
        return [
            self::RESEARCH_SECTION_FAMILY => 'researchFamily',
            self::RESEARCH_SECTION_ONS => 'researchOns',
            self::RESEARCH_SECTION_PLACE => 'researchPlace',
            self::RESEARCH_SECTION_FARM => 'researchFarm',
            self::RESEARCH_SECTION_TOPIC => 'researchTopic',
            self::RESEARCH_SECTION_MIGRATION => 'researchMigration',
            self::RESEARCH_SECTION_COMMUNITY => 'researchCommunity',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function researchPurposeDescriptions(): array
    {
        $descriptions = [];

        foreach ([
            self::RESEARCH_SECTION_FAMILY,
            self::RESEARCH_SECTION_ONS,
            self::RESEARCH_SECTION_PLACE,
            self::RESEARCH_SECTION_FARM,
            self::RESEARCH_SECTION_TOPIC,
            self::RESEARCH_SECTION_MIGRATION,
            self::RESEARCH_SECTION_COMMUNITY,
            self::RESEARCH_SECTION_TEST,
        ] as $researchSectionKey) {
            $descriptions[$researchSectionKey] = $this->researchPurposeDescription($researchSectionKey);
        }

        return $descriptions;
    }

    private function researchPurposeDescription(string $researchSectionKey): string
    {
        $details = $this->researchTypeDetails($researchSectionKey);
        $description = match ($researchSectionKey) {
            self::RESEARCH_SECTION_ONS => I18N::translate('This website deals with the systematic research of all persons who bear or have borne particular family names, regardless of geographical or family boundaries.'),
            self::RESEARCH_SECTION_PLACE => I18N::translate('This website deals with the research of all families and persons who lived in a particular place or region, regardless of their family names.'),
            self::RESEARCH_SECTION_FARM => I18N::translate('This website deals with the research of farmsteads and their residents in a particular region, including the succession of farm owners and tenants over generations.'),
            self::RESEARCH_SECTION_TOPIC => I18N::translate('This website deals with the research of persons connected by a common historical characteristic, such as membership of an institution, a profession, or a historical event.'),
            self::RESEARCH_SECTION_MIGRATION => I18N::translate('This website deals with the research of persons and families who emigrated from or immigrated to a particular area of origin or destination.'),
            self::RESEARCH_SECTION_COMMUNITY => I18N::translate('This website deals with the research of members of a particular community, religious community, or social group.'),
            self::RESEARCH_SECTION_TEST => I18N::translate('This website is used to test webtrees functions or contains genealogical test data for other purposes.'),
            default => I18N::translate('This website deals with family history research into my own family and relatives by marriage.'),
        };

        return $details === ''
            ? $description
            : $description . ' ' . I18N::translate('The research focus is: %s', e($details)) . '.';
    }

    private function researchTypeDetails(string $researchSectionKey): string
    {
        $preference = $this->researchTypeDetailPreferences()[$researchSectionKey] ?? '';

        return $preference === '' ? '' : $this->getPreference($preference, '');
    }

    /**
     * Summarize the per-tree purposes supplied by the optional
     * hh-family-trees-list module.
     *
     * @return list<array{count:int,purpose:string,trees:list<string>}>
     */
    private function researchPurposeTreeSummaries(): array
    {
        $familyTreesListModule = $this->familyTreesListModule();

        if ($familyTreesListModule === null || !is_callable([$familyTreesListModule, 'researchPurpose'])) {
            return [];
        }

        $summariesByPurpose = [];
        $treeService = Registry::container()->get(TreeService::class);

        foreach ($treeService->all() as $tree) {
            try {
                $purpose = trim((string) $familyTreesListModule->researchPurpose($tree));
            } catch (Throwable) {
                continue;
            }

            if ($purpose === '') {
                continue;
            }

            if (!isset($summariesByPurpose[$purpose])) {
                $summariesByPurpose[$purpose] = [
                    'count' => 0,
                    'purpose' => $purpose,
                    'trees' => [],
                ];
            }

            $summariesByPurpose[$purpose]['count']++;
            $summariesByPurpose[$purpose]['trees'][] = $tree->title();
        }

        $summaries = array_values($summariesByPurpose);

        foreach ($summaries as &$summary) {
            usort($summary['trees'], static fn (string $left, string $right): int => strnatcasecmp($left, $right));
        }
        unset($summary);

        usort($summaries, static function (array $left, array $right): int {
            return $right['count'] <=> $left['count']
                ?: strnatcasecmp($left['purpose'], $right['purpose']);
        });

        return $summaries;
    }

    /**
     * Find hh-family-trees-list by its stable public module identifier instead
     * of the installation-folder-derived internal webtrees module name.
     */
    private function familyTreesListModule(bool $includeDisabled = false): ModuleCustomInterface|null
    {
        $module = $this->moduleService->all($includeDisabled)->first(static function (object $candidate): bool {
            $moduleIdentifier = $candidate::class . '::CUSTOM_MODULE';

            return is_callable([$candidate, 'researchPurpose'])
                && defined($moduleIdentifier)
                && constant($moduleIdentifier) === 'hh-family-trees-list';
        });

        return $module instanceof ModuleCustomInterface ? $module : null;
    }

    private function normalizeHostingCountry(string $country): string
    {
        $country = $this->canonicalCountryToken($country);

        return match ($country) {
            'germany' => 'Germany',
            'austria' => 'Austria',
            'switzerland' => 'Switzerland',
            'usa', 'u.s.a.', 'us' => 'USA',
            'united states', 'united states of america' => 'United States',
            default => ucfirst($country),
        };
    }

    private function normalizeCountryToken(string $country): string
    {
        $country = trim((string) preg_replace('/\s+/', ' ', $country));

        return function_exists('mb_strtolower')
            ? mb_strtolower($country, 'UTF-8')
            : strtolower(strtr($country, ['Ä' => 'ä', 'Ö' => 'ö', 'Ü' => 'ü']));
    }

    private function canonicalCountryToken(string $country): string
    {
        return match ($this->normalizeCountryToken($country)) {
            'deutschland' => 'germany',
            'österreich', 'oesterreich' => 'austria',
            'schweiz' => 'switzerland',
            'frankreich' => 'france',
            'island' => 'iceland',
            'niederlande', 'holland' => 'netherlands',
            default => $this->normalizeCountryToken($country),
        };
    }

    private function validatedYear(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $year = (int) $value;
        $current_year = (int) date('Y');

        if (preg_match('/^\d{4}$/', $value) === 1 && $year >= 1970 && $year <= $current_year) {
            return $value;
        }

        FlashMessages::addMessage(I18N::translate('Invalid copyright start year. The value was ignored.'), 'warning');

        return '';
    }

    private function validatedSensitiveDataYears(string $value): string
    {
        if (preg_match('/^\d{1,3}$/', $value) === 1) {
            $years = (int) $value;

            if ($years >= 0 && $years <= 100) {
                return (string) $years;
            }
        }

        FlashMessages::addMessage(I18N::translate('Invalid protection period for sensitive data. The default value was used.'), 'warning');

        return '10';
    }

    private function validatedMinorProtectionAge(string $value): string
    {
        if (preg_match('/^\d{1,3}$/', $value) === 1) {
            $age = (int) $value;

            if ($age >= 0 && $age <= 100) {
                return (string) $age;
            }
        }

        FlashMessages::addMessage(I18N::translate('Invalid age limit for the protection of minors. No additional age-based protection was selected.'), 'warning');

        return '0';
    }

    private function validatedIsoDate(string $value, string $preference): string
    {
        if ($value === '') {
            return '';
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            [$year, $month, $day] = array_map('intval', explode('-', $value));

            if (checkdate($month, $day, $year)) {
                return $value;
            }
        }

        FlashMessages::addMessage(I18N::translate('Invalid date in setting “%s”. Use the format YYYY-MM-DD. The value was ignored.', $preference), 'warning');

        return '';
    }

    private function validatedAgreementDate(string $value, string $preference): string
    {
        if ($value === '') {
            return '';
        }

        $date = $this->normalizedAgreementDate($value);
        $today = date('Y-m-d');

        if ($date !== '' && $date >= '2000-01-01' && $date <= $today) {
            return $date;
        }

        FlashMessages::addMessage(I18N::translate('Invalid date in setting “%s”. Use a date between 2000-01-01 and today. The value was ignored.', $preference), 'warning');

        return '';
    }

    private function normalizedAgreementDate(string $value): string
    {
        $value = trim($value);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $match) === 1) {
            $year = (int) $match[1];
            $month = (int) $match[2];
            $day = (int) $match[3];

            if (checkdate($month, $day, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $month, $day);
            }
        }

        if (preg_match('/(\d{1,2})\.(\d{1,2})\.(\d{4})/', $value, $match) === 1) {
            $day = (int) $match[1];
            $month = (int) $match[2];
            $year = (int) $match[3];

            if (checkdate($month, $day, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $month, $day);
            }
        }

        return '';
    }

    private function validatedEmail(string $value): string
    {
        if ($value === '' || filter_var($value, FILTER_VALIDATE_EMAIL) !== false) {
            return $value;
        }

        FlashMessages::addMessage(I18N::translate('Invalid e-mail address. The value was ignored.'), 'warning');

        return '';
    }

    private function validatedUrl(string $value, string $preference): string
    {
        if ($value === '' || $this->isValidHttpUrl($value)) {
            return $value;
        }

        FlashMessages::addMessage(I18N::translate('Invalid URL in setting “%s”. The value was ignored.', $preference), 'warning');

        return '';
    }

    private function validatedThirdPartyServices(string $value): string
    {
        $valid_lines = [];
        $invalid_lines = 0;
        $lines = preg_split('/\R/', $value) ?: [];

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $parts = preg_split('/\s*\|\s*/', $line, 3);

            if ($parts === false || count($parts) < 2) {
                $invalid_lines++;
                continue;
            }

            $name = trim($parts[0]);
            $url = trim($parts[1]);
            $country = trim($parts[2] ?? '');

            if ($name === '' || !$this->isValidHttpUrl($url)) {
                $invalid_lines++;
                continue;
            }

            $valid_lines[] = $country === ''
                ? $name . ' | ' . $url
                : $name . ' | ' . $url . ' | ' . $country;
        }

        if ($invalid_lines > 0) {
            FlashMessages::addMessage(I18N::plural('One invalid third-party service entry was ignored.', '%s invalid third-party service entries were ignored.', $invalid_lines, I18N::number($invalid_lines)), 'warning');
        }

        return implode("\n", $valid_lines);
    }

    private function isValidHttpUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        return preg_match('/^https?:\/\//i', $url) === 1;
    }

    /**
     * save the user preferences for all parameters related to the chapters of this module in the database
     * order of chapters and status of chapters (enabled/disabled)
     *
     * @param ServerRequestInterface $request
     */
    private function postAdminActionChapter(ServerRequestInterface $request)
    {
        $params = (array) $request->getParsedBody();
        $order = Validator::parsedBody($request)->string('resetOrder', '') === '1'
            ? $this->defaultChapterOrder()
            : $this->validatedChapterOrder($params['order'] ?? [], $this->storedChapterOrder());

        $this->setPreference('order', implode(',', $order));
        foreach ($this->submittedChapterKeys($params['order'] ?? []) as $chapterKey) {
            $this->setPreference('status-' . $chapterKey, '0');
        }
        foreach ($params as $key => $value) {
            if (str_starts_with($key, 'status-') && in_array(substr($key, 7), LegalNoticeSupport::listChapterKeys(), true)) {
                $this->setPreference($key, $value);
            }
        }
    }

    /**
     * @return array<int,string>
     */
    private function defaultChapterOrder(): array
    {
        return LegalNoticeSupport::listChapterKeys();
    }

    /**
     * @return array<int,string>
     */
    private function storedChapterOrder(): array
    {
        return $this->normalizeChapterOrderKeys(explode(',', $this->getPreference('order', implode(',', $this->defaultChapterOrder()))));
    }

    /**
     * @param mixed $submittedOrder
     * @param array<int,string> $previousOrder
     *
     * @return array<int,string>
     */
    private function validatedChapterOrder(mixed $submittedOrder, array $previousOrder): array
    {
        if (!is_array($submittedOrder)) {
            return $this->defaultChapterOrder();
        }

        $submittedOrder = $this->submittedChapterKeys($submittedOrder);
        $submittedLookup = array_flip($submittedOrder);
        $submittedIndex = 0;
        $order = [];

        foreach ($this->completeChapterOrder($previousOrder) as $chapterKey) {
            $order[] = isset($submittedLookup[$chapterKey])
                ? $submittedOrder[$submittedIndex++]
                : $chapterKey;
        }

        return $this->completeChapterOrder($order);
    }

    /**
     * @param mixed $submittedOrder
     *
     * @return array<int,string>
     */
    private function submittedChapterKeys(mixed $submittedOrder): array
    {
        if (!is_array($submittedOrder)) {
            return [];
        }

        $submittedOrder = array_filter($submittedOrder, static fn (mixed $chapterKey): bool => is_string($chapterKey));

        return array_values(array_unique(array_intersect($this->normalizeChapterOrderKeys($submittedOrder), $this->defaultChapterOrder())));
    }

    /**
     * @param array<int,string> $chapterKeys
     *
     * @return array<int,string>
     */
    private function normalizeChapterOrderKeys(array $chapterKeys): array
    {
        $legacyChapterKeys = [
            'ResearchOfb' => self::RESEARCH_SECTION_PLACE,
            'ResearchHoefe' => self::RESEARCH_SECTION_FARM,
            'ResearchThema' => self::RESEARCH_SECTION_TOPIC,
        ];

        return array_map(
            static fn (string $chapterKey): string => $legacyChapterKeys[$chapterKey] ?? $chapterKey,
            $chapterKeys
        );
    }

    /**
     * @param array<int,string> $order
     *
     * @return array<int,string>
     */
    private function completeChapterOrder(array $order): array
    {
        $defaultOrder = $this->defaultChapterOrder();
        $order = array_values(array_unique(array_intersect($order, $defaultOrder)));

        foreach ($defaultOrder as $defaultIndex => $chapterKey) {
            if (in_array($chapterKey, $order, true)) {
                continue;
            }

            $insertAt = count($order);
            foreach ($order as $orderIndex => $orderedChapterKey) {
                $orderedDefaultIndex = array_search($orderedChapterKey, $defaultOrder, true);
                if ($orderedDefaultIndex !== false && $orderedDefaultIndex > $defaultIndex) {
                    $insertAt = $orderIndex;
                    break;
                }
            }

            array_splice($order, $insertAt, 0, [$chapterKey]);
        }

        return $order;
    }

    /**
     * A footer, to be added at the bottom of every page.
     *
     * @param ServerRequestInterface $request
     *
     * @return string
     */
    public function getFooter(ServerRequestInterface $request): string
    {
        // Pages without a tree (login, registration, a site with private trees only) get the footer too:
        // the legal notice must be reachable from there as well.
        $tree = Validator::attributes($request)->treeOptional();

        $user = $request->getAttribute('user');
        assert($user instanceof UserInterface);

        return view($this->name() . '::footer', [
            'title'              => $this->pageLinkTitle($request),
            'url'                => $this->pageUrl($tree),
            'showCopyRight'      => $this->showCopyRight(),
            'copyRightStartYear' => $this->copyRightStartYear(),
            'copyRightName'      => $this->copyRightName(),
            'cookiesWarning'     => LegalNoticeSupport::useBuildInCookiesWarning(
                $tree, $user, [], []),
            'cookiesMessage'     => I18N::translate('This website uses cookies.'),
        ]);
    }

    /**
     * Links to the legal pages provided by this module, for other modules and external clients
     * (see docs/legal-links-contract.md).
     *
     * The link is valid for the whole website: its URL has no tree and the page can be opened without signing in.
     *
     * @return list<array{types:list<string>,title:string,url:string}>
     */
    public function legalLinks(): array
    {
        $request = Registry::container()->get(ServerRequestInterface::class);
        assert($request instanceof ServerRequestInterface);

        $types = ['imprint'];
        if ($this->isChapterEnabled('DataProtection', $request)) {
            $types[] = 'privacy';
        }

        return [
            [
                'types' => $types,
                'title' => $this->pageLinkTitle($request),
                'url'   => $this->pageUrl(null),
            ],
        ];
    }

    /**
     * Text of the link to the page - the same in the footer and in legalLinks().
     */
    private function pageLinkTitle(ServerRequestInterface $request): string
    {
        $title = I18N::translate('Legal Notice');
        if ($this->isChapterEnabled('DataProtection', $request)) {
            $title .= ' ' . I18N::translate('and Privacy Policy');
        }

        return $title;
    }

    /**
     * Address of the page - with the tree of the current page, or for the whole website without one.
     */
    private function pageUrl(?Tree $tree): string
    {
        $parameters = ['module' => $this->name(), 'action' => 'Page'];
        if ($tree instanceof Tree) {
            $parameters['tree'] = $tree->name();
        }

        return route('module', $parameters);
    }

    /**
     * Enabled modules of one kind: those available to this user in this tree or, on a page without a tree,
     * all of them - so that the privacy policy for the whole website stays complete.
     *
     * @template T of object
     *
     * @param class-string<T> $interface
     *
     * @return Collection<int,T>
     */
    private function modulesByComponent(string $interface, ?Tree $tree, UserInterface $user): Collection
    {
        if ($tree instanceof Tree) {
            return $this->moduleService->findByComponent($interface, $tree, $user);
        }

        return $this->moduleService->findByInterface($interface);
    }

    /**
     * Generate the page that will be shown when a user clicks the link in the footer.
     *
     * @param ServerRequestInterface $request
     *
     * @return ResponseInterface
     */
    public function getPageAction(ServerRequestInterface $request): ResponseInterface
    {
        $contactsListObject = new ContactsList($this->userService, $request);
        $responsibleName = $this->responsibleName();
        $responsibleContactNotices = [];
        $contactsTreeContacts = [];
        $contactsAdministrators = [];

        if ($this->showTreeContacts()) {
            foreach ($contactsListObject->getTreeContactsList() as $contact) {
                if ($this->isResponsibleContactName($contact->realName, $responsibleName)) {
                    $responsibleContactNotices[] = $this->treeContactNotice($contact->role, $contact->contactLink);
                    continue;
                }

                $contactsTreeContacts[] = $contact->contact;
            }
        }

        if ($this->showAdministrators()) {
            foreach ($contactsListObject->getAdministratorsList() as $admin) {
                if ($this->isResponsibleContactName($admin->realName, $responsibleName)) {
                    $responsibleContactNotices[] = $this->administratorContactNotice($admin->contact);
                    continue;
                }

                $contactsAdministrators[] = $admin->contact;
            }
        }

        $tree = Validator::attributes($request)->treeOptional();
        $user = $request->getAttribute('user');
        assert($user instanceof UserInterface);
        $useEuPrivacyLaw = $this->usesEuPrivacyLaw();
        $useGermanPrivacyLaw = $this->usesGermanPrivacyLaw();

        return $this->viewResponse($this->name() . '::page', [
            'moduleName'                => $this->name(),
            'stylesheet'                => $this->assetUrl('css/hh_legal_notice.css'),
            'title'                     => $this->title(),
            'tree'                      => $tree,
            'legalNoticeTitle'          => I18N::translate('Legal Notice'),
            'legalNoticeHead1'          => I18N::translate('Provider'),
            'legalNoticeHead2'          => I18N::translate('This website is operated by:'),
            'privacyPolicyDate'         => $this->formattedPrivacyPolicyDate(),
            'responsibleName'           => $responsibleName,
            'responsibleContactNotices' => array_values(array_unique($responsibleContactNotices)),
            'showEditorialResp'         => $this->showEditorialResp(),
            'showGravatar'              => $this->showGravatar(),
            'image'                     => LegalNoticeSupport::getGravatar($this->getPreference('email', ''),'40'),
            'organization'              => $this->organization(),
            'representedBy'             => I18N::translate('Represented by:'),
            'additionalAddress'         => $this->additionalAddress(),
            'street'                    => $this->street(),
            'city'                      => $this->city(),
            'phoneLabel'                => MoreI18N::xlate('Phone'),
            'phone'                     => $this->phone(),
            'faxLabel'                  => MoreI18N::xlate('Fax'),
            'fax'                       => $this->fax(),
            'emailLabel'                => MoreI18N::xlate('eMail'),
            'email'                     => $this->email($request),
            'vatNumberLabel'            => $this->vatNumberLabel(),
            'vatNumber'                 => $this->vatNumber(),
            'showTreeContacts'          => $this->showTreeContacts(),
            'headTreeContacts'          => I18N::plural('Additional contact','Additional contacts', count($contactsTreeContacts)),
            'countTreeContacts'         => count($contactsTreeContacts),
            'contactsTreeContacts'      => $contactsTreeContacts,
            'showAdministrators'        => $this->showAdministrators(),
            'headAdministrators'        => I18N::plural('Website administrator','Website administrators', count($contactsAdministrators)),
            'commentAdministrators'     => I18N::plural('The webtrees administrator is responsible to manage users and to set the preferences for this website.',
                                            'The webtrees administrators are responsible to manage users and to set the preferences for this website.', count($contactsAdministrators)),
            'countAdministrators'       => count($contactsAdministrators),
            'contactsAdministrators'    => $contactsAdministrators,
            'registeredUsersAreRelatives' => $this->registeredUsersAreRelatives(),
            'researchPurposeDescriptions' => $this->researchPurposeDescriptions(),
            'showFamilyTreeList' => $this->showFamilyTreeList(),
            'familyTreeCount' => $this->familyTreeCount(),
            'allowVisitorRegistration' => $this->allowVisitorRegistration(),
            'showRegisterCaution' => $this->showRegisterCaution(),
            'inactiveUserYears' => $this->inactiveUserYears(),
            'sensitiveDataYears' => $this->sensitiveDataYears(),
            'minorProtectionAge' => $this->minorProtectionAge(),
            'dpoNamed' => $this->dpoNamed(),
            'dpoName' => $this->dpoName(),
            'dpoCompany' => $this->dpoCompany(),
            'dpoAddress' => $this->dpoAddress(),
            'dpoEmail' => $this->dpoEmail(),
            'supervisoryAuthorityName' => $this->supervisoryAuthorityName(),
            'supervisoryAuthorityUrl' => $this->supervisoryAuthorityUrl(),
            'chapters'                  => $this->getChapters($request),
            'dataProtectionSectionKeys' => LegalNoticeSupport::listDataProtectionSectionKeys(),
            'sectionViewByChapterKey'   => LegalNoticeSupport::sectionViewByChapterKey(),
            'showDataProtection'        => $this->isChapterEnabled('DataProtection', $request),
            'showLegalRegulations'      => $this->isChapterEnabled('LegalRegulations', $request),
            'singular'                  => $this->useSingularStyle($request),
            'analytics'                 => $this->analyticsModules($tree, $user),
            'trackingServices'          => $this->trackingServices($tree, $user),
            'thirdPartyServices'        => $this->thirdPartyServices($tree, $user),
            'embedsMaps'                => $this->modulesByComponent(ModuleMapProviderInterface::class, $tree, $user)->isNotEmpty(),
            'cookiesServices'           => [],
            'moduleSecurityMeasures'     => $this->moduleSecurityMeasures(),
            'modulePersonalData'        => $this->modulePersonalData(),
            //'usercentricsLanguages' => self::USERCENTRICS_LANGUAGES,
            'https'                     => legalNoticeSupport::getHttps($request),
            'hostingDomain'             => LegalNoticeSupport::getHostName($request),
            'hostingCountry'            => I18N::translate($this->hostingCountry()),
            'legalNoticeLawReferences'  => $this->legalNoticeLawReferences(),
            'mediaStateTreatyReference' => $this->legalReference('germany', 'mstv'),
            'federalDataProtectionActReference' => $this->legalReference('germany', 'bdsg'),
            'telecommunicationDigitalServicesDataProtectionActReference' => $this->legalReference('germany', 'tdddg'),
            'useGermanPrivacyLaw'       => $useGermanPrivacyLaw,
            'useEuPrivacyLaw'           => $useEuPrivacyLaw,
            'hostingCompanyName'        => $this->hostingCompanyName(),
            'hostingCompanyUrl'         => $this->hostingCompanyUrl(),
            'hostingPrivacyNotice'      => $this->hostingPrivacyNotice(),
            'orderProcessing'           => $this->isOrderProcessingUsed(),
            'hostingStartDate'          => $this->hostingStartDate(),
            'hostingEndDate'            => $this->hostingEndDate(),
        ]);
    }

    /**
     * Find active tracking modules without relying on the visibility of the
     * corresponding method in the webtrees Core privacy-policy module.
     *
     * @return Collection<int,ModuleAnalyticsInterface>
     */
    protected function analyticsModules(?Tree $tree, UserInterface $user): Collection
    {
        return $this->modulesByComponent(ModuleAnalyticsInterface::class, $tree, $user)
            ->filter(static fn (ModuleAnalyticsInterface $module): bool => $module->isTracker());
    }

    /**
     * @return list<array{name:string,url:string,country:string,tracker:bool,type?:string,thirdCountryTransfer:bool}>
     */
    private function trackingServices(?Tree $tree, UserInterface $user): array
    {
        $services = [];

        foreach ($this->modulesByComponent(ModuleAnalyticsInterface::class, $tree, $user) as $module) {
            $services[] = self::TRACKING_SERVICES_BY_MODULE[$module->name()] ?? [
                'name' => $module->title(),
                'url' => method_exists($module, 'externalUrl') ? $module->externalUrl() : '',
                'country' => '',
            ];
            $services[array_key_last($services)]['tracker'] = $module->isTracker();
        }

        $services = array_values(array_filter($services, static fn (array $service): bool => $service['url'] !== ''));

        return array_map(fn (array $service): array => $this->withThirdCountryTransferFlag($service), $services);
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function thirdPartyServices(?Tree $tree, UserInterface $user): array
    {
        $services = [
            self::WEBTREES_VERSION_CHECK_SERVICE,
            self::GITHUB_VERSION_CHECK_SERVICE,
        ];

        if ($this->showGoogleCharts()) {
            $services[] = self::GOOGLE_CHARTS_SERVICE;
        }

        if ($this->showGravatar()) {
            $services[] = self::GRAVATAR_SERVICE;
        }

        $services = [
            ...array_map(static fn (array $service): array => ['canonical' => true] + $service, $services),
            ...$this->mapThirdPartyServices($tree, $user),
            ...$this->placeSearchServices($tree, $user),
            ...$this->moduleThirdPartyServices(),
            ...$this->additionalThirdPartyServices(),
        ];

        $services = $this->uniqueThirdPartyServices($services);
        $comparator = I18N::comparator();
        usort($services, static fn (array $x, array $y): int => $comparator($x['names'][0] ?? '', $y['names'][0] ?? ''));

        return array_map(
            fn (array $service): array => $this->withThirdCountryTransferFlag($service),
            $services
        );
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function mapThirdPartyServices(?Tree $tree, UserInterface $user): array
    {
        $services = [];

        foreach ([ModuleMapProviderInterface::class, ModuleMapLinkInterface::class] as $interface) {
            foreach ($this->modulesByComponent($interface, $tree, $user) as $module) {
                $services = [
                    ...$services,
                    ...$this->mapServicesOfModule($module, $interface === ModuleMapProviderInterface::class),
                ];
            }
        }

        return $this->uniqueThirdPartyServices($services);
    }

    /**
     * Services used by a map provider or map link module. Unknown modules are
     * listed by their title, unless they report their services themselves.
     * A module can embed maps, link to maps, or both.
     *
     * @return list<array<string,mixed>>
     */
    private function mapServicesOfModule(ModuleInterface $module, bool $embedded): array
    {
        $usage = $embedded
            ? ['map_usages' => [self::MAP_USAGE_EMBEDDED]]
            : ['map_usages' => [self::MAP_USAGE_LINKED], 'data' => self::MAP_LINK_DATA];
        $title = $this->plainModuleTitle($module);
        $hosts = $embedded && $module instanceof ModuleMapProviderInterface ? $this->tileServerHosts($module) : [];
        $services = $this->knownMapServices($module->name(), $title);

        if ($services !== []) {
            return array_map(
                static fn (array $service): array => ['canonical' => true] + $usage + self::withTileServerHosts($service, $hosts),
                $services
            );
        }

        if ($this->reportsThirdPartyServices($module->name())) {
            return [];
        }

        return [$usage + $this->unknownModuleService($module, $title, 'map', self::OPENSTREETMAP_SERVICE['data']) + ['hosts' => $hosts]];
    }

    /**
     * Entry for a module whose provider is unknown. The administrator can supply
     * URL and country in the settings, using the title of the module as the name.
     *
     * @param list<string> $data
     *
     * @return array<string,mixed>
     */
    private function unknownModuleService(ModuleInterface $module, string $title, string $group, array $data): array
    {
        $service = [
            'service_id' => self::UNKNOWN_SERVICE_PREFIX . $module->name(),
            'name' => $title,
            'url' => '',
            'country' => '',
            'group' => $group,
            'data' => $data,
        ];

        foreach ($this->additionalThirdPartyServices() as $additional) {
            if (mb_strtolower($additional['name']) === mb_strtolower($title)) {
                return ['service_id' => '', 'url' => $additional['url'], 'country' => $additional['country']] + $service;
            }
        }

        return $service;
    }

    /**
     * External gazetteers that the web server queries while an editor enters a place.
     *
     * @return list<array<string,mixed>>
     */
    private function placeSearchServices(?Tree $tree, UserInterface $user): array
    {
        $services = [];

        foreach ($this->modulesByComponent(ModuleMapAutocompleteInterface::class, $tree, $user) as $module) {
            if (isset(self::PLACE_SEARCH_SERVICES_BY_MODULE[$module->name()])) {
                $services[] = ['canonical' => true] + self::PLACE_SEARCH_SERVICES_BY_MODULE[$module->name()];
            } elseif (!$this->reportsThirdPartyServices($module->name())) {
                $services[] = $this->unknownModuleService($module, $this->plainModuleTitle($module), 'place-search', self::PLACE_SEARCH_DATA);
            }
        }

        return $services;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function knownMapServices(string $moduleName, string $moduleTitle): array
    {
        if (isset(self::MAP_SERVICES_BY_MODULE[$moduleName])) {
            return self::mapServiceList(self::MAP_SERVICES_BY_MODULE[$moduleName]);
        }

        foreach (self::MAP_SERVICES_BY_MODULE as $entry) {
            foreach (self::mapServiceList($entry) as $service) {
                if ($this->isKnownMapServiceTitle($moduleTitle, (string) $service['name'])) {
                    unset($service['host']);

                    return [$service];
                }
            }
        }

        return [];
    }

    /**
     * @param array<mixed> $entry one service or a list of services
     *
     * @return list<array<string,mixed>>
     */
    private static function mapServiceList(array $entry): array
    {
        return array_is_list($entry) ? $entry : [$entry];
    }

    /**
     * Assign the tile servers of a module to a service. If the service names its
     * own host, only this host and its subdomains belong to it.
     *
     * @param array<string,mixed> $service
     * @param list<string>        $hosts
     *
     * @return array<string,mixed>
     */
    private static function withTileServerHosts(array $service, array $hosts): array
    {
        $ownHost = (string) ($service['host'] ?? '');

        if ($ownHost !== '') {
            $hosts = array_values(array_filter(
                $hosts,
                static fn (string $host): bool => $host === $ownHost || str_ends_with($host, '.' . $ownHost)
            ));
        }

        if ($hosts !== []) {
            unset($service['host']);
            $service['hosts'] = $hosts;
        }

        return $service;
    }

    /**
     * Hosts of the tile servers contacted by the browser. A placeholder for the
     * subdomain is shown as "*". Providers may throw, for example without an API key.
     *
     * @return list<string>
     */
    private function tileServerHosts(ModuleMapProviderInterface $module): array
    {
        $hosts = [];

        try {
            foreach ($module->leafletJsTileLayers() as $layer) {
                $url = ((array) $layer)['url'] ?? '';

                if (is_string($url)) {
                    $hosts[] = strtolower((string) parse_url(str_replace('{s}', '*', $url), PHP_URL_HOST));
                }
            }
        } catch (Throwable) {
            return [];
        }

        return $this->uniqueNonEmptyStrings($hosts);
    }

    /**
     * Module title as plain text; the module name is used if there is no usable title.
     */
    private function plainModuleTitle(ModuleInterface $module): string
    {
        try {
            $title = html_entity_decode(strip_tags($module->title()), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        } catch (Throwable) {
            $title = '';
        }

        $title = trim(preg_replace('/\s+/u', ' ', $title) ?? '');

        return $title !== '' ? $title : $module->name();
    }

    /**
     * Does the module report third-party services using privacyNotices()?
     */
    private function reportsThirdPartyServices(string $moduleName): bool
    {
        foreach ($this->moduleThirdPartyServices() as $service) {
            if (in_array($moduleName, array_column($service['usages'], 'module_name'), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Titles of the enabled map and place-search modules whose provider is unknown.
     *
     * @return list<string>
     */
    private function incompleteServiceNames(): array
    {
        return array_column(array_filter(
            [...$this->mapThirdPartyServices(null, Auth::user()), ...$this->placeSearchServices(null, Auth::user())],
            static fn (array $service): bool => str_starts_with((string) ($service['service_id'] ?? ''), self::UNKNOWN_SERVICE_PREFIX)
        ), 'name');
    }

    private function isKnownMapServiceTitle(string $moduleTitle, string $serviceName): bool
    {
        $moduleTitle = preg_replace('/\s+[—-]\s+.*$/u', '', $moduleTitle) ?? $moduleTitle;
        $moduleTitle = preg_replace('/\s+/', ' ', trim(str_replace('™', '', $moduleTitle))) ?? '';
        $serviceName = preg_replace('/\s+/', ' ', trim(str_replace('™', '', $serviceName))) ?? '';

        return $moduleTitle === $serviceName;
    }

    /**
     * @param list<array<string,mixed>> $services
     *
     * @return list<array<string,mixed>>
     */
    private function uniqueThirdPartyServices(array $services): array
    {
        $unique = [];

        foreach ($services as $service) {
            $service = $this->preparedThirdPartyService($service);

            if ($service['service_ids'] === [] && $service['urls'] === []) {
                continue;
            }

            foreach ($unique as $index => $known) {
                if ($this->isSameThirdPartyService($known, $service)) {
                    $unique[$index] = $this->mergeThirdPartyService($known, $service);
                    continue 2;
                }
            }

            $unique[] = $service;
        }

        return $unique;
    }

    /**
     * @param array<string,mixed> $service
     *
     * @return array<string,mixed>
     */
    private function preparedThirdPartyService(array $service): array
    {
        $originalUrl = trim((string) ($service['url'] ?? ''));

        if ($this->isWikimediaService($service)) {
            $service['service_id'] = 'wikimedia-foundation';
            $service['name'] = 'Wikimedia Foundation (Wikidata and Wikipedia)';
            $service['url'] = 'https://www.wikimedia.org/';
            $service['country'] = 'United States';
            $service['privacy_url'] = 'https://foundation.wikimedia.org/wiki/Policy:Privacy_policy';
            $service['names'] = [$service['name']];
            $service['privacy_urls'] = [$service['privacy_url']];
        }

        if ($this->isGovService($service)) {
            $service['service_id'] = 'gov';
            $service['name'] = 'GOV';
            $service['names'] = ['GOV'];
            $service['url'] = 'https://gov.genealogy.net/';
            $originalUrl = $service['url'];
            $service['urls'] = [$service['url']];
            $service['privacy_url'] = 'https://www.compgen.de/datenschutzerklaerung/';
            $service['privacy_urls'] = [$service['privacy_url']];
        }

        if ($this->isEsriService($service)) {
            $esri = self::MAP_SERVICES_BY_MODULE['esri-maps'];
            $service['service_id'] = 'esri';
            $service['name'] = $esri['name'];
            $service['names'] = [$esri['name']];
            $service['url'] = $esri['url'];
            $originalUrl = $esri['url'];
            $service['urls'] = [$esri['url']];
            $service['privacy_url'] = $esri['privacy_url'];
            $service['privacy_urls'] = [$esri['privacy_url']];
        }

        $service['canonical'] = (bool) ($service['canonical'] ?? false);
        $service['service_ids'] = $this->uniqueNonEmptyStrings([
            $service['service_ids'] ?? [],
            strtolower(trim((string) ($service['service_id'] ?? ''))),
        ]);
        $service['names'] = $this->uniqueNonEmptyStrings([
            $service['names'] ?? [],
            (string) ($service['name'] ?? ''),
        ]);
        $service['urls'] = $this->uniqueNonEmptyStrings([
            $service['urls'] ?? [],
            $originalUrl,
            (string) ($service['url'] ?? ''),
        ]);
        $service['countries'] = $this->uniqueNonEmptyStrings([
            $service['countries'] ?? [],
            (string) ($service['country'] ?? ''),
        ]);
        $service['privacy_urls'] = $this->uniqueNonEmptyStrings([
            $service['privacy_urls'] ?? [],
            (string) ($service['privacy_url'] ?? ''),
        ]);
        // Legal notice or terms of a provider that has no privacy notice.
        $service['info_urls'] = $this->uniqueNonEmptyStrings([
            $service['info_urls'] ?? [],
            (string) ($service['info_url'] ?? ''),
        ]);
        $service['operators'] = $this->uniqueNonEmptyStrings([
            $service['operators'] ?? [],
            $service['operator'] ?? '',
        ]);
        $service['hosts'] = $this->uniqueNonEmptyStrings([
            $service['hosts'] ?? [],
            $service['host'] ?? '',
        ]);
        $service['descriptions'] = $this->uniqueNonEmptyStrings([
            $service['descriptions'] ?? [],
            (string) ($service['description'] ?? ''),
        ]);
        $service['data'] = $this->uniqueNonEmptyStrings($service['data'] ?? []);
        $service['map_usages'] = $this->uniqueNonEmptyStrings($service['map_usages'] ?? []);
        $service['usages'] = $this->uniqueThirdPartyServiceUsages($service['usages'] ?? []);
        // Data of the use by webtrees itself; reporting modules describe their data in "usages".
        $service['own_data'] ??= $service['usages'] === [] ? $service['data'] : [];

        return $service;
    }

    /**
     * Two reports describe the same service if they share a service ID, or a URL
     * without contradicting service IDs, or both URL and name. A service known to
     * this module is also recognised by its name.
     *
     * @param array<string,mixed> $left
     * @param array<string,mixed> $right
     */
    private function isSameThirdPartyService(array $left, array $right): bool
    {
        if (array_intersect($left['service_ids'], $right['service_ids']) !== []) {
            return true;
        }

        $nameToken = static fn (string $name): string => mb_strtolower(trim(str_replace(['™', '®'], '', $name)));

        $sameName = array_intersect(array_map($nameToken, $left['names']), array_map($nameToken, $right['names'])) !== [];
        $sameUrl = array_intersect(array_map(self::urlToken(...), $left['urls']), array_map(self::urlToken(...), $right['urls'])) !== [];

        if ($sameName && ($left['canonical'] || $right['canonical'])) {
            return true;
        }

        return $sameUrl && ($sameName || $left['service_ids'] === [] || $right['service_ids'] === []);
    }

    /**
     * URL without the parts that do not distinguish services: scheme, "www." and trailing slash.
     */
    private static function urlToken(string $url): string
    {
        return strtolower(rtrim(preg_replace('~^https?://(www\.)?~i', '', trim($url)) ?? '', '/'));
    }

    /**
     * @param array<string,mixed> $left
     * @param array<string,mixed> $right
     *
     * @return array<string,mixed>
     */
    private function mergeThirdPartyService(array $left, array $right): array
    {
        if ($right['canonical'] && !$left['canonical']) {
            [$left, $right] = [$right, $left];
        }

        // Name, links and group of a service known to this module take precedence.
        $known = $left['canonical'] && !$right['canonical'];
        if ($known) {
            $right['names'] = $right['urls'] = [];
            $right['group'] = '';
            if ($left['privacy_urls'] !== []) {
                $right['privacy_urls'] = [];
            }
        }

        foreach (['service_ids', 'names', 'urls', 'operators', 'hosts', 'privacy_urls', 'info_urls', 'descriptions', 'data', 'own_data', 'map_usages'] as $field) {
            $left[$field] = $this->uniqueNonEmptyStrings([
                $left[$field] ?? [],
                $right[$field] ?? [],
            ]);
        }

        foreach (['urls', 'privacy_urls'] as $field) {
            $left[$field] = array_values(array_intersect_key(
                $left[$field],
                array_unique(array_map(self::urlToken(...), $left[$field]))
            ));
        }

        $left['countries'] = $this->mergedCountries([...$left['countries'], ...$right['countries']]);
        $left['usages'] = $this->uniqueThirdPartyServiceUsages([
            $left['usages'] ?? [],
            $right['usages'] ?? [],
        ]);

        $leftGroup = trim((string) ($left['group'] ?? ''));
        $rightGroup = trim((string) ($right['group'] ?? ''));
        if ($leftGroup === '') {
            $left['group'] = $rightGroup;
        } elseif ($rightGroup !== '' && $leftGroup !== $rightGroup) {
            $left['group'] = '';
        }

        return $left;
    }

    /**
     * Remove countries that are repeated in the current language, and placeholders
     * such as "International" if an actual country is known.
     *
     * @param list<string> $countries
     *
     * @return list<string>
     */
    private function mergedCountries(array $countries): array
    {
        $unique = [];

        foreach ($this->uniqueNonEmptyStrings($countries) as $country) {
            $unique[mb_strtolower(MoreI18N::xlate($country))] ??= $country;
        }

        $actual = array_filter(
            $unique,
            static fn (string $country): bool => !in_array(mb_strtolower($country), ['international', 'worldwide', 'weltweit', 'global'], true)
        );

        return array_values($actual !== [] ? $actual : $unique);
    }

    /**
     * @param mixed $values
     *
     * @return list<string>
     */
    private function uniqueNonEmptyStrings(mixed $values): array
    {
        if (!is_array($values)) {
            $values = [$values];
        }

        $unique = [];

        foreach ($values as $value) {
            if (is_array($value)) {
                foreach ($this->uniqueNonEmptyStrings($value) as $nestedValue) {
                    if (!in_array($nestedValue, $unique, true)) {
                        $unique[] = $nestedValue;
                    }
                }
                continue;
            }

            if (!is_scalar($value) && !$value instanceof \Stringable) {
                continue;
            }

            $value = trim((string) $value);
            if ($value !== '' && !in_array($value, $unique, true)) {
                $unique[] = $value;
            }
        }

        return $unique;
    }

    /**
     * @param mixed $usages
     *
     * @return list<array{module_name:string,module_title:string,description:string,data:list<string>}>
     */
    private function uniqueThirdPartyServiceUsages(mixed $usages): array
    {
        if (!is_array($usages)) {
            return [];
        }

        if (!array_is_list($usages)) {
            $usages = [$usages];
        }

        $unique = [];
        $seen = [];

        foreach ($usages as $usage) {
            if (!is_array($usage)) {
                continue;
            }

            if (array_is_list($usage)) {
                foreach ($this->uniqueThirdPartyServiceUsages($usage) as $nestedUsage) {
                    $key = json_encode($nestedUsage);
                    if ($key !== false && !isset($seen[$key])) {
                        $seen[$key] = true;
                        $unique[] = $nestedUsage;
                    }
                }
                continue;
            }

            $normalized = [
                'module_name' => trim((string) ($usage['module_name'] ?? '')),
                'module_title' => trim((string) ($usage['module_title'] ?? '')),
                'description' => trim((string) ($usage['description'] ?? '')),
                'data' => $this->uniqueNonEmptyStrings($usage['data'] ?? []),
            ];
            $key = json_encode($normalized);

            if ($normalized['module_name'] === '' || $key === false || isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $unique[] = $normalized;
        }

        return $unique;
    }

    /**
     * @param array<string,mixed> $service
     */
    private function isGovService(array $service): bool
    {
        $id = strtolower(trim((string) ($service['service_id'] ?? '')));
        $url = (string) ($service['url'] ?? '');
        return in_array($id, ['', 'gov', 'genealogy-net-gov'], true)
            && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)
            && strtolower((string) parse_url($url, PHP_URL_HOST)) === 'gov.genealogy.net';
    }

    /** @param array<string,mixed> $service */
    private function isEsriService(array $service): bool
    {
        $id = strtolower(trim((string) ($service['service_id'] ?? '')));
        $host = strtolower((string) parse_url((string) ($service['url'] ?? ''), PHP_URL_HOST));

        if (!in_array($id, ['', 'esri', 'arcgis'], true)) {
            return false;
        }

        foreach (['esri.com', 'arcgis.com', 'arcgisonline.com'] as $domain) {
            if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string,mixed> $service
     */
    private function isWikimediaService(array $service): bool
    {
        $serviceId = strtolower(trim((string) ($service['service_id'] ?? '')));
        if (in_array($serviceId, ['wikimedia', 'wikimedia-foundation', 'wikidata', 'wikipedia', 'wikimedia-commons', 'wikicommons'], true)) {
            return true;
        }

        $host = strtolower((string) parse_url((string) ($service['url'] ?? ''), PHP_URL_HOST));
        foreach (['wikimedia.org', 'wikidata.org', 'wikipedia.org'] as $domain) {
            if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                return true;
            }
        }

        return preg_match('/\b(?:wikimedia|wikidata|wikipedia|wikicommons)\b/i', (string) ($service['name'] ?? '')) === 1;
    }

    private function showGoogleCharts(): bool
    {
        return $this->supportsLegacyGoogleCharts()
            && $this->getPreference('showGoogleCharts', '1') !== '0'
            && $this->isModuleEnabled('statistics_chart');
    }

    /**
     * Google Charts was used by the webtrees 2.2 statistics module. The
     * webtrees 2.3 core no longer loads that external service.
     */
    private function supportsLegacyGoogleCharts(): bool
    {
        return preg_match('/^2\.2\./', Webtrees::VERSION) === 1;
    }

    private function isModuleEnabled(string $moduleName): bool
    {
        return $this->moduleService->findByName($moduleName) !== null;
    }

    /**
     * @return list<array{name:string,url:string,country:string}>
     */
    private function additionalThirdPartyServices(): array
    {
        $services = [];
        $lines = preg_split('/\R/', $this->getPreference('additionalThirdPartyServices', '')) ?: [];

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $parts = preg_split('/\s*\|\s*/', $line, 3);

            if ($parts === false || count($parts) < 2) {
                continue;
            }

            $name = trim($parts[0]);
            $url = trim($parts[1]);
            $country = trim($parts[2] ?? '');

            if ($name !== '' && $url !== '') {
                $services[] = [
                    'name' => $name,
                    'url' => $url,
                    'country' => $country,
                ];
            }
        }

        return $services;
    }

    /**
     * Privacy notices announced by other enabled modules.
     *
     * The current lightweight module contract is intentionally method-based:
     * modules may expose a public privacyNotices() method without importing a
     * shared interface from this module.
     *
     * @return array{third_party_services:list<array<string,mixed>>,security_measures:list<string>,personal_data:list<array<string,mixed>>}
     */
    private function modulePrivacyNotices(): array
    {
        if ($this->modulePrivacyNoticesCache !== null) {
            return $this->modulePrivacyNoticesCache;
        }

        $notices = [
            'third_party_services' => [],
            'security_measures' => [],
            'personal_data' => [],
        ];

        foreach ($this->moduleService->all() as $module) {
            if ($module === $this || !is_callable([$module, 'privacyNotices'])) {
                continue;
            }

            $providerNotices = ['third_party_services' => [], 'security_measures' => [], 'personal_data' => []];

            try {
                $moduleNotices = $module->privacyNotices();
                if (!is_array($moduleNotices)) {
                    continue;
                }

                $thirdPartyServices = $moduleNotices['third_party_services'] ?? [];
                if (is_array($thirdPartyServices)
                    && !array_is_list($thirdPartyServices)
                    && (array_key_exists('name', $thirdPartyServices) || array_key_exists('url', $thirdPartyServices))) {
                    $thirdPartyServices = [$thirdPartyServices];
                }

                if (!is_array($thirdPartyServices)) {
                    $thirdPartyServices = [];
                }

                foreach ($thirdPartyServices as $service) {
                    if (is_array($service)) {
                        $normalized = $this->normalizedThirdPartyService(
                            $service,
                            $module->name(),
                            $module->title()
                        );

                        if ($normalized !== null) {
                            $providerNotices['third_party_services'][] = $normalized;
                        }
                    }
                }

                foreach ($this->uniqueNonEmptyStrings($moduleNotices['security_measures'] ?? []) as $measure) {
                    $providerNotices['security_measures'][] = $measure;
                }

                $personalData = $moduleNotices['personal_data'] ?? [];
                if (is_array($personalData) && !array_is_list($personalData) && array_key_exists('name', $personalData)) {
                    $personalData = [$personalData];
                }

                if (!is_array($personalData)) {
                    $personalData = [];
                }

                foreach ($personalData as $category) {
                    if (is_array($category)) {
                        $normalized = $this->normalizedPersonalDataCategory(
                            $category,
                            $module->name(),
                            $module->title()
                        );

                        if ($normalized !== null) {
                            $providerNotices['personal_data'][] = $normalized;
                        }
                    }
                }
            } catch (Throwable) {
                // Metadata and normalization belong to the optional provider boundary too.
                continue;
            }

            foreach ($providerNotices as $key => $entries) {
                $notices[$key] = [...$notices[$key], ...$entries];
            }
        }

        $notices['third_party_services'] = $this->uniqueThirdPartyServices($notices['third_party_services']);
        $notices['security_measures'] = $this->uniqueNonEmptyStrings($notices['security_measures']);
        $notices['personal_data'] = $this->uniquePersonalDataCategories($notices['personal_data']);
        $this->modulePrivacyNoticesCache = $notices;

        return $this->modulePrivacyNoticesCache;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function moduleThirdPartyServices(): array
    {
        return $this->modulePrivacyNotices()['third_party_services'];
    }

    /**
     * @return list<string>
     */
    private function moduleSecurityMeasures(): array
    {
        return $this->modulePrivacyNotices()['security_measures'];
    }

    /**
     * Categories of personal data that other enabled modules store or process
     * on this website.
     *
     * @return list<array<string,mixed>>
     */
    private function modulePersonalData(): array
    {
        return $this->modulePrivacyNotices()['personal_data'];
    }

    /**
     * @param array<string,mixed> $category
     *
     * @return array<string,mixed>|null
     */
    private function normalizedPersonalDataCategory(
        array $category,
        string $moduleName,
        string $moduleTitle
    ): ?array
    {
        $name = is_scalar($category['name'] ?? null) ? trim((string) $category['name']) : '';

        if ($name === '') {
            return null;
        }

        $description = is_scalar($category['description'] ?? null) ? trim((string) $category['description']) : '';
        $data = $this->uniqueNonEmptyStrings($category['data'] ?? []);
        $special = $category['special_category'] ?? false;

        return [
            'category_id' => is_scalar($category['category_id'] ?? null) ? trim((string) $category['category_id']) : '',
            'name' => $name,
            'names' => [$name],
            'special_category' => $special === true || $special === 1 || $special === '1',
            'usages' => [[
                'module_name' => $moduleName,
                'module_title' => $moduleTitle,
                'description' => $description,
                'data' => $data,
            ]],
        ];
    }

    /**
     * Consolidate personal-data categories with the same category_id.
     * Without a category_id, only reports of the same module with the same
     * name are merged; similar names of different modules stay separate.
     * A category is treated as special if any report marks it as special.
     *
     * @param list<array<string,mixed>> $categories
     *
     * @return list<array<string,mixed>>
     */
    private function uniquePersonalDataCategories(array $categories): array
    {
        $unique = [];
        $indexByKey = [];

        foreach ($categories as $category) {
            $categoryId = mb_strtolower($category['category_id']);
            $key = $categoryId !== ''
                ? 'id:' . $categoryId
                : 'module:' . $category['usages'][0]['module_name'] . ':' . mb_strtolower($category['name']);

            if (!isset($indexByKey[$key])) {
                $indexByKey[$key] = count($unique);
                $unique[] = $category;
                continue;
            }

            $index = $indexByKey[$key];
            $unique[$index]['names'] = $this->uniqueNonEmptyStrings([$unique[$index]['names'], $category['names']]);
            $unique[$index]['special_category'] = $unique[$index]['special_category'] || $category['special_category'];
            $unique[$index]['usages'] = $this->uniqueThirdPartyServiceUsages([
                $unique[$index]['usages'],
                $category['usages'],
            ]);
        }

        return $unique;
    }

    /**
     * @param array<string,mixed> $service
     *
     * @return array<string,mixed>|null
     */
    private function normalizedThirdPartyService(
        array $service,
        string $moduleName,
        string $moduleTitle
    ): ?array
    {
        $name = trim((string) ($service['name'] ?? ''));
        $url = trim((string) ($service['url'] ?? ''));

        if ($name === '' || $url === '') {
            return null;
        }

        $data = $this->uniqueNonEmptyStrings($service['data'] ?? []);

        return [
            'service_id' => trim((string) ($service['service_id'] ?? '')),
            'name' => $name,
            'url' => $url,
            'operators' => $this->uniqueNonEmptyStrings($service['operator'] ?? []),
            'hosts' => $this->uniqueNonEmptyStrings($service['host'] ?? []),
            'country' => trim((string) ($service['country'] ?? '')),
            'privacy_url' => trim((string) ($service['privacy_url'] ?? '')),
            'data' => $data,
            'description' => trim((string) ($service['description'] ?? '')),
            'group' => trim((string) ($service['group'] ?? '')),
            'usages' => [[
                'module_name' => $moduleName,
                'module_title' => $moduleTitle,
                'description' => trim((string) ($service['description'] ?? '')),
                'data' => $data,
            ]],
        ];
    }

    private function registeredUsersAreRelatives(): bool
    {
        return $this->getPreference('registeredUsersAreRelatives', '0') === '1';
    }

    private function showFamilyTreeList(): bool
    {
        return Site::getPreference('ALLOW_CHANGE_GEDCOM') === '1';
    }

    private function familyTreeCount(): int
    {
        return DB::table('gedcom')
            ->where('gedcom_id', '>', 0)
            ->count();
    }

    private function allowVisitorRegistration(): bool
    {
        return Site::getPreference('USE_REGISTRATION_MODULE') === '1';
    }

    private function showRegisterCaution(): bool
    {
        return Site::getPreference('SHOW_REGISTER_CAUTION') === '1';
    }

    private function inactiveUserYears(): int
    {
        $years = (int) $this->getPreference('inactiveUserYears', '0');

        return $years >= 1 && $years <= 10 ? $years : 0;
    }

    private function sensitiveDataYears(): int
    {
        $years = (int) $this->getPreference('sensitiveDataYears', '10');

        return $years >= 0 && $years <= 100 ? $years : 10;
    }

    private function minorProtectionAge(): int
    {
        $age = (int) $this->getPreference('minorProtectionAge', '0');

        return $age >= 0 && $age <= 100 ? $age : 0;
    }

    private function dpoNamed(): bool
    {
        return $this->getPreference('dpoNamed', '0') === '1';
    }

    private function dpoName(): string
    {
        return $this->getPreference('dpoName', '');
    }

    private function dpoCompany(): string
    {
        return $this->getPreference('dpoCompany', '');
    }

    private function dpoAddress(): string
    {
        return $this->getPreference('dpoAddress', '');
    }

    private function dpoEmail(): string
    {
        return $this->getPreference('dpoEmail', '');
    }

    private function registeredUserNames(): string
    {
        return implode(', ', $this->userService->all()
            ->map(static fn (UserInterface $user): string => $user->realName() !== '' ? $user->realName() : $user->userName())
            ->all());
    }

    /**
     * @return list<object{name:string,lastActiveTimestamp:int,inactiveYears:int}>
     */
    private function inactiveUserAccountSummaries(): array
    {
        $oneYearAgo = time() - 365 * 24 * 60 * 60;

        return $this->userService->all()
            ->filter($this->userService->filterInactive($oneYearAgo))
            ->sort($this->userService->sortByLastLogin())
            ->map(static function (UserInterface $user): object {
                $lastActiveTimestamp = max(
                    (int) $user->getPreference(UserInterface::PREF_TIMESTAMP_REGISTERED),
                    (int) $user->getPreference(UserInterface::PREF_TIMESTAMP_ACTIVE)
                );

                return (object) [
                    'name' => $user->realName() !== '' ? $user->realName() : $user->userName(),
                    'lastActiveTimestamp' => $lastActiveTimestamp,
                    'inactiveYears' => (int) floor((time() - $lastActiveTimestamp) / (365 * 24 * 60 * 60)),
                ];
            })
            ->values()
            ->all();
    }

    private function isResponsibleContactName(string $contactName, string $responsibleName): bool
    {
        return $this->normalizedContactName($contactName) !== ''
            && $this->normalizedContactName($contactName) === $this->normalizedContactName($responsibleName);
    }

    private function normalizedContactName(string $name): string
    {
        return strtolower(trim((string) preg_replace('/\s+/', ' ', $name)));
    }

    private function treeContactNotice(string $role, string $contactLink): string
    {
        $roleNotice = match ($role) {
            'genealogy' =>
                /* I18N: %s is a subject pronoun such as “He”, “She”, or “This person”. */
                I18N::translate('%s is additionally responsible for genealogy questions.', $this->responsiblePronoun()),
            'technical' =>
                /* I18N: %s is a subject pronoun such as “He”, “She”, or “This person”. */
                I18N::translate('%s is additionally responsible for technical support.', $this->responsiblePronoun()),
            default =>
                /* I18N: %s is a subject pronoun such as “He”, “She”, or “This person”. */
                I18N::translate('%s is additionally responsible for technical support or genealogy questions.', $this->responsiblePronoun()),
        };

        return $roleNotice . ' ' . $this->contactAvailabilityNotice($contactLink);
    }

    private function administratorContactNotice(string $contactLink): string
    {
        /* I18N: %s is a subject pronoun such as “He”, “She”, or “This person”. */
        $roleNotice = I18N::translate('%s is additionally website administrator and is responsible for managing users and setting the options for this website.', $this->responsiblePronoun());

        return $roleNotice . ' ' . $this->contactAvailabilityNotice($contactLink);
    }

    private function contactAvailabilityNotice(string $contactLink): string
    {
        if (preg_match('/href="([^"]+)"/', $contactLink, $match) !== 1) {
            return I18N::translate('A contact option is available.');
        }

        return I18N::translate('A contact option is available:') . ' <a href="' . e($match[1]) . '" rel="nofollow">' . I18N::translate('open contact form') . '</a>.';
    }

    private function responsiblePronoun(): string
    {
        return match ($this->responsibleSex()) {
            'M' => I18N::translateContext('legal notice pronoun subject', 'He'),
            'F' => I18N::translateContext('legal notice pronoun subject', 'She'),
            default => I18N::translate('This person'),
        };
    }

    private function withThirdCountryTransferFlag(array $service): array
    {
        $service['country'] = (string) ($service['country'] ?? '');
        $countries = $this->uniqueNonEmptyStrings([
            ...($service['countries'] ?? []),
            $service['country'],
        ]);
        $service['countries'] = $countries;
        $service['thirdCountryTransfer'] = count(array_filter(
            $countries,
            fn (string $country): bool => $this->isThirdCountryTransfer($country)
        )) > 0;

        return $service;
    }

    private function isThirdCountryTransfer(string $country): bool
    {
        if (!$this->usesEuPrivacyLaw() || trim($country) === '' || strtolower(trim($country)) === 'local') {
            return false;
        }

        return !$this->isEuEeaCountry($country);
    }

    /**
     * title of this module used in the headings
     *
     * @return string
     */
    private function moduleTitle(): string
    {
        return I18N::translate('Legal Notice and Privacy Policy');;
    }

    /**
     * should a copy right notice be shown?
     *
     * @return bool
     */
    private function showCopyRight(): bool
    {
        return ($this->getPreference('showCopyRight', '0') !== '0');
    }

    private function showEditorialResp(): bool
    {
        return $this->getPreference('showEditorialResp', '0') !== '0';
    }

    /**
     * show copy right start year
     *
     * @return string
     */
    private function copyRightStartYear(): string
    {
        return $this->getPreference('copyRightStartYear', '');
    }

    /**
     * name of holder of copy right
     *
     * @return string
     */
    private function copyRightName(): string
    {
        return $this->getPreference('copyRightName', '');
    }

    /**
     * first name(s) of responsible person
     *
     * @return string
     */
    private function responsibleFirst(): string
    {
        return $this->getPreference('responsibleFirst', '');
    }

    /**
     * surname(s) of responsible person
     *
     * @return string
     */
    private function responsibleSurname(): string
    {
        return $this->getPreference('responsibleSurname', '');
    }

    /**
     * name of responsible person, assuming that the sequence is first name and then last name
     *
     * @return string
     */
    private function responsibleName(): string
    {
        return trim($this->responsibleFirst() . ' ' . $this->responsibleSurname());
    }

    /**
     * sex of responsible person
     *
     * @return string
     */
    private function responsibleSex(): string
    {
        return $this->getPreference('responsibleSex', 'M');
    }

    /**
     * should a gravatar image be shown?
     *
     * @return bool
     */
    private function showGravatar(): bool
    {
        return ($this->getPreference('showGravatar', '0') !== '0');
    }

    /**
     * organization
     *
     * @return string
     */
    private function organization(): string
    {
        return $this->getPreference('organization', '');
    }

    /**
     * additional address line
     *
     * @return string
     */
    private function additionalAddress(): string
    {
        return $this->getPreference('additionalAddress', '');
    }

    /**
     * street name and house number of responsible person
     *
     * @return string
     */
    private function street(): string
    {
        return $this->getPreference('street', '');
    }

    /**
     * city and zip code of responsible person
     *
     * @return string
     */
    private function city(): string
    {
        return $this->getPreference('city', '');
    }

    /**
     * phone number of responsible person
     *
     * @return string
     */
    private function phone(): string
    {
        return $this->getPreference('phone', '');
    }

    /**
     * fax number of responsible person
     *
     * @return string
     */
    private function fax(): string
    {
        return $this->getPreference('fax', '');
    }

    /**
     * E-Mail address of responsible person in two versions
     * - only eMail address
     * - eMail address and additionally parameter for subject and first line of body
     *
     * @param ServerRequestInterface $request
     * @param bool $simpleEmail Optional, use true to force a simple Email address without subject and body
     *
     * @return string
     */
    private function email(ServerRequestInterface $request, bool $simpleEmail = false): string
    {
        $emailAddress = $this->getPreference('email', '');

        if ($emailAddress !== '') {
            if ($simpleEmail || $this->simpleEmail()) {
                $emailLink = '<a href="mailto:' .
                    e($emailAddress) .
                    '" style="background-color:transparent;color:rgb(85,85,85);text-decoration:none;">' .
                    e($emailAddress) .
                    '</a>';
            } else {
                $subject = /* I18N: subject of e-mail */
                    I18N::translate('message via legal notice of site %s', LegalNoticeSupport::getHostName($request));
                if ($this->responsibleSex() == 'M') {
                    $body = /* I18N: first line of body of e-mail using surname */
                        I18N::translate('Dear Mr. %s', $this->responsibleSurname()) . ',';
                } elseif ($this->responsibleSex() == 'F') {
                    $body = /* I18N: first line of body of e-mail using surname */
                        I18N::translate('Dear Mrs. %s', $this->responsibleSurname()) . ',';
                } else {
                    $body = /* I18N: first line of body of e-mail using full name */
                        I18N::translate('Dear %s', $this->responsibleName()) . ',';
                }

                $emailLink = '<a href="mailto:' .
                    e($emailAddress) .
                    '?subject=' .
                    e($subject) .
                    '&amp;body=' .
                    e($body) .
                    '" style="background-color:transparent;color:rgb(85,85,85);text-decoration:none;">' .
                    e($emailAddress) .
                    '</a>';
            }
            return $emailLink;
        } else {
            return '';
        }
    }

    /**
     * should a simple or a more complex E-Mail address of the responsible person be used?
     *
     * @return bool
     */
    private function simpleEmail(): bool
    {
        return ($this->getPreference('simpleEmail', '0') !== '0');
    }

    /**
     * Label for VAT number or other registration number
     *
     * @return string
     */
    private function vatNumberLabel(): string
    {
        return $this->getPreference('vatNumberLabel', '');
    }

    /**
     * VAT number or other registration number
     *
     * @return string
     */
    private function vatNumber(): string
    {
        return $this->getPreference('vatNumber', '');
    }

    /**
     * should the tree contacts be shown
     *
     * @return bool
     */
    private function showTreeContacts(): bool
    {
        return ($this->getPreference('showTreeContacts', '0') !== '0');
    }

    /**
     * should the tree contacts be shown
     *
     * @return bool
     */
    private function showAdministrators(): bool
    {
        return ($this->getPreference('showAdministrators', '0') !== '0');
    }

    private function supervisoryAuthorityName(): string
    {
        return $this->getPreference('supervisoryAuthorityName', '');
    }

    private function supervisoryAuthorityUrl(): string
    {
        return $this->getPreference('supervisoryAuthorityUrl', '');
    }

    /**
     * country of the webtrees server location
     * e.g. Deutschland
     *
     * @return string
     */
    private function hostingCountry(): string
    {
        return $this->getPreference('hostingCountry', '');
    }

    private function privacyPolicyDate(): string
    {
        return match ($this->getPreference('privacyPolicyDateSource', self::PRIVACY_POLICY_DATE_SOURCE_RELEASE)) {
            self::PRIVACY_POLICY_DATE_SOURCE_MANUAL => $this->privacyPolicyManualDate() !== ''
                ? $this->privacyPolicyManualDate()
                : self::CUSTOM_RELEASE_DATE,
            self::PRIVACY_POLICY_DATE_SOURCE_CURRENT => date('Y-m-d'),
            default => self::CUSTOM_RELEASE_DATE,
        };
    }

    private function formattedPrivacyPolicyDate(): string
    {
        $date = $this->privacyPolicyDate();

        if ($date === '') {
            return '';
        }

        return Registry::timestampFactory()->fromString($date, 'Y-m-d')->isoFormat('L');
    }

    private function privacyPolicyManualDate(): string
    {
        return $this->getPreference('privacyPolicyManualDate', '');
    }

    /**
     * @return array<string,string>
     */
    private function legalJurisdictionLabels(): array
    {
        return [
            self::LEGAL_JURISDICTION_EU_EEA => I18N::translate('European Union / European Economic Area (GDPR)'),
            self::LEGAL_JURISDICTION_GERMANY => I18N::translate('Germany (national law)'),
            self::LEGAL_JURISDICTION_AUSTRIA => I18N::translate('Austria (national law)'),
            self::LEGAL_JURISDICTION_SWITZERLAND => I18N::translate('Switzerland (national law)'),
        ];
    }

    private function legalJurisdictionMode(): string
    {
        return $this->getPreference('legalJurisdictionMode', self::LEGAL_JURISDICTION_MODE_AUTOMATIC) === self::LEGAL_JURISDICTION_MODE_MANUAL
            ? self::LEGAL_JURISDICTION_MODE_MANUAL
            : self::LEGAL_JURISDICTION_MODE_AUTOMATIC;
    }

    private function usesLegalJurisdictionOverride(): bool
    {
        return $this->legalJurisdictionMode() === self::LEGAL_JURISDICTION_MODE_MANUAL;
    }

    /**
     * @param array<mixed> $jurisdictions
     * @return list<string>
     */
    private function validatedLegalJurisdictions(array $jurisdictions): array
    {
        $selected = [];

        foreach ($jurisdictions as $jurisdiction) {
            if (is_string($jurisdiction) && in_array($jurisdiction, self::LEGAL_JURISDICTIONS, true)) {
                $selected[$jurisdiction] = true;
            }
        }

        return array_values(array_filter(
            self::LEGAL_JURISDICTIONS,
            static fn (string $jurisdiction): bool => isset($selected[$jurisdiction])
        ));
    }

    /**
     * @return list<string>
     */
    private function configuredLegalJurisdictions(): array
    {
        $stored = trim($this->getPreference('legalJurisdictions', ''));

        return $stored === ''
            ? []
            : $this->validatedLegalJurisdictions(explode(',', $stored));
    }

    /**
     * Infer the default from the factual server location. This is used only
     * in automatic mode and never overrides an administrator's manual choice.
     *
     * @return list<string>
     */
    private function inferredLegalJurisdictions(): array
    {
        $country = $this->canonicalCountryToken($this->hostingCountry());
        $jurisdictions = [];

        if ($this->isEuEeaCountry($country)) {
            $jurisdictions[] = self::LEGAL_JURISDICTION_EU_EEA;
        }

        if ($this->isGermany($country)) {
            $jurisdictions[] = self::LEGAL_JURISDICTION_GERMANY;
        } elseif ($this->isAustria($country)) {
            $jurisdictions[] = self::LEGAL_JURISDICTION_AUSTRIA;
        } elseif ($this->isSwitzerland($country)) {
            $jurisdictions[] = self::LEGAL_JURISDICTION_SWITZERLAND;
        }

        return $jurisdictions;
    }

    /**
     * @return list<string>
     */
    private function selectedLegalJurisdictions(): array
    {
        return $this->usesLegalJurisdictionOverride()
            ? $this->configuredLegalJurisdictions()
            : $this->inferredLegalJurisdictions();
    }

    /**
     * Preserve an earlier manual choice in the form while automatic mode is
     * active. On first use, preselect the jurisdictions inferred from the
     * server location so switching to manual starts with the current result.
     *
     * @return list<string>
     */
    private function legalJurisdictionsForSettings(): array
    {
        $configured = $this->configuredLegalJurisdictions();

        if ($this->usesLegalJurisdictionOverride() || $configured !== []) {
            return $configured;
        }

        return $this->inferredLegalJurisdictions();
    }

    private function hasLegalJurisdiction(string $jurisdiction): bool
    {
        return in_array($jurisdiction, $this->selectedLegalJurisdictions(), true);
    }

    private function usesEuPrivacyLaw(): bool
    {
        return $this->hasLegalJurisdiction(self::LEGAL_JURISDICTION_EU_EEA);
    }

    private function usesGermanPrivacyLaw(): bool
    {
        return $this->hasLegalJurisdiction(self::LEGAL_JURISDICTION_GERMANY);
    }

    private function isEuEeaCountry(string $country): bool
    {
        $country = $this->canonicalCountryToken($country);

        return $this->isGermany($country) || $this->isAustria($country) || in_array($country, self::EU_GDPR_COUNTRIES, true);
    }

    private function isGermany(string $country): bool
    {
        return $this->canonicalCountryToken($country) === 'germany';
    }

    private function isAustria(string $country): bool
    {
        return $this->canonicalCountryToken($country) === 'austria';
    }

    private function isSwitzerland(string $country): bool
    {
        return $this->canonicalCountryToken($country) === 'switzerland';
    }

    /**
     * @return list<string>
     */
    private function legalNoticeLawReferences(): array
    {
        $references = [];

        if ($this->hasLegalJurisdiction(self::LEGAL_JURISDICTION_GERMANY)) {
            $references[] = I18N::translate('Information according to German law Section 5 %s', $this->legalReference('germany', 'ddg'));
        }

        if ($this->hasLegalJurisdiction(self::LEGAL_JURISDICTION_AUSTRIA)) {
            $references[] = I18N::translate('Information according to Austrian law Section 5 (1) %s', $this->legalReference('austria', 'ecg'));
        }

        if ($this->hasLegalJurisdiction(self::LEGAL_JURISDICTION_SWITZERLAND)) {
            $references[] = I18N::translate('Information according to Swiss law Article 3 paragraph 1 letter s %s', $this->legalReference('switzerland', 'uwg'));
        }

        return $references;
    }

    private function legalReference(string $region, string $key): string
    {
        $reference = self::LEGAL_REFERENCES[$region][$key] ?? null;

        if ($reference === null) {
            return '';
        }

        return $reference['abbreviation'] . ' (' . $reference['title'] . ')';
    }

    /**
     * hosting service company name
     * e.g. Strato
     *
     * @return string
     */
    private function hostingCompanyName(): string
    {
        return $this->getPreference('hostingCompanyName', '');
    }

    /**
     * hosting service link (URL)
     * e.g. https://strato.de
     *
     * @return string
     */
    private function hostingCompanyUrl(): string
    {
        return $this->getPreference('hostingCompanyUrl', '');
    }

    /**
     * hosting service link to privacy notice (URL)
     * e.g. https://www.strato.de/datenschutz
     *
     * @return string
     */
    private function hostingPrivacyNotice(): string
    {
        return $this->getPreference('hostingPrivacyNotice', '');
    }

    /**
     * is a Order Processing (Auftragsverarbeitung) agreement used?
     *
     * @return bool
     */
    private function isOrderProcessingUsed(): bool
    {
        return ($this->getPreference('orderProcessing') !== '0');
    }

    /**
     * hosting Auftragsverarbeitung agreement first date
     * e.g. 26.11.2018 um 00:12 Uhr
     *
     * @return string
     */
    private function hostingStartDate(): string
    {
        return $this->formattedAgreementDate($this->getPreference('hostingStartDate', ''));
    }

    /**
     * hosting Auftragsverarbeitung agreement last date
     * e.g. 25.11.2022 um 00:33 Uhr
     *
     * @return string
     */
    private function hostingEndDate(): string
    {
        return $this->formattedAgreementDate($this->getPreference('hostingEndDate', ''));
    }

    private function formattedAgreementDate(string $date): string
    {
        $date = $this->normalizedAgreementDate($date);

        if ($date === '') {
            return '';
        }

        if ($date < '2000-01-01' || $date > date('Y-m-d')) {
            return '';
        }

        return Registry::timestampFactory()->fromString($date, 'Y-m-d')->isoFormat('L');
    }

    /**
     * ordered chapters
     * set default values in case the settings are not stored in the database yet
     *
     * @param ServerRequestInterface $request
     * @return array<object> of ordered objects
     */
    private function getChapters(ServerRequestInterface $request): array
    {
        $order = $this->completeChapterOrder($this->storedChapterOrder());

        $parameters = LegalNoticeSupport::getChapterParameters();
        $chapterTexts = LegalNoticeSupport::getChapterContent(
            LegalNoticeSupport::getHostName($request),
            $this->usesEuPrivacyLaw(),
            $this->usesGermanPrivacyLaw()
        );

        $chaptersList = [];
        foreach ($order as $chapterKey) {
            $parameter = $parameters[$chapterKey];
            $chapterText = $chapterTexts[$chapterKey];
            if (count($chapterText) > 0) {
                $chapterObj = new Chapter(
                    $chapterKey,
                    $parameter['id'],
                    $parameter['heading'],
                    $parameter['level'],
                    $parameter['link'],
                    $this->getPreference('status-' . $chapterKey, 'on') == 'on',
                    $chapterText['contentIWe'],
                    ($chapterText['contentIWe'] ? ($this->useSingularStyle($request) ? $chapterText['contentI'] : $chapterText['contentWe']) : $chapterText['content'])
                );
                $chaptersList[$chapterKey] = $chapterObj;
            }
        }
        return $chaptersList;
    }

    /**
     * is a specific chapter enabled?
     *
     * @param string $chapterKey
     * @param ServerRequestInterface $request
     * @return bool
     */
    private function isChapterEnabled(string $chapterKey, ServerRequestInterface $request): bool
    {
        $enabled = false;
        $chapters = $this->getChapters($request);
        foreach ($chapters as $chapter) {
            if ($chapter->getKey() == $chapterKey) {
                $enabled = $chapter->getEnabled();
            }
        }
        return $enabled;
    }

    /**
     * is the I style used (true) or the We style (false)?
     *
     * @param ServerRequestInterface $request
     * @return bool
     */
    public function useSingularStyle(ServerRequestInterface $request): bool
    {
        return $this->organization() === '' && count($this->userService->administrators()) <= 1;
    }
};
