<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Translation;

use GouveaTech\I18n\Catalog\Catalog;
use GouveaTech\I18n\Catalog\CatalogLoaderInterface;
use GouveaTech\I18n\Exception\IntlExtensionRequiredException;
use GouveaTech\I18n\Exception\InvalidCatalogException;
use GouveaTech\I18n\Exception\InvalidTranslationParameterException;
use GouveaTech\I18n\Exception\MissingTranslationException;
use GouveaTech\I18n\Formatting\IntlLocaleIdentifier;
use IntlException;
use GouveaTech\I18n\Locale\LocaleContextInterface;
use GouveaTech\I18n\Locale\LocaleNormalizer;
use MessageFormatter;

final class Translator implements TranslatorInterface
{
    public function __construct(
        private readonly CatalogLoaderInterface $catalogs,
        private readonly LocaleContextInterface $localeContext,
        private readonly TranslatorConfig $config = new TranslatorConfig(),
    ) {
    }

    public function translate(
        string $key,
        array $parameters = [],
        ?string $domain = null,
        ?string $locale = null,
    ): string {
        Catalog::assertKey($key);
        $locale = $this->resolveLocale($locale);
        $domain ??= $this->config->defaultDomain;
        Catalog::assertDomain($domain);
        foreach ($this->config->chain($locale) as $candidate) {
            $value = $this->catalogs->load($candidate, $domain)?->find($key);
            if (is_string($value)) {
                return self::interpolate($value, $parameters);
            }
            if (is_array($value)) {
                return self::interpolate($value['other'], $parameters);
            }
        }

        return $this->missing($key, $locale, $domain);
    }

    public function plural(
        string $key,
        int|float $count,
        array $parameters = [],
        ?string $domain = null,
        ?string $locale = null,
    ): string {
        Catalog::assertKey($key);
        if (is_float($count) && !is_finite($count)) {
            throw new InvalidTranslationParameterException('Plural counts must be finite numbers.');
        }
        $locale = $this->resolveLocale($locale);
        $domain ??= $this->config->defaultDomain;
        Catalog::assertDomain($domain);
        foreach ($this->config->chain($locale) as $candidate) {
            $value = $this->catalogs->load($candidate, $domain)?->find($key);
            if ($value === null) {
                continue;
            }
            $parameters['count'] = $count;
            if (is_array($value)) {
                $category = self::pluralCategory($candidate, $count);
                return self::interpolate($value[$category] ?? $value['other'], $parameters);
            }
            if (preg_match('/\{\s*[A-Za-z_][A-Za-z0-9_.-]*\s*,\s*plural\s*,/i', $value) === 1) {
                if (!class_exists(MessageFormatter::class)) {
                    throw new IntlExtensionRequiredException('The intl extension is required for ICU plural message patterns.');
                }
                $validatedParameters = self::validateParameters($parameters);
                try {
                    $formatted = MessageFormatter::formatMessage(IntlLocaleIdentifier::fromLanguageTag($candidate), $value, $validatedParameters);
                } catch (IntlException $exception) {
                    throw new InvalidCatalogException('The ICU plural message pattern is invalid.', 0, $exception);
                }
                if ($formatted === false) {
                    throw new InvalidCatalogException('The ICU plural message pattern is invalid.');
                }
                return $formatted;
            }
            throw new InvalidCatalogException('Plural catalog entries must use category maps or ICU plural patterns.');
        }

        return $this->missing($key, $locale, $domain);
    }

    private function resolveLocale(?string $locale): string
    {
        return LocaleNormalizer::normalize($locale ?? $this->localeContext->current() ?? $this->config->defaultLocale);
    }

    private function missing(string $key, string $locale, string $domain): string
    {
        if ($this->config->missingBehavior === MissingTranslationBehavior::THROW_EXCEPTION) {
            throw new MissingTranslationException("Translation '{$key}' was not found in domain '{$domain}' for locale '{$locale}'.");
        }
        return $key;
    }

    /** @param array<array-key, mixed> $parameters */
    private static function interpolate(string $message, array $parameters): string
    {
        $validated = self::validateParameters($parameters);
        $textValues = [];
        foreach ($validated as $name => $value) {
            $textValues[$name] = (string) $value;
        }
        return preg_replace_callback(
            '/\{([A-Za-z_][A-Za-z0-9_.-]{0,63})\}/u',
            static fn (array $match): string => $textValues[$match[1]] ?? $match[0],
            $message,
        ) ?? throw new InvalidCatalogException('A translation message contains invalid UTF-8.');
    }

    /**
     * @param array<array-key, mixed> $parameters
     * @return array<string, bool|float|int|string|null>
     */
    private static function validateParameters(array $parameters): array
    {
        if (count($parameters) > 128) {
            throw new InvalidTranslationParameterException('At most 128 translation parameters are accepted.');
        }
        $validated = [];
        $totalBytes = 0;
        foreach ($parameters as $name => $value) {
            if (!is_string($name) || preg_match('/^[A-Za-z_][A-Za-z0-9_.-]{0,63}$/D', $name) !== 1) {
                throw new InvalidTranslationParameterException('Translation parameter names are invalid.');
            }
            if ($value === null || is_bool($value) || is_int($value)) {
                $totalBytes += strlen($name) + strlen((string) $value);
                $validated[$name] = $value;
                continue;
            }
            if (is_float($value)) {
                if (!is_finite($value)) {
                    throw new InvalidTranslationParameterException('Translation parameters cannot contain non-finite numbers.');
                }
                $totalBytes += strlen($name) + strlen((string) $value);
                $validated[$name] = $value;
                continue;
            }
            if (is_string($value) && strlen($value) <= 65536 && preg_match('//u', $value) === 1) {
                $totalBytes += strlen($name) + strlen($value);
                $validated[$name] = $value;
                continue;
            }
            throw new InvalidTranslationParameterException('Translation parameter values must be valid UTF-8 strings or finite scalars.');
        }
        if ($totalBytes > 262144) {
            throw new InvalidTranslationParameterException('Translation parameters exceed the 262144-byte limit.');
        }

        return $validated;
    }

    private static function pluralCategory(string $locale, int|float $count): string
    {
        if (!class_exists(MessageFormatter::class)) {
            throw new IntlExtensionRequiredException('The intl extension is required for locale-aware plural categories.');
        }
        $pattern = '{count, plural, zero{zero} one{one} two{two} few{few} many{many} other{other}}';
        try {
            $category = MessageFormatter::formatMessage(IntlLocaleIdentifier::fromLanguageTag($locale), $pattern, ['count' => $count]);
        } catch (IntlException $exception) {
            throw new InvalidCatalogException('The locale plural rule could not be evaluated.', 0, $exception);
        }
        if (!is_string($category) || !in_array($category, ['zero', 'one', 'two', 'few', 'many', 'other'], true)) {
            throw new InvalidCatalogException('The locale plural rule could not be evaluated.');
        }
        return $category;
    }
}
