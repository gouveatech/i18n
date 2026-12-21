<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Tests\Translation;

use GouveaTech\I18n\Catalog\ArrayCatalogLoader;
use GouveaTech\I18n\Exception\IntlExtensionRequiredException;
use GouveaTech\I18n\Exception\InvalidLocaleException;
use GouveaTech\I18n\Exception\InvalidTranslationParameterException;
use GouveaTech\I18n\Exception\MissingTranslationException;
use GouveaTech\I18n\Locale\LocaleContext;
use GouveaTech\I18n\Translation\MissingTranslationBehavior;
use GouveaTech\I18n\Translation\Translator;
use GouveaTech\I18n\Translation\TranslatorConfig;
use PHPUnit\Framework\TestCase;

final class TranslatorTest extends TestCase
{
    public function testHierarchicalInterpolationUsesContextAndFallback(): void
    {
        $context = new LocaleContext();
        $translator = new Translator(
            new ArrayCatalogLoader([
                'pt' => ['messages' => ['greeting' => ['hello' => 'Olá, {name}!']]],
                'en-US' => ['messages' => ['greeting' => ['hello' => 'Hello, {name}!']]],
            ]),
            $context,
            new TranslatorConfig(defaultLocale: 'en-US'),
        );

        self::assertSame('Olá, Ada!', $context->run('pt-BR', fn (): string => $translator->translate('greeting.hello', ['name' => 'Ada'])));
        self::assertSame('Hello, Lin!', $translator->translate('greeting.hello', ['name' => 'Lin'], locale: 'fr-FR'));
    }

    public function testMissingKeyBehaviorIsConfigurable(): void
    {
        $context = new LocaleContext();
        $catalogs = new ArrayCatalogLoader([]);
        $returnKey = new Translator($catalogs, $context);
        self::assertSame('unknown.key', $returnKey->translate('unknown.key'));

        $throw = new Translator($catalogs, $context, new TranslatorConfig(missingBehavior: MissingTranslationBehavior::THROW_EXCEPTION));
        $this->expectException(MissingTranslationException::class);
        $throw->translate('unknown.key');
    }

    public function testFallbackCyclesAndInvalidParametersAreRejected(): void
    {
        try {
            new TranslatorConfig(fallbacks: ['pt-BR' => ['es-ES'], 'es-ES' => ['pt-BR']]);
            self::fail('Fallback cycles must not be accepted.');
        } catch (InvalidLocaleException) {
        }
        try {
            new TranslatorConfig(fallbacks: ['pt_BR' => ['en-US'], 'pt-BR' => ['es-ES']]);
            self::fail('Fallback entries that normalize to the same locale must be rejected.');
        } catch (InvalidLocaleException) {
        }

        $translator = new Translator(new ArrayCatalogLoader(['en-US' => ['messages' => ['hello' => 'Hi {name}']]]), new LocaleContext());
        try {
            $translator->translate('hello', ['name' => new \stdClass()]);
            self::fail('Object parameters must be rejected instead of invoking arbitrary string conversion.');
        } catch (InvalidTranslationParameterException) {
        }
        self::assertSame('Hi {name}', $translator->translate('hello'));
    }

    public function testPluralCategoryMapUsesIntlOrFailsExplicitlyWithoutIt(): void
    {
        $translator = new Translator(
            new ArrayCatalogLoader(['en-US' => ['messages' => ['items' => ['zero' => 'ZERO CATEGORY', 'one' => '{count} item', 'other' => '{count} items']]]]),
            new LocaleContext(),
        );
        if (!extension_loaded('intl')) {
            $this->expectException(IntlExtensionRequiredException::class);
            $translator->plural('items', 1);
            return;
        }
        self::assertSame('1 item', $translator->plural('items', 1));
        self::assertSame('2 items', $translator->plural('items', 2));
        self::assertSame('0 items', $translator->plural('items', 0));
    }

    public function testIcuPluralPatternIsEvaluatedWithLocaleRules(): void
    {
        $translator = new Translator(
            new ArrayCatalogLoader([
                'en-US' => ['messages' => ['items' => '{count, plural, one{# item} other{# items}}']],
                'pt-BR' => ['messages' => ['items' => ['one' => '{count} item', 'other' => '{count} itens']]],
            ]),
            new LocaleContext(),
        );
        if (!extension_loaded('intl')) {
            $this->expectException(IntlExtensionRequiredException::class);
            $translator->plural('items', 2, locale: 'en-US');
            return;
        }
        self::assertSame('2 items', $translator->plural('items', 2, locale: 'en-US'));
        self::assertSame('1 item', $translator->plural('items', 1, locale: 'en-US'));
        self::assertSame('2 itens', $translator->plural('items', 2, locale: 'pt-BR'));
    }

    public function testInvalidKeysAreRejectedEvenWhenNoCatalogExists(): void
    {
        $translator = new Translator(new ArrayCatalogLoader([]), new LocaleContext());
        $this->expectException(\GouveaTech\I18n\Exception\InvalidCatalogException::class);
        $translator->translate('../outside');
    }
}
