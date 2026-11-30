<?php

/**
 * Run against a separate webtrees checkout with its Composer dependencies:
 * php tests/privacy-notices.php /path/to/webtrees
 * Uses in-memory module fixtures; no installed database is accessed.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Module\AbstractModule;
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
I18N::init('en');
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
