<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Tests\Integration;

use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Lifecycle\WorkUnitType;
use GouveaTech\I18n\Catalog\ArrayCatalogLoader;
use GouveaTech\I18n\Exception\TenantLocaleUnavailableException;
use GouveaTech\I18n\Formatting\ExactMoneyFormatter;
use GouveaTech\I18n\Formatting\IntlLocalizedFormatter;
use GouveaTech\I18n\Integration\Core\I18nServiceProvider;
use GouveaTech\I18n\Integration\Mvc\TemplateTranslations;
use GouveaTech\I18n\Integration\Multitenant\TenantLocaleScope;
use GouveaTech\I18n\Integration\Validator\ValidatorMessages;
use GouveaTech\I18n\Locale\LocaleContext;
use GouveaTech\I18n\Locale\LocaleContextInterface;
use GouveaTech\I18n\Translation\TranslatorConfig;
use GouveaTech\I18n\Translation\TranslatorInterface;
use PHPUnit\Framework\TestCase;

final class OptionalIntegrationTest extends TestCase
{
    public function testCoreProviderCreatesIsolatedScopedServices(): void
    {
        $catalogs = new ArrayCatalogLoader(['en-US' => ['messages' => ['hello' => 'Hello']]]);
        $container = new Container();
        (new I18nServiceProvider($catalogs, new TranslatorConfig()))->register($container, new ConfigRepository());
        $first = $container->runInScope(WorkUnitType::JOB, static fn (): TranslatorInterface => self::translator($container));
        $second = $container->runInScope(WorkUnitType::JOB, static fn (): TranslatorInterface => self::translator($container));

        self::assertNotSame($first, $second);
        self::assertInstanceOf(TranslatorInterface::class, $first);
        self::assertSame('Hello', $first->translate('hello'));
    }

    public function testTenantLocaleScopeRestoresContextAndFailsClosed(): void
    {
        $context = new LocaleContext();
        $scope = new TenantLocaleScope($context, static fn (string $tenantId): ?string => $tenantId === 'tenant-a' ? 'pt-BR' : null);
        self::assertSame('pt-BR', $scope->run('tenant-a', static fn (): ?string => $context->current()));
        self::assertNull($context->current());
        $this->expectException(TenantLocaleUnavailableException::class);
        $scope->run('tenant-b', static fn (): null => null);
    }

    public function testValidatorAndMvcAdaptersExposeTextWithoutEscapingClaims(): void
    {
        $catalogs = new ArrayCatalogLoader([
            'en-US' => [
                'validation' => ['required' => ['email' => 'The email field is required.']],
                'messages' => ['welcome' => 'Welcome, {name}.'],
            ],
        ]);
        self::assertSame(['required.email' => 'The email field is required.'], (new ValidatorMessages($catalogs))->forLocale('en-US'));

        $translator = new \GouveaTech\I18n\Translation\Translator($catalogs, new LocaleContext());
        $variables = (new TemplateTranslations($translator, 'en-US'))->variables();
        self::assertSame('Welcome, <Ada>.', $variables['t']('welcome', ['name' => '<Ada>']));
    }

    public function testExactMoneyFormattingKeepsLargeDecimalDigits(): void
    {
        $formatter = new ExactMoneyFormatter();
        if (!extension_loaded('intl')) {
            $this->expectException(\GouveaTech\I18n\Exception\IntlExtensionRequiredException::class);
            $formatter->format('12345678901234567890.12', 'USD', 2, 'en-US');
            return;
        }

        self::assertSame("12,345,678,901,234,567,890.12\u{00A0}USD", $formatter->format('12345678901234567890.12', 'USD', 2, 'en-US'));
    }

    public function testLocalizedFormatterUsesExplicitIntlAvailability(): void
    {
        $formatter = new IntlLocalizedFormatter();
        if (!extension_loaded('intl')) {
            $this->expectException(\GouveaTech\I18n\Exception\IntlExtensionRequiredException::class);
            $formatter->number(1000, 'en-US');
            return;
        }
        self::assertNotSame('', $formatter->number(1234.5, 'en-US'));
        self::assertNotSame('', $formatter->percent(0.125, 'en-US'));
        self::assertNotSame('', $formatter->currency(12.5, 'USD', 'en-US'));
        self::assertNotSame('', $formatter->date(new \DateTimeImmutable('2026-01-02T03:04:05Z'), 'en-US'));
    }

    private static function translator(Container $container): TranslatorInterface
    {
        $translator = $container->get(TranslatorInterface::class);
        $localeContext = $container->get(LocaleContextInterface::class);
        self::assertInstanceOf(TranslatorInterface::class, $translator);
        self::assertInstanceOf(LocaleContextInterface::class, $localeContext);
        return $translator;
    }
}
