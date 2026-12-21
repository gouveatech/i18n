<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Integration\Mvc;

use GouveaTech\I18n\Translation\TranslatorInterface;

final class TranslateCallable
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly ?string $locale,
        private readonly string $domain,
    ) {
    }

    /** @param array<array-key, mixed> $parameters */
    public function __invoke(string $key, array $parameters = []): string
    {
        return $this->translator->translate($key, $parameters, $this->domain, $this->locale);
    }
}
