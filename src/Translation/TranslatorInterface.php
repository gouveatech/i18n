<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Translation;

interface TranslatorInterface
{
    /** @param array<array-key, mixed> $parameters */
    public function translate(
        string $key,
        array $parameters = [],
        ?string $domain = null,
        ?string $locale = null,
    ): string;

    /** @param array<array-key, mixed> $parameters */
    public function plural(
        string $key,
        int|float $count,
        array $parameters = [],
        ?string $domain = null,
        ?string $locale = null,
    ): string;
}
