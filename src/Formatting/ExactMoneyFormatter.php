<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Formatting;

use GouveaTech\I18n\Exception\IntlFormattingException;
use GouveaTech\I18n\Locale\LocaleNormalizer;
use NumberFormatter;

/** Formats exact decimal money strings without converting them to float. */
final class ExactMoneyFormatter
{
    public function __construct(private readonly IntlLocalizedFormatter $intl = new IntlLocalizedFormatter())
    {
    }

    public function format(string $decimalAmount, string $currencyCode, int $fractionDigits, string $locale): string
    {
        if (preg_match('/^-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/D', $decimalAmount) !== 1
            || preg_match('/^[A-Z]{3}$/D', $currencyCode) !== 1
            || $fractionDigits < 0
            || $fractionDigits > 18) {
            throw new \InvalidArgumentException('An exact decimal amount, currency code and scale are required.');
        }
        $parts = explode('.', ltrim($decimalAmount, '-'), 2);
        $integer = $parts[0];
        $fraction = $parts[1] ?? '';
        if (strlen($integer) > 512 || strlen($fraction) !== $fractionDigits) {
            throw new \InvalidArgumentException('The exact decimal amount does not match the requested scale or size limit.');
        }

        $formatter = $this->intl->numberFormatter($locale, 'decimal');
        $groupSymbol = IntlLocalizedFormatter::guard(static fn (): string => $formatter->getSymbol(NumberFormatter::GROUPING_SEPARATOR_SYMBOL));
        $decimalSymbol = IntlLocalizedFormatter::guard(static fn (): string => $formatter->getSymbol(NumberFormatter::DECIMAL_SEPARATOR_SYMBOL));
        $minusSymbol = IntlLocalizedFormatter::guard(static fn (): string => $formatter->getSymbol(NumberFormatter::MINUS_SIGN_SYMBOL));
        $pattern = IntlLocalizedFormatter::guard(static fn (): string => $formatter->getPattern());
        $groupSizes = self::groupSizes($pattern);
        $groups = [];
        $size = $groupSizes[0];
        while (strlen($integer) > $size) {
            array_unshift($groups, substr($integer, -$size));
            $integer = substr($integer, 0, -$size);
            $size = $groupSizes[1] ?? $groupSizes[0];
        }
        array_unshift($groups, $integer);
        $integer = implode($groupSymbol, $groups);

        $digits = self::digitMap($formatter);
        $integer = self::localizeDigits($integer, $digits);
        if ($fraction !== '') {
            $fraction = self::localizeDigits($fraction, $digits);
            $integer .= $decimalSymbol . $fraction;
        }
        if (str_starts_with($decimalAmount, '-')) {
            $integer = $minusSymbol . $integer;
        }
        return $integer . "\u{00A0}" . $currencyCode;
    }

    /** @return list<int> primary and secondary grouping widths */
    private static function groupSizes(string $pattern): array
    {
        $integerPattern = explode(';', $pattern, 2)[0];
        $integerPattern = explode('.', $integerPattern, 2)[0];
        $groups = explode(',', $integerPattern);
        if (count($groups) < 2) {
            return [3];
        }
        $sizes = [];
        foreach (array_reverse($groups) as $group) {
            $sizes[] = substr_count($group, '#') + substr_count($group, '0');
        }
        $sizes[0] = max(1, $sizes[0]);
        if (isset($sizes[1])) {
            $sizes[1] = max(1, $sizes[1]);
        }
        if (count($sizes) === 2) {
            $sizes[1] = $sizes[0];
        }
        return array_slice($sizes, 0, 2);
    }

    /** @return list<string> */
    private static function digitMap(NumberFormatter $formatter): array
    {
        $digits = [];
        for ($digit = 0; $digit <= 9; $digit++) {
            $localized = IntlLocalizedFormatter::guard(static fn (): string|false => $formatter->format($digit, NumberFormatter::TYPE_INT32));
            if (!is_string($localized) || $localized === '') {
                throw new IntlFormattingException('A localized digit could not be rendered.');
            }
            $digits[] = $localized;
        }
        return $digits;
    }

    /** @param list<string> $digits */
    private static function localizeDigits(string $value, array $digits): string
    {
        $localized = preg_replace_callback('/[0-9]/', static fn (array $match): string => $digits[(int) $match[0]], $value);
        return $localized ?? throw new IntlFormattingException('The exact decimal digits could not be localized.');
    }
}
