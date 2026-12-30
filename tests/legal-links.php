<?php

/**
 * Run against a separate webtrees checkout with its Composer dependencies:
 * php tests/legal-links.php /path/to/webtrees
 * Uses an in-memory SQLite database for the module settings; no installed database is accessed.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

use Aura\Router\RouterContainer;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Module\LanguageEnglishGreatBritain;
use Fisharebest\Webtrees\Module\LanguageGerman;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ModuleService;
use Hartenthaler\Webtrees\Module\LegalNotice\LegalNoticeFooterModule;
use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ServerRequestInterface;

$webtrees = rtrim($argv[1] ?? '', '/\\');
require $webtrees . '/vendor/autoload.php';
require __DIR__ . '/../LegalNoticeFooterModule.php';
require __DIR__ . '/../src/Chapter.php';
require __DIR__ . '/../src/LegalNoticeSupport.php';
require __DIR__ . '/../src/Internationalization/MoreI18N.php';

$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    $checks++;
};

// The services webtrees provides on every request: container, cache, factories, language.
Registry::container(new Fisharebest\Webtrees\Container());
Registry::cache(new Fisharebest\Webtrees\Factories\CacheFactory());
Registry::routeFactory(new Fisharebest\Webtrees\Factories\RouteFactory());
$moduleCollection = (new ReflectionMethod(ModuleService::class, 'all'))->getReturnType()->getName();
Registry::cache()->array()->remember('all-modules', static fn () => new $moduleCollection([new LanguageEnglishGreatBritain()]));
I18N::init('en-GB');

// Module settings and administrators are read from the database: an empty one in memory.
$db = new DB();
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
$db->setAsGlobal();
$schema = DB::connection()->getSchemaBuilder();
$schema->create('module_setting', static function ($table): void {
    $table->string('module_name');
    $table->string('setting_name');
    $table->text('setting_value');
});
$schema->create('user', static function ($table): void {
    $table->integer('user_id');
    $table->string('user_name');
    $table->string('real_name');
    $table->string('email');
    $table->string('password');
});
$schema->create('user_setting', static function ($table): void {
    $table->integer('user_id');
    $table->string('setting_name');
    $table->string('setting_value');
});

// The route "module" as webtrees registers it, and a request for a website in a subfolder.
$router = new RouterContainer('/webtrees');
$router->getMap()->get('module', '/module/{module}/{action}{/tree}');
Registry::container()->set(RouterContainer::class, $router);
$request = static fn (bool $pretty): ServerRequestInterface => (new ServerRequest('GET', 'https://example.org/webtrees/'))
    ->withAttribute('base_url', 'https://example.org/webtrees')
    ->withAttribute('rewrite_urls', $pretty);
Registry::container()->set(ServerRequestInterface::class, $request(false));

$module = new LegalNoticeFooterModule();
$module->setName('_hh_legal_notice_');
$setting = static function (string $name, string $value) use ($module): void {
    DB::table('module_setting')->where('module_name', '=', $module->name())->where('setting_name', '=', $name)->delete();
    DB::table('module_setting')->insert(['module_name' => $module->name(), 'setting_name' => $name, 'setting_value' => $value]);
};

// Legal notice and privacy policy on one page
$links = $module->legalLinks();
$check(count($links) === 1 && array_keys($links[0]) === ['types', 'title', 'url'], 'One entry with types, title and url');
$check($links[0]['types'] === ['imprint', 'privacy'], 'The page covers legal notice and privacy policy by default');
$check($links[0]['title'] === 'Legal Notice and Privacy Policy', 'The title names both parts');
$check($links[0]['url'] === 'https://example.org/webtrees/index.php?route=%2Fwebtrees%2Fmodule%2F_hh_legal_notice_%2FPage', 'Absolute URL without a tree: ' . $links[0]['url']);

// Pretty URLs
Registry::container()->set(ServerRequestInterface::class, $request(true));
$check($module->legalLinks()[0]['url'] === 'https://example.org/webtrees/module/_hh_legal_notice_/Page', 'Absolute pretty URL without a tree');

// The footer uses the same title
$footerTitle = (new ReflectionMethod($module, 'pageLinkTitle'))->invoke($module, $request(true));
$check($footerTitle === $links[0]['title'], 'Footer and legalLinks() share one title');

// Chapter "Data protection" switched off: legal notice only
$setting('status-DataProtection', 'off');
$links = $module->legalLinks();
$check($links[0]['types'] === ['imprint'], 'Without the chapter, the page is a legal notice only');
$check($links[0]['title'] === 'Legal Notice', 'Without the chapter, the title names the legal notice only');
$setting('status-DataProtection', 'on');
$check($module->legalLinks()[0]['types'] === ['imprint', 'privacy'], 'Switching the chapter on again restores the type');

// The title follows the current language
Registry::cache(new Fisharebest\Webtrees\Factories\CacheFactory());
Registry::cache()->array()->remember('all-modules', static fn () => new $moduleCollection([new LanguageEnglishGreatBritain(), new LanguageGerman(), $module]));
I18N::init('de');
$german = $module->customTranslations('de');
$title = $module->legalLinks()[0]['title'];
$check($title === $german['Legal Notice'] . ' ' . $german['and Privacy Policy'] && $title !== $links[0]['title'], 'The title is translated: ' . $title);
$check(strip_tags($title) === $title, 'The title is plain text');
I18N::init('en-GB');

// The contract of consumers: public, callable, no required parameters
$method = new ReflectionMethod($module, 'legalLinks');
$check(is_callable([$module, 'legalLinks']) && $method->getNumberOfRequiredParameters() === 0, 'Public method without required parameters');

echo $checks, " legal-links checks passed\n";
