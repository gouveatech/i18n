<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Tests\Audit;

use DateTimeImmutable;
use DateTimeZone;
use Fiber;
use GouveaTech\I18n\Catalog\ArrayCatalogLoader;
use GouveaTech\I18n\Catalog\Catalog;
use GouveaTech\I18n\Catalog\FileCatalogLoader;
use GouveaTech\I18n\Exception\IntlExtensionRequiredException;
use GouveaTech\I18n\Exception\InvalidCatalogException;
use GouveaTech\I18n\Exception\InvalidTranslationParameterException;
use GouveaTech\I18n\Exception\TenantLocaleUnavailableException;
use GouveaTech\I18n\Formatting\ExactMoneyFormatter;
use GouveaTech\I18n\Formatting\IntlLocalizedFormatter;
use GouveaTech\I18n\Integration\Multitenant\TenantLocaleScope;
use GouveaTech\I18n\Integration\Mvc\TemplateTranslations;
use GouveaTech\I18n\Integration\Validator\ValidatorMessages;
use GouveaTech\I18n\Locale\AcceptLanguageNegotiator;
use GouveaTech\I18n\Locale\LocaleContext;
use GouveaTech\I18n\Locale\LocaleNormalizer;
use GouveaTech\I18n\Tests\Support\TemporaryCatalogDirectory;
use GouveaTech\I18n\Translation\Translator;
use GouveaTech\I18n\Translation\TranslatorConfig;
use GouveaTech\Money\Currency;
use GouveaTech\Money\Money;
use GouveaTech\Multitenant\TenantId;
use GouveaTech\Mvc\View\ComponentRegistry;
use GouveaTech\Mvc\View\HtmlEscaper;
use GouveaTech\Mvc\View\RenderCoordinator;
use GouveaTech\Mvc\View\ViewPathResolver;
use GouveaTech\Mvc\View\ViewRenderer;
use GouveaTech\Validator\Options;
use GouveaTech\Validator\Validator;
use PHPUnit\Framework\TestCase;

/** Regressions for the defects found by the independent audit GT-FRAMEWORK-019-AUDIT. */
final class Audit019RegressionTest extends TestCase
{
    private ?TemporaryCatalogDirectory $directory = null;

    protected function tearDown(): void
    {
        $this->directory?->remove();
        $this->directory = null;
        ini_restore('intl.use_exceptions');
    }

    /** A-01: the README promises "the first configured locale with the same language". */
    public function testNegotiationFallsBackToTheSameLanguage(): void
    {
        $negotiator = new AcceptLanguageNegotiator();
        self::assertSame('pt-BR', $negotiator->resolve('pt-PT', ['en-US', 'pt-BR'], 'en-US'));
        self::assertSame('pt', $negotiator->resolve('pt-BR', ['en-US', 'pt'], 'en-US'));
        self::assertSame('pt-BR', $negotiator->resolve('pt-PT, en;q=0.5', ['en-US', 'pt-BR'], 'en-US'));
        self::assertSame('pt-BR', $negotiator->resolve('pt-PT, en', ['en-US', 'pt-BR'], 'en-US'), 'Header order outranks match tier.');
        self::assertSame('pt-PT', $negotiator->resolve('pt-PT', ['pt-BR', 'pt-PT'], 'pt-BR'), 'An exact match outranks a same-language one.');
        self::assertSame('pt-BR', $negotiator->resolve('pt-PT', ['en-US', 'pt-BR', 'pt-AO'], 'en-US'), 'First configured locale wins.');
        self::assertSame('pt-BR', $negotiator->resolve('*;q=0, pt-PT', ['en-US', 'pt-BR'], 'en-US'));
        // Exclusions keep working: q=0 on a matching range is never overridden by the language rule.
        self::assertSame('en-US', $negotiator->resolve('pt;q=0, pt-PT', ['en-US', 'pt-BR'], 'en-US'));
        self::assertSame('en-US', $negotiator->resolve('pt-BR;q=0', ['en-US', 'pt-BR'], 'en-US'));
        self::assertSame('es', $negotiator->resolve('pt-PT;q=0, es', ['en', 'pt-BR', 'es'], 'en'), 'A q=0 range does not select by language.');
    }

    public function testNegotiationBoundaries(): void
    {
        $negotiator = new AcceptLanguageNegotiator();
        self::assertSame('es', $negotiator->resolve(str_repeat('zz,', 63) . 'es', ['en', 'es'], 'en'));
        self::assertSame('en', $negotiator->resolve(str_repeat('zz,', 64) . 'es', ['en', 'es'], 'en'));
        self::assertSame('es', $negotiator->resolve(str_pad('es', 8192, ' '), ['en', 'es'], 'en'));
        self::assertSame('en', $negotiator->resolve(str_pad('es', 8193, ' '), ['en', 'es'], 'en'));
        self::assertSame('es', $negotiator->resolve('pt-BR;q=1.001, es', ['en', 'pt-BR', 'es'], 'en'));
        self::assertSame('pt-BR', $negotiator->resolve('pt-BR;Q=0.5, es;q=0.4', ['en', 'pt-BR', 'es'], 'en'));
        self::assertSame('en', $negotiator->resolve("es\u{00A0}", ['en', 'es'], 'en'));
    }

    /** A-02: digit-only key segments ("errors.404") were impossible to store. */
    public function testDigitOnlyKeySegmentsAreSupported(): void
    {
        $this->directory = new TemporaryCatalogDirectory();
        $this->directory->write('en/errors.json', '{"http":{"404":"Not found","0":"Zero"}}');
        $file = new FileCatalogLoader($this->directory->path);
        $array = new ArrayCatalogLoader(['en' => ['errors' => ['http' => ['404' => 'Not found']]]]);
        foreach ([$file, $array] as $loader) {
            $translator = new Translator($loader, new LocaleContext(), new TranslatorConfig('en', 'en', defaultDomain: 'errors'));
            self::assertSame('Not found', $translator->translate('http.404'));
        }
        self::assertSame(['http.404' => 'Not found', 'http.0' => 'Zero'], $file->load('en', 'errors')?->flatMessages());
    }

    /** A-03: Validator's "min.string" / "min.string.one" pair could not be supplied. */
    public function testValidatorMessagesDriveTheRealValidator(): void
    {
        $catalogs = new ArrayCatalogLoader(['pt-BR' => ['validation' => [
            'required' => 'Preencha :attribute.',
            'min' => ['string' => ['one' => ':attribute precisa de 1 caractere.', 'other' => ':attribute precisa de :min caracteres.']],
        ]]]);
        $messages = (new ValidatorMessages($catalogs))->forLocale('pt-BR');
        self::assertSame([
            'required' => 'Preencha :attribute.',
            'min.string.one' => ':attribute precisa de 1 caractere.',
            'min.string' => ':attribute precisa de :min caracteres.',
        ], $messages);

        $result = Validator::make(
            data: ['nome' => '', 'apelido' => 'a', 'senha' => 'abc'],
            rules: ['nome' => 'required', 'apelido' => 'string|min:2', 'senha' => 'string|min:8'],
            messages: $messages,
            options: new Options(allErrors: true),
        )->validate();
        self::assertTrue($result->fails());
        self::assertSame([
            'nome' => ['Preencha nome.'],
            'apelido' => ['apelido precisa de 2 caracteres.'],
            'senha' => ['senha precisa de 8 caracteres.'],
        ], $result->messages());

        $one = Validator::make(data: ['x' => ''], rules: ['x' => 'string|min:1'], messages: $messages)->validate();
        self::assertSame(['x' => ['x precisa de 1 caractere.']], $one->messages());
    }

    /** A-04: zh-Hant-TW fell back to zh (Simplified) and skipped zh-Hant. */
    public function testFallbackChainKeepsScriptAndRegionParents(): void
    {
        $config = new TranslatorConfig('en-US', 'en-US');
        self::assertSame(['zh-Hant-TW', 'zh-Hant', 'zh', 'en-US'], $config->chain('zh-Hant-TW'));
        self::assertSame(['de-CH-1996', 'de-CH', 'de', 'en-US'], $config->chain('de-CH-1996'));
        self::assertSame(['ar-EG-u-nu-latn', 'ar-EG', 'ar', 'en-US'], $config->chain('ar-EG-u-nu-latn'));
        self::assertSame(['pt-BR', 'es-ES', 'pt', 'en-US'], (new TranslatorConfig('en-US', 'en-US', ['pt-BR' => ['es-ES']]))->chain('pt-BR'));

        $translator = new Translator(new ArrayCatalogLoader([
            'zh-Hant' => ['messages' => ['hi' => '你好（繁體）']],
            'zh' => ['messages' => ['hi' => '你好（简体）']],
        ]), new LocaleContext());
        self::assertSame('你好（繁體）', $translator->translate('hi', locale: 'zh-Hant-TW'));
        self::assertSame('你好（简体）', $translator->translate('hi', locale: 'zh-CN'));
    }

    /** A-05: json_decode() silently kept the last duplicate and turned arrays into numeric maps. */
    public function testAmbiguousJsonCatalogsAreRejected(): void
    {
        $this->directory = new TemporaryCatalogDirectory();
        $cases = [
            'dup' => '{"a":"x","a":"y"}',
            'dupescaped' => '{"a":"x","a":"y"}',
            'dupnested' => '{"g":{"k":"1","k":"2"}}',
            'array' => '{"steps":["a","b"]}',
            'list' => '["a","b"]',
        ];
        $loader = new FileCatalogLoader($this->directory->path);
        foreach ($cases as $domain => $json) {
            $this->directory->write('en/' . $domain . '.json', $json);
            try {
                $loader->load('en', $domain);
                self::fail('Ambiguous JSON catalog accepted: ' . $domain);
            } catch (InvalidCatalogException) {
                self::addToAssertionCount(1);
            }
        }
        // The same member name in sibling objects and brackets inside strings stay valid.
        $this->directory->write('en/ok.json', '{"a":{"k":"[x]"},"b":{"k":"{y}, \"z\""}}');
        self::assertSame(['a.k' => '[x]', 'b.k' => '{y}, "z"'], $loader->load('en', 'ok')?->flatMessages());
    }

    /** A-06: extension subtags were cased as regions/scripts ("u-NU-Latn"). */
    public function testLocaleNormalizationFollowsBcp47Casing(): void
    {
        self::assertSame('ar-EG-u-nu-latn', LocaleNormalizer::normalize('AR_eg-U-NU-LATN'));
        self::assertSame('de-DE-u-co-phonebk', LocaleNormalizer::normalize('de-de-u-CO-phonebk'));
        self::assertSame('zh-Hant-TW', LocaleNormalizer::normalize('ZH-hANT-tw'));
        self::assertSame('es-419', LocaleNormalizer::normalize('ES_419'));
        self::assertSame('en-US-posix', LocaleNormalizer::normalize('en-us-POSIX'));
        self::assertSame('sr-Latn-RS', LocaleNormalizer::normalize('sr-latn-rs'));
    }

    /** A-07: a DateTime with an abbreviation time zone ("CEST") could not be formatted. */
    public function testAbbreviationAndOffsetTimeZonesFormat(): void
    {
        $formatter = new IntlLocalizedFormatter();
        $paris = new DateTimeImmutable('2026-06-15 10:00:00', new DateTimeZone('Europe/Paris'));
        if (!extension_loaded('intl')) {
            $this->expectException(IntlExtensionRequiredException::class);
            $formatter->dateTime($paris, 'en-GB');
            return;
        }
        $expected = $formatter->dateTime($paris, 'en-GB', 'short', 'short');
        self::assertStringContainsString('10:00', $expected);
        foreach (['CEST', '+02:00'] as $zone) {
            $value = new DateTimeImmutable('2026-06-15 10:00:00', new DateTimeZone($zone));
            self::assertSame($expected, $formatter->dateTime($value, 'en-GB', 'short', 'short'), $zone);
        }
        self::assertStringContainsString('08:00', $formatter->dateTime(new DateTimeImmutable('2026-06-15T08:00:00Z'), 'en-GB', 'short', 'short'));
    }

    /** A-08: every lookup re-read and re-parsed the catalog file. */
    public function testFileCatalogsAreParsedOncePerLoader(): void
    {
        $this->directory = new TemporaryCatalogDirectory();
        $this->directory->write('en/messages.json', '{"hi":"first"}');
        $loader = new FileCatalogLoader($this->directory->path);
        $first = $loader->load('en', 'messages');
        $this->directory->write('en/messages.json', '{"hi":"second"}');
        self::assertInstanceOf(Catalog::class, $first);
        self::assertSame($first, $loader->load('en', 'messages'));
        self::assertSame('first', $first->find('hi'));
        self::assertSame('second', (new FileCatalogLoader($this->directory->path))->load('en', 'messages')?->find('hi'));

        // Misses are not cached: a catalog created later is found by the same loader.
        self::assertNull($loader->load('en', 'late'));
        $this->directory->write('en/late.json', '{"hi":"late"}');
        $late = $loader->load('en', 'late');
        self::assertInstanceOf(Catalog::class, $late);
        self::assertSame('late', $late->find('hi'));
    }

    /** A-09: a resolver returning a non-string leaked a TypeError. */
    public function testTenantResolverResultIsChecked(): void
    {
        $context = new LocaleContext();
        $scope = new TenantLocaleScope($context, static fn (string $tenant): int => 5);
        try {
            $scope->run('tenant-a', static fn (): mixed => null);
            self::fail('A non-string locale must be refused.');
        } catch (TenantLocaleUnavailableException) {
            self::assertNull($context->current());
        }

        $tenant = TenantId::fromText('Empresa.Ficticia_01');
        $mapped = new TenantLocaleScope($context, static fn (string $id): ?string => $id === $tenant->canonicalValue() ? 'pt-BR' : null);
        self::assertSame('pt-BR', $mapped->run($tenant->canonicalValue(), static fn (): ?string => $context->current()));
        self::assertNull($context->current());
    }

    /** A-10: with intl.use_exceptions=1 a raw IntlException escaped the typed contract. */
    public function testIntlExceptionModeKeepsTypedExceptions(): void
    {
        $translator = new Translator(new ArrayCatalogLoader(['en' => ['messages' => [
            'bad' => '{count, plural, one{x} other{y}',
            'items' => ['one' => 'one item', 'other' => '{count} items'],
        ]]]), new LocaleContext(), new TranslatorConfig('en', 'en'));
        if (!extension_loaded('intl')) {
            $this->expectException(IntlExtensionRequiredException::class);
            $translator->plural('bad', 1);
            return;
        }
        ini_set('intl.use_exceptions', '1');
        try {
            $translator->plural('bad', 1);
            self::fail('An invalid ICU pattern must fail.');
        } catch (InvalidCatalogException $exception) {
            self::assertInstanceOf(\IntlException::class, $exception->getPrevious());
        }
        self::assertSame('one item', $translator->plural('items', 1));
        self::assertSame('1.234,5', (new IntlLocalizedFormatter())->number(1234.5, 'pt-BR'));
    }

    public function testMvcTemplatesReceiveTextThatTheTemplateEscapes(): void
    {
        $this->directory = new TemporaryCatalogDirectory();
        $this->directory->write('views/welcome.php', '<p><?= $context->text(($context->get(\'t\'))(\'welcome\', [\'name\' => $context->get(\'name\')])) ?></p>');
        $renderer = new ViewRenderer(
            new ViewPathResolver([$this->directory->path . DIRECTORY_SEPARATOR . 'views']),
            new ComponentRegistry(),
            new HtmlEscaper(),
            new RenderCoordinator(),
        );
        $translator = new Translator(new ArrayCatalogLoader(['pt-BR' => ['messages' => ['welcome' => 'Olá, {name}!']]]), new LocaleContext());
        $data = ['name' => '<script>x</script>'] + (new TemplateTranslations($translator, 'pt-BR'))->variables();
        self::assertSame('<p>Olá, &lt;script&gt;x&lt;/script&gt;!</p>', $renderer->render('welcome', $data));
    }

    public function testExactMoneyMatchesMoneyValuesAndVariableScales(): void
    {
        $formatter = new ExactMoneyFormatter();
        $money = Money::of('1234567.89', 'BRL');
        if (!extension_loaded('intl')) {
            $this->expectException(IntlExtensionRequiredException::class);
            $formatter->format($money->decimal(), $money->currency()->code(), $money->currency()->minorUnit(), 'pt-BR');
            return;
        }
        $nbsp = "\u{00A0}";
        self::assertSame('1.234.567,89' . $nbsp . 'BRL', $formatter->format($money->decimal(), $money->currency()->code(), $money->currency()->minorUnit(), 'pt-BR'));
        $yen = Money::of('1000', 'JPY');
        self::assertSame('1,000' . $nbsp . 'JPY', $formatter->format($yen->decimal(), 'JPY', $yen->currency()->minorUnit(), 'en-US'));
        $dinar = Money::of('-1234.567', Currency::custom('BHD', 3));
        self::assertSame('-1,234.567' . $nbsp . 'BHD', $formatter->format($dinar->decimal(), 'BHD', $dinar->currency()->minorUnit(), 'en-US'));
        self::assertSame('1,23,45,678.90' . $nbsp . 'INR', $formatter->format('12345678.90', 'INR', 2, 'hi-IN'));
        // Separators and digits agree with the float formatter wherever the float is exact.
        $intl = new IntlLocalizedFormatter();
        foreach (['ar-EG', 'de-CH', 'fr-FR', 'hi-IN', 'pt-BR'] as $locale) {
            self::assertSame($intl->number(-1234.5, $locale, 1, 1) . $nbsp . 'XXX', $formatter->format('-1234.5', 'XXX', 1, $locale), $locale);
        }
        try {
            $formatter->format('1.5', 'BRL', 2, 'pt-BR');
            self::fail('A scale mismatch must be refused.');
        } catch (\InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
    }

    public function testLocalizedFormatterProducesLocaleValues(): void
    {
        $formatter = new IntlLocalizedFormatter();
        if (!extension_loaded('intl')) {
            $this->expectException(IntlExtensionRequiredException::class);
            $formatter->percent(0.5, 'pt-BR');
            return;
        }
        self::assertSame('1.234,568', $formatter->number(1234.5678, 'pt-BR'));
        self::assertSame('1,234.50', $formatter->number(1234.5, 'en-US', 2, 2));
        self::assertSame('9007199254740993', str_replace(',', '', $formatter->number(9007199254740993, 'en-US')));
        self::assertSame('12.5%', $formatter->percent(0.125, 'en-US', 1));
        self::assertStringContainsString('2026', $formatter->date(new DateTimeImmutable('2026-01-02T03:04:05Z'), 'pt-BR', 'long'));
        try {
            $formatter->number(1, 'en-BR');
            self::fail('A locale without ICU data must be refused explicitly.');
        } catch (\GouveaTech\I18n\Exception\IntlFormattingException) {
            self::addToAssertionCount(1);
        }
    }

    public function testInterpolationIsSinglePassAndBounded(): void
    {
        $translator = new Translator(new ArrayCatalogLoader(['en' => ['messages' => ['m' => '{a}|{b}|{{a}}|{missing}']]]), new LocaleContext(), new TranslatorConfig('en', 'en'));
        self::assertSame('{b}|<i>|{{b}}|{missing}', $translator->translate('m', ['a' => '{b}', 'b' => '<i>']));
        $parameters = [];
        for ($i = 0; $i < 128; $i++) {
            $parameters['p' . $i] = 'v';
        }
        self::assertSame('{a}|{b}|{{a}}|{missing}', $translator->translate('m', $parameters));
        $parameters['p128'] = 'v';
        try {
            $translator->translate('m', $parameters);
            self::fail('The 129th parameter must be refused.');
        } catch (InvalidTranslationParameterException) {
            self::addToAssertionCount(1);
        }
        try {
            $translator->translate('m', ['a' => str_repeat('x', 65536), 'b' => str_repeat('y', 65536), 'c' => str_repeat('z', 65536), 'd' => str_repeat('w', 65536)]);
            self::fail('Parameters above 262144 bytes must be refused.');
        } catch (InvalidTranslationParameterException) {
            self::addToAssertionCount(1);
        }
    }

    public function testChildFibersStartWithoutTheParentLocale(): void
    {
        $context = new LocaleContext();
        $seen = $context->run('pt-BR', static function () use ($context): array {
            $child = new Fiber(static fn (): ?string => $context->current());
            $child->start();
            return [$context->current(), $child->getReturn()];
        });
        self::assertSame(['pt-BR', null], $seen);
        self::assertNull($context->current());
    }

    public function testLargeCatalogLoadsAndAnswersQuickly(): void
    {
        $this->directory = new TemporaryCatalogDirectory();
        $messages = [];
        for ($i = 0; $i < 9999; $i++) {
            $messages['k' . $i] = str_repeat('m', 90);
        }
        $this->directory->write('en/messages.json', json_encode($messages, JSON_THROW_ON_ERROR));
        $translator = new Translator(new FileCatalogLoader($this->directory->path), new LocaleContext(), new TranslatorConfig('en', 'en'));
        $start = hrtime(true);
        for ($i = 0; $i < 2000; $i++) {
            $translator->translate('k' . ($i % 9999));
            $translator->translate('absent');
        }
        // 4000 lookups re-parsed a 1 MB file each time before the fix (minutes); once parsed they take milliseconds.
        self::assertLessThan(10.0, (hrtime(true) - $start) / 1e9);
        self::assertInstanceOf(Catalog::class, (new FileCatalogLoader($this->directory->path))->load('en', 'messages'));
    }
}
