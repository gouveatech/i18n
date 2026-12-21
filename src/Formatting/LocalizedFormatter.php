<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Formatting;

use DateTimeInterface;

interface LocalizedFormatter
{
    public function date(DateTimeInterface $value, string $locale, string $style = 'medium'): string;

    public function dateTime(DateTimeInterface $value, string $locale, string $dateStyle = 'medium', string $timeStyle = 'short'): string;

    public function number(int|float $value, string $locale, int $minimumFractionDigits = 0, int $maximumFractionDigits = 3): string;

    public function percent(float $fraction, string $locale, int $maximumFractionDigits = 2): string;

    public function currency(float $amount, string $currencyCode, string $locale): string;
}
