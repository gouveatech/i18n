<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Formatting;

use GouveaTech\I18n\Exception\IntlFormattingException;
use GouveaTech\I18n\Locale\LocaleNormalizer;
use Locale;
use ResourceBundle;

final class IntlLocaleIdentifier
{
    public static function fromLanguageTag(string $locale): string
    {
        IntlLocalizedFormatter::assertIntl();
        $normalized = LocaleNormalizer::normalize($locale);
        $identifier = IntlLocalizedFormatter::guard(static fn (): ?string => Locale::canonicalize($normalized));
        if ($identifier === null) {
            throw new IntlFormattingException('The locale tag is not supported by ICU.');
        }
        $availableLocales = IntlLocalizedFormatter::guard(static fn (): array|false => ResourceBundle::getLocales(''));
        $baseIdentifier = explode('@', $identifier, 2)[0];
        if ($availableLocales === false || !in_array($baseIdentifier, $availableLocales, true)) {
            throw new IntlFormattingException('The requested locale has no matching ICU locale data.');
        }
        return $identifier;
    }
}
