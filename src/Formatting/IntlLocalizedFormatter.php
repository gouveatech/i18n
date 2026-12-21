<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Formatting;

use DateTimeInterface;
use GouveaTech\I18n\Exception\IntlExtensionRequiredException;
use GouveaTech\I18n\Exception\IntlFormattingException;
use DateTimeZone;
use IntlDateFormatter;
use IntlException;
use NumberFormatter;
use Throwable;

final class IntlLocalizedFormatter implements LocalizedFormatter
{
    private const DATE_STYLES = [
        'short' => 3,
        'medium' => 2,
        'long' => 1,
        'full' => 0,
    ];

    public function date(DateTimeInterface $value, string $locale, string $style = 'medium'): string
    {
        $formatter = $this->dateFormatter($value, $locale, $style, 'none');
        $result = self::guard(static fn (): string|false => $formatter->format($value->getTimestamp()));
        return is_string($result) ? $result : throw new IntlFormattingException('The date could not be formatted for the requested locale.');
    }

    public function dateTime(DateTimeInterface $value, string $locale, string $dateStyle = 'medium', string $timeStyle = 'short'): string
    {
        $formatter = $this->dateFormatter($value, $locale, $dateStyle, $timeStyle);
        $result = self::guard(static fn (): string|false => $formatter->format($value->getTimestamp()));
        return is_string($result) ? $result : throw new IntlFormattingException('The date and time could not be formatted for the requested locale.');
    }

    public function number(int|float $value, string $locale, int $minimumFractionDigits = 0, int $maximumFractionDigits = 3): string
    {
        if (is_float($value) && !is_finite($value)) {
            throw new \InvalidArgumentException('Numbers must be finite.');
        }
        self::assertFractionDigits($minimumFractionDigits, $maximumFractionDigits);
        $formatter = $this->numberFormatter($locale, 'decimal');
        if (!self::guard(static fn (): bool => $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $minimumFractionDigits))
            || !self::guard(static fn (): bool => $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $maximumFractionDigits))) {
            throw new IntlFormattingException('The requested number precision could not be applied.');
        }
        $result = self::guard(static fn (): string|false => $formatter->format($value));
        return is_string($result) ? $result : throw new IntlFormattingException('The number could not be formatted for the requested locale.');
    }

    public function percent(float $fraction, string $locale, int $maximumFractionDigits = 2): string
    {
        if (!is_finite($fraction) || $maximumFractionDigits < 0 || $maximumFractionDigits > 18) {
            throw new \InvalidArgumentException('A finite fraction and 0 to 18 fraction digits are required.');
        }
        $formatter = $this->numberFormatter($locale, 'percent');
        if (!self::guard(static fn (): bool => $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $maximumFractionDigits))) {
            throw new IntlFormattingException('The requested percentage precision could not be applied.');
        }
        $result = self::guard(static fn (): string|false => $formatter->format($fraction));
        return is_string($result) ? $result : throw new IntlFormattingException('The percentage could not be formatted for the requested locale.');
    }

    public function currency(float $amount, string $currencyCode, string $locale): string
    {
        if (!is_finite($amount) || preg_match('/^[A-Z]{3}$/D', $currencyCode) !== 1) {
            throw new \InvalidArgumentException('A finite amount and three-letter currency code are required.');
        }
        $formatter = $this->numberFormatter($locale, 'currency');
        $result = self::guard(static fn (): string|false => $formatter->formatCurrency($amount, $currencyCode));
        return is_string($result) ? $result : throw new IntlFormattingException('The currency could not be formatted for the requested locale.');
    }

    /** @return NumberFormatter */
    public function numberFormatter(string $locale, string $style): NumberFormatter
    {
        self::assertIntl();
        $styleValue = match ($style) {
            'decimal' => NumberFormatter::DECIMAL,
            'percent' => NumberFormatter::PERCENT,
            'currency' => NumberFormatter::CURRENCY,
            default => throw new \InvalidArgumentException('The number formatter style is not supported.'),
        };
        try {
            $formatter = new NumberFormatter(IntlLocaleIdentifier::fromLanguageTag($locale), $styleValue);
        } catch (Throwable $exception) {
            throw new IntlFormattingException('The locale number formatter could not be created.', 0, $exception);
        }
        return $formatter;
    }

    /**
     * Runs an intl call so that intl.use_exceptions=1 still yields this package's typed exception.
     *
     * @template T
     * @param callable(): T $operation
     * @return T
     * @internal
     */
    public static function guard(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (IntlException $exception) {
            throw new IntlFormattingException('The intl extension could not complete the formatting operation.', 0, $exception);
        }
    }

    public static function assertIntl(): void
    {
        if (!extension_loaded('intl') || !class_exists(NumberFormatter::class) || !class_exists(IntlDateFormatter::class)) {
            throw new IntlExtensionRequiredException('The intl extension is required for locale-aware formatting and plural rules.');
        }
    }

    private function dateFormatter(DateTimeInterface $value, string $locale, string $dateStyle, string $timeStyle): IntlDateFormatter
    {
        self::assertIntl();
        if (!isset(self::DATE_STYLES[$dateStyle]) || ($timeStyle !== 'none' && !isset(self::DATE_STYLES[$timeStyle]))) {
            throw new \InvalidArgumentException('Date styles must be short, medium, long or full.');
        }
        // Region identifiers keep their DST rules. Offsets ("+05:30") and abbreviations ("CEST",
        // "Z") are fixed offsets that ICU cannot resolve by name, so they use the value's offset.
        $timezone = $value->getTimezone()->getName();
        if (!self::isTimezoneIdentifier($timezone)) {
            $timezone = 'GMT' . $value->format('P');
        }
        try {
            $formatter = new IntlDateFormatter(
                IntlLocaleIdentifier::fromLanguageTag($locale),
                self::DATE_STYLES[$dateStyle],
                $timeStyle === 'none' ? -1 : self::DATE_STYLES[$timeStyle],
                $timezone,
            );
        } catch (Throwable $exception) {
            throw new IntlFormattingException('The locale date formatter could not be created.', 0, $exception);
        }
        return $formatter;
    }

    private static function isTimezoneIdentifier(string $name): bool
    {
        /** @var array<string, true>|null $identifiers */
        static $identifiers = null;
        $identifiers ??= array_fill_keys(DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true);
        return isset($identifiers[$name]);
    }

    private static function assertFractionDigits(int $minimum, int $maximum): void
    {
        if ($minimum < 0 || $maximum < $minimum || $maximum > 18) {
            throw new \InvalidArgumentException('Fraction digits must be between 0 and 18, with minimum no greater than maximum.');
        }
    }
}
