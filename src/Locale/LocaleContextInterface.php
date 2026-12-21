<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Locale;

interface LocaleContextInterface
{
    public function current(): ?string;

    /** @param callable(string): mixed $callback */
    public function run(string $locale, callable $callback): mixed;
}
