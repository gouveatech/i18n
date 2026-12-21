<?php

declare(strict_types=1);

/**
 * Homologates an installed copy of gouveatech/i18n through its public API only.
 * Usage: php scripts/release-homologation.php /path/to/consumer/vendor/autoload.php
 *
 * Runs with or without ext-intl: with intl it checks plural rules and localized formatting; without it, it
 * checks that every intl-only operation fails with IntlExtensionRequiredException while translation works.
 */

use GouveaTech\I18n\Catalog\ArrayCatalogLoader;
use GouveaTech\I18n\Catalog\FileCatalogLoader;
use GouveaTech\I18n\Exception\IntlExtensionRequiredException;
use GouveaTech\I18n\Exception\InvalidCatalogException;
use GouveaTech\I18n\Exception\InvalidLocaleException;
use GouveaTech\I18n\Exception\InvalidTranslationParameterException;
use GouveaTech\I18n\Exception\MissingTranslationException;
use GouveaTech\I18n\Exception\TenantLocaleUnavailableException;
use GouveaTech\I18n\Formatting\ExactMoneyFormatter;
use GouveaTech\I18n\Formatting\IntlLocalizedFormatter;
use GouveaTech\I18n\Integration\Multitenant\TenantLocaleScope;
use GouveaTech\I18n\Integration\Mvc\TemplateTranslations;
use GouveaTech\I18n\Integration\Validator\ValidatorMessages;
use GouveaTech\I18n\Locale\AcceptLanguageNegotiator;
use GouveaTech\I18n\Locale\LocaleContext;
use GouveaTech\I18n\Locale\LocaleNormalizer;
use GouveaTech\I18n\Translation\MissingTranslationBehavior;
use GouveaTech\I18n\Translation\Translator;
use GouveaTech\I18n\Translation\TranslatorConfig;

$autoload = $argv[1] ?? '';
if (!is_string($autoload) || !is_file($autoload)) {
    fwrite(STDERR, "Usage: php scripts/release-homologation.php /path/to/vendor/autoload.php\n");
    exit(2);
}
require $autoload;

$intl = extension_loaded('intl');
$passed = 0;
$failures = [];

function check(string $name, bool $condition): void
{
    global $passed, $failures;
    if ($condition) {
        $passed++;
        return;
    }
    $failures[] = $name;
}

/** @param class-string<Throwable> $expected */
function throws(string $expected, callable $operation): bool
{
    try {
        $operation();
    } catch (Throwable $exception) {
        return $exception instanceof $expected;
    }
    return false;
}

$work = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-i18n-homologation-' . bin2hex(random_bytes(4));
$write = static function (string $relative, string $contents) use ($work): void {
    $path = $work . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0700, true);
    }
    file_put_contents($path, $contents);
};

try {
    // Autoload: every public class resolves through PSR-4 or the authoritative classmap.
    foreach ([Translator::class, TranslatorConfig::class, FileCatalogLoader::class, ArrayCatalogLoader::class, LocaleContext::class,
        AcceptLanguageNegotiator::class, IntlLocalizedFormatter::class, ExactMoneyFormatter::class, ValidatorMessages::class,
        TemplateTranslations::class, TenantLocaleScope::class] as $class) {
        check('autoload ' . $class, class_exists($class));
    }

    // PHP and JSON catalogs.
    $write('catalogs/pt-BR/messages.json', json_encode([
        'account' => ['welcome' => 'Bem-vinda, {name}.'],
        'cart' => ['items' => ['one' => '{count} item', 'other' => '{count} itens']],
        'errors' => ['404' => 'Página não encontrada'],
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    $write('catalogs/en-US/messages.php', "<?php return ['account' => ['welcome' => 'Welcome, {name}.'], 'only' => ['english' => 'English only']];");
    $write('catalogs/zh-Hant/messages.json', '{"hi":"你好（繁體）"}');
    $write('catalogs/zh/messages.json', '{"hi":"你好（简体）"}');
    $write('catalogs/pt-BR/validation.json', '{"required":"Preencha :attribute.","min":{"string":{"one":"1 caractere.","other":":min caracteres."}}}');
    $write('bad/en/dup.json', '{"a":"x","a":"y"}');
    $write('bad/en/list.json', '{"a":["x"]}');

    $loader = new FileCatalogLoader($work . DIRECTORY_SEPARATOR . 'catalogs');
    $context = new LocaleContext();
    $translator = new Translator($loader, $context, new TranslatorConfig('en-US', 'en-US'));
    check('json catalog', $translator->translate('account.welcome', ['name' => 'Ada'], locale: 'pt-BR') === 'Bem-vinda, Ada.');
    check('php catalog', $translator->translate('account.welcome', ['name' => 'Grace'], locale: 'en-US') === 'Welcome, Grace.');
    check('digit-only key', $translator->translate('errors.404', locale: 'pt-BR') === 'Página não encontrada');
    check('catalog parsed once per loader', $loader->load('pt-BR', 'messages') === $loader->load('pt-BR', 'messages'));
    $badLoader = new FileCatalogLoader($work . DIRECTORY_SEPARATOR . 'bad');
    check('duplicate JSON member refused', throws(InvalidCatalogException::class, static fn () => $badLoader->load('en', 'dup')));
    check('JSON array refused', throws(InvalidCatalogException::class, static fn () => $badLoader->load('en', 'list')));
    check('traversal locale refused', throws(InvalidLocaleException::class, static fn () => $loader->load('../en-US', 'messages')));

    // Interpolation.
    check('interpolation single pass', $translator->translate('account.welcome', ['name' => '{name}<b>'], locale: 'pt-BR') === 'Bem-vinda, {name}<b>.');
    check('interpolation keeps unknown placeholders', $translator->translate('account.welcome', [], locale: 'pt-BR') === 'Bem-vinda, {name}.');
    check('invalid parameter refused', throws(InvalidTranslationParameterException::class, static fn () => $translator->translate('account.welcome', ['name' => ['x']], locale: 'pt-BR')));

    // Fallback.
    check('fallback to default locale', $translator->translate('only.english', locale: 'pt-BR') === 'English only');
    check('fallback keeps script parent', $translator->translate('hi', locale: 'zh-Hant-TW') === '你好（繁體）');
    check('fallback to language', $translator->translate('hi', locale: 'zh-CN') === '你好（简体）');
    check('chain', (new TranslatorConfig('en-US', 'en-US'))->chain('zh-Hant-TW') === ['zh-Hant-TW', 'zh-Hant', 'zh', 'en-US']);
    check('missing returns key', $translator->translate('nope.key') === 'nope.key');
    $strict = new Translator($loader, $context, new TranslatorConfig(missingBehavior: MissingTranslationBehavior::THROW_EXCEPTION));
    check('missing throws when configured', throws(MissingTranslationException::class, static fn () => $strict->translate('nope.key')));
    check('fallback cycle refused', throws(InvalidLocaleException::class, static fn () => new TranslatorConfig(fallbacks: ['pt-BR' => ['es-ES'], 'es-ES' => ['pt-BR']])));
    check('BCP 47 normalization', LocaleNormalizer::normalize('ar_eg-U-NU-LATN') === 'ar-EG-u-nu-latn' && LocaleNormalizer::normalize('pt_br') === 'pt-BR');

    // Accept-Language.
    $negotiator = new AcceptLanguageNegotiator();
    check('quality order', $negotiator->resolve('fr;q=0.4, es-ES;q=0.9, pt-BR;q=0.9', ['pt-BR', 'es-ES', 'en-US'], 'en-US') === 'es-ES');
    check('q=0 exclusion', $negotiator->resolve('pt-BR;q=0, pt;q=0.9', ['pt-BR', 'en-US'], 'en-US') === 'en-US');
    check('same language', $negotiator->resolve('pt-PT', ['en-US', 'pt-BR'], 'en-US') === 'pt-BR');
    check('wildcard', $negotiator->resolve('*;q=0.1', ['pt-BR', 'en-US'], 'en-US') === 'pt-BR');
    check('malformed header uses default', $negotiator->resolve('xx;q=wat,,;', ['pt-BR', 'en-US'], 'en-US') === 'en-US');
    check('oversized header uses default', $negotiator->resolve(str_repeat('a', 8193), ['pt-BR', 'en-US'], 'en-US') === 'en-US');

    // Locale isolation.
    $nested = $context->run('pt-BR', static fn (): array => [$context->current(), $context->run('es-ES', static fn (): ?string => $context->current()), $context->current()]);
    check('nested scopes restore', $nested === ['pt-BR', 'es-ES', 'pt-BR'] && $context->current() === null);
    try {
        $context->run('pt-BR', static fn () => throw new RuntimeException('boom'));
    } catch (RuntimeException) {
    }
    check('scope restored after exception', $context->current() === null);
    $fiberA = new Fiber(static fn (): ?string => $context->run('pt-BR', static function () use ($context): ?string { Fiber::suspend(); return $context->current(); }));
    $fiberB = new Fiber(static fn (): ?string => $context->run('es-ES', static function () use ($context): ?string { Fiber::suspend(); return $context->current(); }));
    $fiberA->start();
    $fiberB->start();
    $main = $context->current();
    $fiberB->resume();
    $fiberA->resume();
    check('fibers isolated', [$fiberA->getReturn(), $fiberB->getReturn(), $main] === ['pt-BR', 'es-ES', null]);
    check('contexts isolated per instance', (new LocaleContext())->current() === null);

    // Optional integrations, which need none of the optional packages.
    $messages = (new ValidatorMessages($loader))->forLocale('pt-BR');
    check('validator messages', $messages === ['required' => 'Preencha :attribute.', 'min.string.one' => '1 caractere.', 'min.string' => ':min caracteres.']);
    $variables = (new TemplateTranslations($translator, 'pt-BR'))->variables();
    check('mvc callables return unescaped text', $variables['t']('account.welcome', ['name' => '<i>']) === 'Bem-vinda, <i>.');
    $tenants = new TenantLocaleScope($context, static fn (string $tenant): ?string => ['tenant-a' => 'pt-BR', 'tenant-b' => 'en-US'][$tenant] ?? null);
    check('tenant locale', $tenants->run('tenant-a', static fn (): ?string => $translator->translate('account.welcome', ['name' => 'A'])) === 'Bem-vinda, A.');
    check('tenant locale other tenant', $tenants->run('tenant-b', static fn (): ?string => $translator->translate('account.welcome', ['name' => 'B'])) === 'Welcome, B.');
    check('unknown tenant refused', throws(TenantLocaleUnavailableException::class, static fn () => $tenants->run('tenant-x', static fn () => null)));
    check('tenant scope restored', $context->current() === null);

    // Plural rules and localized formatting.
    $formatter = new IntlLocalizedFormatter();
    $money = new ExactMoneyFormatter();
    $nbsp = "\u{00A0}";
    if ($intl) {
        check('plural one', $translator->plural('cart.items', 1, locale: 'pt-BR') === '1 item');
        check('plural other', $translator->plural('cart.items', 3, locale: 'pt-BR') === '3 itens');
        $icu = new Translator(new ArrayCatalogLoader(['en' => ['messages' => ['n' => '{count, plural, =0{none} one{# file} other{# files}}']]]), new LocaleContext(), new TranslatorConfig('en', 'en'));
        check('icu plural', [$icu->plural('n', 0), $icu->plural('n', 1), $icu->plural('n', 1000)] === ['none', '1 file', '1,000 files']);
        check('number', $formatter->number(1234.5678, 'pt-BR') === '1.234,568');
        check('percent', $formatter->percent(0.125, 'en-US', 1) === '12.5%');
        check('currency float', str_contains($formatter->currency(12.5, 'USD', 'en-US'), '12.50'));
        check('date', str_contains($formatter->date(new DateTimeImmutable('2026-01-02T03:04:05Z'), 'pt-BR', 'long'), '2026'));
        check('date abbreviation time zone', str_contains($formatter->dateTime(new DateTimeImmutable('2026-06-15 10:00:00', new DateTimeZone('CEST')), 'en-GB', 'short', 'short'), '10:00'));
        check('exact money large', $money->format('12345678901234567890.12', 'USD', 2, 'en-US') === '12,345,678,901,234,567,890.12' . $nbsp . 'USD');
        check('exact money scale 0', $money->format('1000', 'JPY', 0, 'en-US') === '1,000' . $nbsp . 'JPY');
        check('exact money scale 3', $money->format('-1234.567', 'BHD', 3, 'en-US') === '-1,234.567' . $nbsp . 'BHD');
        check('exact money lakh', $money->format('12345678.90', 'INR', 2, 'hi-IN') === '1,23,45,678.90' . $nbsp . 'INR');
        check('exact money scale mismatch refused', throws(InvalidArgumentException::class, static fn () => $money->format('1.5', 'BRL', 2, 'pt-BR')));
    } else {
        check('plural requires intl', throws(IntlExtensionRequiredException::class, static fn () => $translator->plural('cart.items', 1, locale: 'pt-BR')));
        check('translate of plural entry works without intl', $translator->translate('cart.items', ['count' => 3], locale: 'pt-BR') === '3 itens');
        foreach ([
            'number' => static fn () => $formatter->number(1, 'pt-BR'),
            'percent' => static fn () => $formatter->percent(0.5, 'pt-BR'),
            'currency' => static fn () => $formatter->currency(1.0, 'BRL', 'pt-BR'),
            'date' => static fn () => $formatter->date(new DateTimeImmutable(), 'pt-BR'),
            'exact money' => static fn () => $money->format('1.00', 'BRL', 2, 'pt-BR'),
        ] as $name => $operation) {
            check($name . ' requires intl', throws(IntlExtensionRequiredException::class, $operation));
        }
    }
} catch (Throwable $unexpected) {
    $failures[] = 'unexpected ' . get_class($unexpected) . ': ' . $unexpected->getMessage();
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($work, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($work);
}

printf("ext-intl %s: %d checks passed, %d failed\n", $intl ? 'loaded' : 'absent', $passed, count($failures));
if ($failures !== []) {
    fwrite(STDERR, ' - ' . implode("\n - ", $failures) . "\n");
    exit(1);
}
