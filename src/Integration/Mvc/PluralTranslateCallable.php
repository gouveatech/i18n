<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Integration\Mvc;

use GouveaTech\I18n\Translation\TranslatorInterface;

final class PluralTranslateCallable
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly ?string $locale,
        private readonly string $domain,
    ) {
    }

    /** @param array<array-key, mixed> $parameters */
    public function __invoke(string $key, int|float $count, array $parameters = []): string
    {
        return $this->translator->plural($key, $count, $parameters, $this->domain, $this->locale);
    }
}
