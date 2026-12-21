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

        // BCP 47 casing: language lowercase, script (position 1) title case, region (position 1, or 2
        // after a script) uppercase. Variants, singletons and extension/private-use subtags are
        // lowercase, so "en-US-u-nu-latn" keeps its canonical spelling.
        $scriptSeen = false;
        foreach ($parts as $index => $part) {
            $lower = strtolower($part);
            $isRegionPosition = $index === 1 || ($index === 2 && $scriptSeen);
            if ($index === 1 && strlen($part) === 4 && ctype_alpha($part)) {
                $parts[$index] = ucfirst($lower);
                $scriptSeen = true;
            } elseif ($isRegionPosition && ((strlen($part) === 2 && ctype_alpha($part)) || (strlen($part) === 3 && ctype_digit($part)))) {
                $parts[$index] = strtoupper($part);
            } else {
                $parts[$index] = $lower;
            }
        }

        return implode('-', $parts);
    }
}
