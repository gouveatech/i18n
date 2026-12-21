<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Integration\Core;

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Container\Lifetime;
use GouveaTech\Core\Provider\ServiceProvider;
use GouveaTech\I18n\Catalog\CatalogLoaderInterface;
use GouveaTech\I18n\Locale\LocaleContext;
use GouveaTech\I18n\Locale\LocaleContextInterface;
use GouveaTech\I18n\Translation\Translator;
use GouveaTech\I18n\Translation\TranslatorConfig;
use GouveaTech\I18n\Translation\TranslatorInterface;

/** Registers locale state and translator as Core-scoped services. */
final class I18nServiceProvider implements ServiceProvider
{
    public function __construct(
        private readonly CatalogLoaderInterface $catalogs,
        private readonly TranslatorConfig $configuration = new TranslatorConfig(),
    ) {
    }

    public function id(): string
    {
        return 'gouveatech.i18n';
    }

    public function dependencies(): array
    {
        return [];
    }

    public function register(Container $container, ConfigRepository $configuration): void
    {
        $catalogs = $this->catalogs;
        $translatorConfiguration = $this->configuration;
        $container->factory(
            LocaleContextInterface::class,
            static fn (): LocaleContextInterface => new LocaleContext(),
            Lifetime::SCOPED,
        );
        $container->factory(
            TranslatorInterface::class,
            static function (Container $container) use ($catalogs, $translatorConfiguration): TranslatorInterface {
                $localeContext = $container->get(LocaleContextInterface::class);
                if (!$localeContext instanceof LocaleContextInterface) {
                    throw new \LogicException('Core did not resolve the locale context contract.');
                }
                return new Translator($catalogs, $localeContext, $translatorConfiguration);
            },
            Lifetime::SCOPED,
        );
    }

    public function boot(Application $application): void
    {
    }

    public function shutdown(Application $application): void
    {
    }
}
