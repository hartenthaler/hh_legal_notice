<?php

/**
 * Run against a separate webtrees checkout with its Composer dependencies:
 * php tests/privacy-notices.php /path/to/webtrees
 * Uses in-memory module fixtures and an in-memory SQLite database; no installed database is accessed.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\ModuleMapAutocompleteInterface;
use Fisharebest\Webtrees\Module\ModuleMapLinkInterface;
use Fisharebest\Webtrees\Module\ModuleMapProviderInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\View;
use Hartenthaler\Webtrees\Module\LegalNotice\Chapter;
use Hartenthaler\Webtrees\Module\LegalNotice\LegalNoticeFooterModule;

require rtrim($argv[1] ?? '', '/\\') . '/vendor/autoload.php';
require __DIR__ . '/../LegalNoticeFooterModule.php';
require __DIR__ . '/../src/Chapter.php';
require __DIR__ . '/../src/Internationalization/MoreI18N.php';

Registry::container(new Fisharebest\Webtrees\Container());
Registry::cache(new Fisharebest\Webtrees\Factories\CacheFactory());
$moduleCollection = (new ReflectionMethod(ModuleService::class, 'all'))->getReturnType()->getName();
Registry::cache()->array()->remember('all-modules', static fn () => new $moduleCollection([
    new Fisharebest\Webtrees\Module\LanguageEnglishGreatBritain(),
]));
I18N::init('en-GB');
View::registerNamespace('privacy-test', __DIR__ . '/../resources/views/');
$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    $checks++;
};

class PrivacyTestProvider extends AbstractModule
{
    public int $calls = 0;
    public bool $throwTitle = false;

    public function __construct(private mixed $notices) {}

    public function title(): string
    {
        if ($this->throwTitle) {
            throw new RuntimeException('Broken metadata');
        }

        return '<b>' . $this->name() . '</b>';
    }

    public function privacyNotices(): mixed
    {
        $this->calls++;

        if ($this->notices instanceof Throwable) {
            throw $this->notices;
        }

        return $this->notices;
    }
}

$provider = static function (string $name, mixed $notices, bool $enabled = true): PrivacyTestProvider {
    $provider = new PrivacyTestProvider($notices);
    $provider->setName($name);
    $provider->setEnabled($enabled);

    return $provider;
};
$collect = static function (array $providers): array {
    Registry::cache(new Fisharebest\Webtrees\Factories\CacheFactory());
    $collection = (new ReflectionMethod(ModuleService::class, 'all'))->getReturnType()->getName();
    Registry::cache()->array()->remember('all-modules', static fn () => new $collection($providers));
    $module = (new ReflectionClass(LegalNoticeFooterModule::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty($module, 'moduleService'))->setValue($module, new ModuleService());
    $method = new ReflectionMethod($module, 'modulePrivacyNotices');
    $result = $method->invoke($module);

    if ($method->invoke($module) !== $result) {
        throw new RuntimeException('Cache changed returned notices');
    }

    return $result;
};
$a = $provider('dna-a', ['personal_data' => [
    ['category_id' => ' Genetic-Data ', 'name' => '<script>DNA</script>', 'description' => '<em>Local matches</em>', 'data' => ['<img src=x>', 'Shared segments', 'Shared segments']],
    ['name' => 'Unspecified', 'description' => 'First entry'],
    ['name' => 'Unspecified', 'description' => 'Second entry'],
    ['name' => 'Account extras', 'data' => 'One scalar value'],
    ['description' => 'Missing name'], ['name' => ' '], 'invalid entry',
]]);
$b = $provider('dna-b', ['personal_data' => [
    ['category_id' => 'GENETIC-DATA', 'name' => 'DNA results', 'special_category' => true, 'description' => 'Second module', 'data' => ['Haplogroups']],
    ['name' => 'Unspecified', 'description' => 'Other module'],
]]);
$disabled = $provider('disabled', ['personal_data' => [['name' => 'Should not appear']]], false);
$result = $collect([$a, $b, $disabled,
    $provider('broken', new Error('Provider failed')),
    $provider('wrong-return', 'text'),
    $provider('wrong-list', ['personal_data' => 'text']),
]);
$categories = $result['personal_data'];
$check(count($categories) === 4, 'Merge shared IDs, keep independent module categories and ignore malformed entries');
$genetic = $categories[0];
$check($genetic['special_category'] === true, 'Any special report promotes the entire category');
$check(count($genetic['usages']) === 2, 'Keep every reporting module');
$check($genetic['names'] === ['<script>DNA</script>', 'DNA results'], 'Keep distinct category names');
$check($genetic['usages'][0]['data'] === ['<img src=x>', 'Shared segments'], 'Deduplicate data values');
$check(count($categories[1]['usages']) === 2, 'Keep distinct descriptions of the same module/category');
$check($categories[2]['usages'][0]['data'] === ['One scalar value'], 'Normalize scalar data');
$check($disabled->calls === 0 && $a->calls === 1, 'Skip disabled modules and cache provider calls');
$single = $collect([$provider('single', ['personal_data' => ['name' => 'One category', 'special_category' => '1']])]);
$check(count($single['personal_data']) === 1 && $single['personal_data'][0]['special_category'], 'Accept one associative category and numeric true compatibility');
$unicode = $collect([
    $provider('unicode-a', ['personal_data' => [['category_id' => 'GÉNÉTIQUE', 'name' => 'First']]]),
    $provider('unicode-b', ['personal_data' => [['category_id' => 'génétique', 'name' => 'Second']]]),
]);
$check(count($unicode['personal_data']) === 1 && count($unicode['personal_data'][0]['usages']) === 2, 'Compare non-ASCII category IDs case-insensitively');
$legacy = $collect([$provider('legacy', [
    'third_party_services' => ['name' => 'Example', 'url' => 'https://example.org', 'data' => 'Identifier'],
    'security_measures' => 'Local encryption',
])]);
$check($legacy['personal_data'] === [], 'Existing providers need not report personal data');
$check(count($legacy['third_party_services']) === 1 && $legacy['security_measures'] === ['Local encryption'], 'Preserve legacy services and security-measure handling');

$govProviders = [
    $provider('external-places', ['third_party_services' => [
        'service_id' => 'gov', 'name' => 'GOV', 'url' => 'https://gov.genealogy.net/',
        'privacy_url' => 'https://www.genealogy.net/impressum/',
        'description' => 'External place lookup', 'data' => ['Place identifiers'],
    ]]),
    $provider('cft', ['third_party_services' => [
        'service_id' => 'genealogy-net-gov', 'name' => 'GOV (genealogy.net)',
        'url' => 'https://gov.genealogy.net/',
        'description' => 'Chart hierarchy lookup', 'data' => ['Event date'],
    ]]),
    $provider('legacy-gov', ['third_party_services' => [
        'name' => 'GOV (genealogy.net)', 'url' => 'https://gov.genealogy.net',
        'description' => 'Legacy usage', 'data' => ['Historical hierarchy'],
    ]]),
];
$govResult = $collect($govProviders)['third_party_services'];
$check(count($govResult) === 1, 'Merge GOV IDs and URL-only legacy reports');
$gov = $govResult[0];
$check($gov['service_id'] === 'gov' && $gov['name'] === 'GOV' && $gov['names'] === ['GOV'], 'Use one canonical GOV identity');
$check($gov['privacy_urls'] === ['https://www.compgen.de/datenschutzerklaerung/'], 'Replace obsolete GOV privacy links');
$check(count($gov['usages']) === 3, 'Retain every reporting module usage');
$check(count($gov['descriptions']) === 3 && count($gov['data']) === 3, 'Retain all GOV descriptions and data');
$reversedGov = $collect(array_reverse($govProviders))['third_party_services'];
$check(count($reversedGov) === 1 && $reversedGov[0]['names'] === ['GOV'], 'GOV identity does not depend on provider order');
$distinctGov = $collect([
    $govProviders[0],
    $provider('unrelated-domain', ['third_party_services' => [
        'name' => 'GOV', 'url' => 'https://unrelated.example/',
    ]]),
    $provider('explicit-other', ['third_party_services' => [
        'service_id' => 'other-service', 'name' => 'Other', 'url' => 'https://gov.genealogy.net/',
    ]]),
    $provider('lookalike', ['third_party_services' => [
        'service_id' => 'genealogy-net-gov', 'name' => 'GOV', 'url' => 'https://gov.genealogy.net.example.invalid/',
    ]]),
])['third_party_services'];
$check(count($distinctGov) === 4, 'Do not fold names, unrelated domains or other explicit IDs into GOV');
$govHtml = view('privacy-test::page/sections/third-party-services', [
    'thirdPartyServices' => $govResult, 'trackingServices' => [], 'chapters' => [],
    'chapter' => new Chapter('ThirdPartyServices', 12, 'Third-party services', 2, 1, true, false, []),
    'moduleName' => 'privacy-test', 'useEuPrivacyLaw' => false,
]);
$check(!str_contains($govHtml, 'GOV (genealogy.net)') && !str_contains($govHtml, 'genealogy.net/impressum'), 'Render only the canonical GOV name and privacy link');
$check(str_contains($govHtml, 'External place lookup') && str_contains($govHtml, 'Chart hierarchy lookup') && str_contains($govHtml, 'Legacy usage'), 'Render all merged module usage descriptions');

// Map providers: real core modules and unknown custom modules.
class PrivacyTestMap extends PrivacyTestProvider implements ModuleMapProviderInterface
{
    public mixed $layers = [];

    public function leafletJsTileLayers(): array
    {
        return $this->layers instanceof Throwable ? throw $this->layers : $this->layers;
    }
}
class PrivacyTestMapLink extends PrivacyTestProvider implements ModuleMapLinkInterface
{
    public function mapLink(Fisharebest\Webtrees\Fact $fact): string
    {
        return '';
    }
}
$db = new DB();
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
$db->setAsGlobal();
DB::connection()->getSchemaBuilder()->create('module_setting', static function ($table): void {
    $table->string('module_name');
    $table->string('setting_name');
    $table->text('setting_value');
});
$named = static function (AbstractModule $module, string $name): AbstractModule {
    $module->setName($name);
    $module->setEnabled(true);

    return $module;
};
$maps = static function (array $modules, string $additional = '', string $group = 'map') use ($named): array {
    Registry::cache(new Fisharebest\Webtrees\Factories\CacheFactory());
    $collection = (new ReflectionMethod(ModuleService::class, 'all'))->getReturnType()->getName();
    Registry::cache()->array()->remember('all-modules', static fn () => new $collection($modules));
    $module = (new ReflectionClass(LegalNoticeFooterModule::class))->newInstanceWithoutConstructor();
    $module->setName('_hh_legal_notice_');
    DB::table('module_setting')->delete();
    foreach (['additionalThirdPartyServices' => $additional, 'legalJurisdictionMode' => 'manual', 'legalJurisdictions' => 'eu-eea'] as $name => $value) {
        DB::table('module_setting')->insert(['module_name' => $module->name(), 'setting_name' => $name, 'setting_value' => $value]);
    }
    (new ReflectionProperty(LegalNoticeFooterModule::class, 'moduleService'))->setValue($module, new ModuleService());
    $call = static fn (string $method, mixed ...$arguments): mixed => (new ReflectionMethod(LegalNoticeFooterModule::class, $method))->invoke($module, ...$arguments);
    $services = array_values(array_filter(
        $call('thirdPartyServices', null, new Fisharebest\Webtrees\GuestUser()),
        static fn (array $service): bool => ($service['group'] ?? '') === $group
    ));

    return [$services, $call('incompleteServiceNames')];
};
$renderServices = static fn (array $services, bool $embedsMaps = true): string => view('privacy-test::page/sections/third-party-services', [
    'thirdPartyServices' => $services, 'trackingServices' => [], 'chapters' => [],
    'chapter' => new Chapter('ThirdPartyServices', 12, 'Third-party services', 2, 1, true, false, []),
    'moduleName' => 'privacy-test', 'useEuPrivacyLaw' => true, 'embedsMaps' => $embedsMaps,
]);

$osm = $named(new Fisharebest\Webtrees\Module\OpenStreetMap(), 'openstreetmap');
$osmLink = $named(new Fisharebest\Webtrees\Module\MapLinkOpenStreetMap(), 'map-link-openstreetmap');
[$services, $incomplete] = $maps([$osm, $osmLink]);
$check(array_column($services, 'operators') === [['OpenStreetMap Foundation'], ['FOSSGIS e.V.'], ['OpenStreetMap France']], 'List the three OpenStreetMap operators once each');
$check(array_map(static fn (array $service): int => count($service['hosts']), $services) === [1, 1, 1] && str_ends_with($services[1]['hosts'][0], 'tile.openstreetmap.de'), 'Assign each tile server to its operator');
$check(array_column($services, 'thirdCountryTransfer') === [true, false, false], 'Only the OpenStreetMap Foundation is a third-country recipient');
$check($incomplete === [], 'Known map modules are complete');
$osmHtml = $renderServices($services);
$check(str_contains($osmHtml, 'Operator: FOSSGIS e.V.') && str_contains($osmHtml, 'tile.openstreetmap.fr'), 'Render operator and server');
$check(substr_count($osmHtml, 'only when you open a page containing a map') === 1, 'Explain the transfer once for all map providers');
[$services] = $maps([$osmLink]);
$linkHtml = $renderServices($services, false);
$check(!str_contains($linkHtml, 'Your browser loads the maps') && !str_contains($linkHtml, 'can be displayed') && !str_contains($linkHtml, 'Map display settings'), 'Do not claim embedded maps if there are only map links');
$check(substr_count($linkHtml, 'contains links to maps from OpenStreetMap') === 1 && str_contains($linkHtml, '<li>Coordinates of the selected place</li>'), 'Describe a map link');
$check(substr_count($osmHtml, 'contains links to maps from') === 1 && substr_count($osmHtml, 'can be displayed on this website') === 3, 'Describe both usages in one entry');
$bothModule = $named(new class ([]) extends PrivacyTestMap implements ModuleMapLinkInterface {
    public function mapLink(Fisharebest\Webtrees\Fact $fact): string { return ''; }
}, 'Both');
[$services] = $maps([$bothModule]);
$check(count($services) === 1 && $services[0]['map_usages'] === ['embedded', 'linked'], 'Merge both usages of one unknown module');
$check(count($services) === 1 && $services[0]['hosts'] === [], 'A map link does not contact tile servers');

// Without an API key, the core module throws an exception.
$ownServices = array_filter((new ReflectionClass(LegalNoticeFooterModule::class))->getConstants(), static fn (mixed $value, string $name): bool => str_ends_with($name, '_SERVICE') && is_array($value), ARRAY_FILTER_USE_BOTH);
$serverSide = array_keys(array_filter($ownServices, static fn (array $service): bool => in_array('IP address of the web server', $service['data'], true)));
sort($serverSide);
$check($serverSide === ['GITHUB_VERSION_CHECK_SERVICE', 'WEBTREES_VERSION_CHECK_SERVICE'], 'Only version checks transfer the IP address of the web server');
$check(count(array_filter($ownServices, static fn (array $service): bool => in_array('IP address of the visitor', $service['data'], true))) === count($ownServices) - 2, 'All other own services name the IP address of the visitor');
$requestHtml = $renderServices([$ownServices['GITHUB_VERSION_CHECK_SERVICE'], ['name' => 'Other module', 'url' => 'https://other.example/', 'country' => '', 'data' => ['IP addresses']]]);
$check(str_contains($requestHtml, '<li>IP address of the web server</li>') && str_contains($requestHtml, '<li>IP addresses</li>'), 'Render whose IP address is transferred and keep the label used by other modules');

$google = $named(new Fisharebest\Webtrees\Module\GoogleMaps(), 'google-maps');
[$services] = $maps([$google]);
$check(count($services) === 1 && $services[0]['hosts'] === [], 'Keep a known provider that cannot supply its tile layers');

$map = $named(new PrivacyTestMap([]), 'Regional map');
$map->layers = [(object) ['url' => 'https://{s}.tiles.example.org/{z}/{x}/{y}.png'], ['url' => '/local/{z}/{x}/{y}.png'], (object) []];
$link = $named(new PrivacyTestMapLink(null), 'Regional link');
$broken = $named(new PrivacyTestMap(new Error('Broken')), 'Broken map');
$broken->throwTitle = true;
$broken->layers = new Error('Broken layers');
[$services, $incomplete] = $maps([$map, $link, $broken]);
$check($incomplete === ['Regional map', 'Broken map', 'Regional link'] && count($services) === 3, 'List unknown map modules by title and survive broken modules');
$check($services[2]['hosts'] === ['*.tiles.example.org'] && $services[2]['thirdCountryTransfer'] === false, 'Read the tile servers of unknown providers without assuming a country');
$unknownHtml = $renderServices($services);
$check(substr_count($unknownHtml, 'not specified') === 6 && !str_contains($unknownHtml, 'href=""'), 'Render missing URL and country without an empty link');
[$services, $incomplete] = $maps([$map], 'regional MAP | https://example.org/ | Norway');
$check(count($services) === 1 && $services[0]['urls'] === ['https://example.org/'] && $services[0]['countries'] === ['Norway'] && $incomplete === [], 'Complete an unknown provider from the settings');
class PrivacyTestPlaceSearch extends PrivacyTestProvider implements ModuleMapAutocompleteInterface
{
    public function searchPlaceNames(string $place): array
    {
        throw new RuntimeException('Must not be called');
    }
}
$gazetteers = [
    $named(new Fisharebest\Webtrees\Module\GeonamesAutocomplete(), 'geonames'),
    $named(new Fisharebest\Webtrees\Module\OpenRouteServiceAutocomplete(), 'openrouteservice'),
    $named(new PrivacyTestPlaceSearch(null), 'Other gazetteer'),
];
[$services, $incomplete] = $maps($gazetteers, '', 'place-search');
$check(array_column($services, 'operators') === [['Unxos GmbH'], ['HeiGIT gGmbH'], []] && $incomplete === ['Other gazetteer'], 'List known and unknown place-search modules');
$check(array_column($services, 'thirdCountryTransfer') === [true, false, false], 'Only GeoNames is a third-country recipient');
$placeHtml = $renderServices($services, false);
$check(substr_count($placeHtml, 'Your IP address is not transmitted.') === 1 && substr_count($placeHtml, '<li>IP address of the web server</li>') === 3 && !str_contains($placeHtml, 'IP address of the visitor'), 'Explain that the web server sends the query');
$check(str_contains($placeHtml, 'Information from the provider:') && str_contains($placeHtml, 'href="https://www.geonames.org/export#terms"') && str_contains($osmHtml, 'href="https://www.openstreetmap.fr/mentions-legales/"'), 'Link the information of providers without a privacy notice');
$check(!str_contains($osmHtml, 'Place search'), 'Omit the group without a place-search module');

$esri = $named(new Fisharebest\Webtrees\Module\EsriMaps(), 'esri-maps');
[$services] = $maps([$osm, $esri], "Esri | https://www.esri.com | United States");
$check(array_column($services, 'name') === ['Esri/ArcGIS', 'OpenStreetMap', 'OpenStreetMap Deutschland', 'OpenStreetMap France'], 'Consolidate Esri and ArcGIS and sort the services by name');
$check($services[0]['urls'] === ['https://www.arcgis.com/'] && $services[0]['countries'] === ['United States'] && $services[0]['hosts'] === ['server.arcgisonline.com'], 'Use one URL for Esri and keep the tile server');

$reports = static fn (string $name, array $services): AbstractModule => $named(new PrivacyTestProvider(['third_party_services' => $services]), $name);
$all = [
    $named(new Fisharebest\Webtrees\Module\GoogleMaps(), 'google-maps'),
    $named(new Fisharebest\Webtrees\Module\HereMaps(), 'here-maps'),
    $esri, $osm, $gazetteers[0],
    $reports('Maps', [
        ['service_id' => 'google', 'name' => 'Google™ maps', 'url' => 'https://maps.google.com', 'country' => 'United States', 'group' => 'other', 'description' => 'Google use'],
        ['service_id' => 'here', 'name' => 'Here maps', 'url' => 'https://www.here.com', 'country' => 'Netherlands'],
        ['service_id' => 'esri-arcgis', 'name' => 'Esri/ArcGIS', 'url' => 'https://www.esri.com', 'country' => 'United States'],
        ['service_id' => 'osm', 'name' => 'OpenStreetMap™', 'url' => 'https://openstreetmap.org', 'country' => 'United Kingdom'],
        ['service_id' => 'nominatim', 'name' => 'Nominatim / OpenStreetMap', 'url' => 'https://nominatim.openstreetmap.org/', 'country' => 'United Kingdom'],
        ['service_id' => 'geo', 'name' => 'GeoNames', 'url' => 'https://www.geonames.org/', 'country' => 'International'],
        ['service_id' => 'factgrid', 'name' => 'FactGrid', 'url' => 'https://database.factgrid.de/', 'country' => 'Germany'],
    ]),
    $reports('DNA', [
        ['service_id' => 'github', 'name' => 'GitHub', 'url' => 'https://github.com/YFullTeam', 'country' => 'United States', 'description' => 'Haplogroup trees', 'data' => ['Server request']],
        ['name' => 'FactGrid', 'url' => 'https://database.factgrid.de', 'country' => 'Germany'],
    ]),
];
[$mapServices] = $maps($all);
$check(array_column($mapServices, 'name') === ['Esri/ArcGIS', 'Google™ maps', 'Here maps', 'OpenStreetMap', 'OpenStreetMap Deutschland', 'OpenStreetMap France'], 'Merge map services reported with other IDs and URLs');
$check($mapServices[1]['urls'] === ['https://www.google.com/maps'] && count($mapServices[1]['usages']) === 1, 'Prefer the known URL and keep the reported use');
[$geo] = $maps($all, '', 'place-search');
$check(count($geo) === 1 && $geo[0]['countries'] === ['Switzerland'], 'Drop a placeholder if the country is known');
[$other] = $maps($all, '', '');
$check(array_column($other, 'name') === ['FactGrid', 'GitHub', 'Nominatim / OpenStreetMap', 'webtrees update server'], 'List every other service once and keep distinct services apart');
$check($other[0]['urls'] === ['https://database.factgrid.de/'], 'List equivalent URLs once');
$otherHtml = $renderServices([...$other, ...$mapServices]);
$check(substr_count($otherHtml, 'webtrees may contact GitHub') === 1 && substr_count($otherHtml, 'Haplogroup trees') === 1 && str_contains($otherHtml, '<li>IP address of the web server</li>'), 'Describe GitHub once with its own data and the use by modules');
$check(preg_match('/This may apply.*?<\/p>/s', $otherHtml, $transfer) === 1 && str_contains($transfer[0], '<strong>Esri/ArcGIS</strong>, <strong>GitHub</strong>, <strong>Google™ maps</strong>, <strong>Nominatim / OpenStreetMap</strong>, <strong>OpenStreetMap</strong>.'), 'List each third-country service once');

$reporting = $named(new PrivacyTestMap(['third_party_services' => [
    'name' => 'Reported', 'url' => 'https://reported.example/', 'group' => 'map', 'operator' => 'Example e.V.', 'host' => ['a.example', 'b.example'],
]]), 'Reporting map');
[$services, $incomplete] = $maps([$reporting]);
$check(count($services) === 1 && $services[0]['name'] === 'Reported' && $incomplete === [], 'Do not repeat modules that report their service');
$check($services[0]['operators'] === ['Example e.V.'] && $services[0]['hosts'] === ['a.example', 'b.example'], 'Accept operator and host reported by other modules');

$chapter = new Chapter('DataCategories', 10, 'Data categories', 2, 1, true, false, []);
$render = static function (bool $specialEnabled) use ($categories, $chapter): string {
    $sensitive = new Chapter('SensitiveData', 11, 'Special categories', 3, 10, $specialEnabled, false, []);

    return view('privacy-test::page/sections/data-categories', [
        'modulePersonalData' => $categories, 'chapters' => [$sensitive], 'chapter' => $chapter,
        'moduleName' => 'privacy-test', 'sensitiveDataYears' => 0, 'minorProtectionAge' => 0,
        'useEuPrivacyLaw' => false, 'useGermanPrivacyLaw' => false,
    ]);
};
$html = $render(true);
$check(substr_count($html, 'DNA results') === 1, 'Special category rendered once');
$check(strpos($html, 'Special categories</h4>') < strpos($html, 'DNA results'), 'Special category under sensitive subsection');
$check(strpos($html, 'Account extras') < strpos($html, 'Special categories</h4>'), 'Ordinary category under general section');
$check(!str_contains($html, '<script>') && !str_contains($html, '<img src=x>') && !str_contains($html, '<em>'), 'Escape category, data and description HTML');
$check(str_contains($html, '&lt;b&gt;dna-a&lt;/b&gt;'), 'Escape module title HTML');
$fallback = $render(false);
$check(substr_count($fallback, 'DNA results') === 1 && !str_contains($fallback, 'Special categories</h4>'), 'Fallback retains special data without disabled heading');
$check(str_contains($fallback, 'special category of personal data'), 'Fallback explicitly labels special category');
$check(str_contains($html, 'hh-legal-notice-section'), 'Retain scoped heading class');

// Metadata and normalization failures are part of the optional provider boundary.
$badTitle = $provider('bad-title', ['personal_data' => [['name' => 'Discard me']]]);
$badTitle->throwTitle = true;
$badData = $provider('bad-data', ['personal_data' => [['name' => 'Discard too', 'data' => [new class implements Stringable {
    public function __toString(): string { throw new RuntimeException('Broken string conversion'); }
}]]]]);
$robust = $collect([$badTitle, $badData, $provider('good', ['personal_data' => [['name' => 'Survives']]])]);
$check(count($robust['personal_data']) === 1 && $robust['personal_data'][0]['name'] === 'Survives', 'Optional providers cannot break collection through metadata or normalization');
$translations = (new ReflectionClass(LegalNoticeFooterModule::class))->newInstanceWithoutConstructor()->customTranslations('de');
$check(($translations['Data stored or processed:'] ?? '') === 'Gespeicherte oder verarbeitete Daten:', 'Load the new German strings from the compiled module catalog');

echo $checks, " privacy-notice integration checks passed\n";
