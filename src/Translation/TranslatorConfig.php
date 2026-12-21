<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Translation;

use GouveaTech\I18n\Exception\InvalidLocaleException;
use GouveaTech\I18n\Locale\LocaleNormalizer;

final class TranslatorConfig
{
    public readonly string $defaultLocale;
    public readonly string $fallbackLocale;

    /** @var array<string, list<string>> */
    private readonly array $fallbacks;

    /** @param array<array-key, mixed> $fallbacks locale => ordered fallback locales */
    public function __construct(
        string $defaultLocale = 'en-US',
        string $fallbackLocale = 'en-US',
        array $fallbacks = [],
        public readonly string $defaultDomain = 'messages',
        public readonly MissingTranslationBehavior $missingBehavior = MissingTranslationBehavior::RETURN_KEY,
    ) {
        $this->defaultLocale = LocaleNormalizer::normalize($defaultLocale);
        $this->fallbackLocale = LocaleNormalizer::normalize($fallbackLocale);
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,63}$/D', $defaultDomain) !== 1) {
            throw new \InvalidArgumentException('The default translation domain is invalid.');
        }
        $normalized = [];
        foreach ($fallbacks as $locale => $chain) {
            if (!is_string($locale) || !is_array($chain) || !array_is_list($chain)) {
                throw new InvalidLocaleException('Each locale fallback must be an ordered list.');
            }
            $key = LocaleNormalizer::normalize($locale);
            if (array_key_exists($key, $normalized)) {
                throw new InvalidLocaleException('Locale fallback identifiers must be unique after normalization.');
            }
            $normalized[$key] = [];
            foreach ($chain as $fallback) {
                if (!is_string($fallback)) {
                    throw new InvalidLocaleException('Fallback locales must be strings.');
                }
                $normalized[$key][] = LocaleNormalizer::normalize($fallback);
            }
            if (count(array_unique($normalized[$key])) !== count($normalized[$key])) {
                throw new InvalidLocaleException('A locale fallback list cannot contain duplicates.');
            }
        }
        $this->fallbacks = $normalized;
        $this->assertNoFallbackCycles();
    }

    /** @return list<string> */
    public function chain(string $locale): array
    {
        $locale = LocaleNormalizer::normalize($locale);
        $result = [];
        $visited = [];
        $visit = function (string $current) use (&$visit, &$result, &$visited): void {
            if (isset($visited[$current])) {
                return;
            }
            $visited[$current] = true;
            $result[] = $current;
            foreach ($this->fallbacks[$current] ?? [] as $fallback) {
                $visit($fallback);
            }
        };
        $visit($locale);

        foreach (self::parents($locale) as $parent) {
            if (!isset($visited[$parent])) {
                $result[] = $parent;
                $visited[$parent] = true;
            }
        }
        foreach ([$this->fallbackLocale, $this->defaultLocale] as $fallback) {
            if (!isset($visited[$fallback])) {
                $result[] = $fallback;
                $visited[$fallback] = true;
            }
        }

        return $result;
    }

    /**
     * Truncation parents, most specific first: zh-Hant-TW gives zh-Hant then zh, so a script is never
     * skipped in favour of the bare language. Extension and private-use sequences are dropped whole.
     *
     * @return list<string>
     */
    private static function parents(string $locale): array
    {
        $parts = explode('-', $locale);
        foreach ($parts as $index => $part) {
            if ($index > 0 && strlen($part) === 1) {
                $parts = array_slice($parts, 0, $index);
                break;
            }
        }
        $parents = [];
        if (count($parts) !== count(explode('-', $locale))) {
            $parents[] = implode('-', $parts);
        }
        for ($length = count($parts) - 1; $length >= 1; $length--) {
            $parents[] = implode('-', array_slice($parts, 0, $length));
        }
        return $parents;
    }

    private function assertNoFallbackCycles(): void
    {
        $done = [];
        $active = [];
        $visit = function (string $locale) use (&$visit, &$done, &$active): void {
            if (isset($done[$locale])) {
                return;
            }
            if (isset($active[$locale])) {
                throw new InvalidLocaleException('Locale fallback configuration contains a cycle.');
            }
            $active[$locale] = true;
            foreach ($this->fallbacks[$locale] ?? [] as $fallback) {
                $visit($fallback);
            }
            unset($active[$locale]);
            $done[$locale] = true;
        };
        foreach (array_keys($this->fallbacks) as $locale) {
            $visit($locale);
        }
    }
}
