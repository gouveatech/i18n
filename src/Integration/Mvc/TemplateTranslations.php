<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Integration\Mvc;

use GouveaTech\I18n\Translation\TranslatorInterface;

/** Explicit translation closures for one MVC render call; returned strings still require contextual escaping. */
final class TemplateTranslations
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly ?string $locale = null,
        private readonly string $domain = 'messages',
    ) {
    }

    /** @return array{t: TranslateCallable, plural: PluralTranslateCallable} */
    public function variables(): array
    {
        return [
            't' => new TranslateCallable($this->translator, $this->locale, $this->domain),
            'plural' => new PluralTranslateCallable($this->translator, $this->locale, $this->domain),
        ];
    }
}
