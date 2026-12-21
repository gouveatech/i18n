<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Locale;

use GouveaTech\I18n\Exception\InvalidLocaleException;

final class LocaleNormalizer
{
    public static function normalize(string $locale): string
    {
        if ($locale === '' || strlen($locale) > 63 || preg_match('/^[A-Za-z]{2,8}(?:[-_][A-Za-z0-9]{1,8})*$/D', $locale) !== 1) {
            throw new InvalidLocaleException('The locale identifier is invalid.');
        }

        $parts = preg_split('/[-_]/', $locale);
        if ($parts === false) {
            throw new InvalidLocaleException('The locale identifier is invalid.');
        }

        foreach ($parts as $index => $part) {
            if ($index === 0) {
                $parts[$index] = strtolower($part);
            } elseif (strlen($part) === 4 && ctype_alpha($part)) {
                $parts[$index] = strtoupper($part[0]) . strtolower(substr($part, 1));
            } elseif ((strlen($part) === 2 && ctype_alpha($part)) || (strlen($part) === 3 && ctype_digit($part))) {
                $parts[$index] = strtoupper($part);
            } else {
                $parts[$index] = strtolower($part);
            }
        }

        return implode('-', $parts);
    }
}
