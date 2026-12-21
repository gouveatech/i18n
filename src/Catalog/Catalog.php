<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Catalog;

use GouveaTech\I18n\Exception\InvalidCatalogException;
use GouveaTech\I18n\Locale\LocaleNormalizer;

/** An immutable, validated translation catalog. */
final class Catalog
{
    public const MAX_TOTAL_BYTES = 4194304;
    private const PLURAL_CATEGORIES = ['zero' => true, 'one' => true, 'two' => true, 'few' => true, 'many' => true, 'other' => true];

    public readonly string $locale;
    public readonly string $domain;

    /** @var array<array-key, mixed> Keys are validated segments; PHP stores digit-only ones as int. */
    private readonly array $messages;

    /** @param array<array-key, mixed> $messages */
    public function __construct(
        string $locale,
        string $domain,
        array $messages,
    ) {
        $this->locale = LocaleNormalizer::normalize($locale);
        self::assertDomain($domain);
        $this->domain = $domain;
        $entries = 0;
        $totalBytes = 0;
        $validatedMessages = self::validateMap($messages, 0, $entries, $totalBytes);
        if ($entries > 10000) {
            throw new InvalidCatalogException('A catalog cannot contain more than 10000 entries.');
        }
        $this->messages = $validatedMessages;
    }

    public static function assertDomain(string $domain): void
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,63}$/D', $domain) !== 1) {
            throw new InvalidCatalogException('The catalog domain is invalid.');
        }
    }

    public static function assertKey(string $key): void
    {
        if ($key === '' || strlen($key) > 512 || preg_match('/^[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*$/D', $key) !== 1) {
            throw new InvalidCatalogException('The translation key is invalid.');
        }
    }

    /** @return string|array<string, string>|null */
    public function find(string $key): string|array|null
    {
        self::assertKey($key);
        $value = $this->messages;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return null;
            }
            $value = $value[$segment];
        }

        if (is_string($value)) {
            return $value;
        }
        if (!is_array($value) || !self::isPluralMap($value)) {
            throw new InvalidCatalogException('A translation key resolved to a nested catalog instead of a message.');
        }

        $pluralForms = [];
        foreach ($value as $form => $message) {
            if (!is_string($form) || !is_string($message)) {
                throw new InvalidCatalogException('Plural forms must be strings keyed by ICU category.');
            }
            $pluralForms[$form] = $message;
        }
        return $pluralForms;
    }

    /** @return array<string, string> Flattened message strings; plural entries are omitted. */
    public function flatMessages(): array
    {
        return self::flatten($this->messages, '', false);
    }

    /**
     * Flattened messages in which a plural map at "path" contributes "path" (its other form) and
     * "path.<category>" for each other category, the layout Validator uses for "min.string" and
     * "min.string.one".
     *
     * @internal Used by the Validator adapter.
     * @return array<string, string>
     */
    public function flatMessagesWithPluralForms(): array
    {
        return self::flatten($this->messages, '', true);
    }

    /**
     * @param array<array-key, mixed> $messages
     * @return array<array-key, mixed>
     */
    private static function validateMap(array $messages, int $depth, int &$entries, int &$totalBytes): array
    {
        if ($depth > 32) {
            throw new InvalidCatalogException('Catalog nesting cannot exceed 32 levels.');
        }
        $validated = [];
        foreach ($messages as $key => $value) {
            // PHP turns digit-only keys such as "404" into integers; they are valid key segments.
            if (is_int($key)) {
                $key = (string) $key;
            }
            if (preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $key) !== 1) {
                throw new InvalidCatalogException('Catalog keys must use letters, digits, underscore or hyphen.');
            }
            $entries++;
            $totalBytes += strlen($key);
            if ($entries > 10000 || $totalBytes > self::MAX_TOTAL_BYTES) {
                throw new InvalidCatalogException('The catalog exceeds its entry or byte limit.');
            }
            if (is_string($value)) {
                $totalBytes += strlen($value);
                if (strlen($value) > 65536 || preg_match('//u', $value) !== 1) {
                    throw new InvalidCatalogException('Catalog messages must be valid UTF-8 and at most 65536 bytes.');
                }
                if ($totalBytes > self::MAX_TOTAL_BYTES) {
                    throw new InvalidCatalogException('The catalog exceeds its 4194304-byte limit.');
                }
                $validated[$key] = $value;
                continue;
            }
            if (!is_array($value) || $value === []) {
                throw new InvalidCatalogException('Catalog values must be strings, nested maps or plural maps.');
            }
            if (self::isPluralMap($value)) {
                if (!array_key_exists('other', $value)) {
                    throw new InvalidCatalogException('Plural maps require an other form.');
                }
                $pluralForms = [];
                foreach ($value as $formKey => $form) {
                    if (!is_string($formKey) || !is_string($form) || strlen($form) > 65536 || preg_match('//u', $form) !== 1) {
                        throw new InvalidCatalogException('Plural forms must be valid UTF-8 strings at most 65536 bytes.');
                    }
                    $entries++;
                    $totalBytes += strlen($formKey) + strlen($form);
                    if ($entries > 10000 || $totalBytes > self::MAX_TOTAL_BYTES) {
                        throw new InvalidCatalogException('The catalog exceeds its entry or byte limit.');
                    }
                    $pluralForms[$formKey] = $form;
                }
                $validated[$key] = $pluralForms;
                continue;
            }
            $validated[$key] = self::validateMap($value, $depth + 1, $entries, $totalBytes);
            if ($totalBytes > self::MAX_TOTAL_BYTES) {
                throw new InvalidCatalogException('The catalog exceeds its 4194304-byte limit.');
            }
        }
        return $validated;
    }

    /** @param array<array-key, mixed> $value */
    private static function isPluralMap(array $value): bool
    {
        foreach ($value as $key => $_) {
            if (!is_string($key) || !isset(self::PLURAL_CATEGORIES[$key])) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param array<array-key, mixed> $messages
     * @return array<string, string>
     */
    private static function flatten(array $messages, string $prefix, bool $withPluralForms): array
    {
        $flat = [];
        foreach ($messages as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;
            if (is_string($value)) {
                $flat[$path] = $value;
            } elseif (is_array($value) && !self::isPluralMap($value)) {
                $flat = array_merge($flat, self::flatten($value, $path, $withPluralForms));
            } elseif (is_array($value) && $withPluralForms) {
                foreach ($value as $category => $form) {
                    if (is_string($form)) {
                        $flat[$category === 'other' ? $path : $path . '.' . $category] = $form;
                    }
                }
            }
        }
        return $flat;
    }
}
