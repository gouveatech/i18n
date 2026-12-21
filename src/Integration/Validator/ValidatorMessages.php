<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Integration\Validator;

use GouveaTech\I18n\Catalog\CatalogLoaderInterface;
use GouveaTech\I18n\Exception\CatalogNotFoundException;
use GouveaTech\I18n\Locale\LocaleNormalizer;

/** Supplies a flat message map to consumers such as Validator without requiring that package. */
final class ValidatorMessages
{
    public function __construct(private readonly CatalogLoaderInterface $catalogs)
    {
    }

    /**
     * Plural maps expand to "path" (other form) and "path.<category>", so a catalog entry
     * {"min": {"string": {"one": "...", "other": "..."}}} supplies Validator's "min.string" and
     * "min.string.one" keys.
     *
     * @return array<string, string>
     */
    public function forLocale(string $locale, string $domain = 'validation'): array
    {
        $normalized = LocaleNormalizer::normalize($locale);
        $catalog = $this->catalogs->load($normalized, $domain);
        if ($catalog === null) {
            throw new CatalogNotFoundException('The requested validation catalog was not found.');
        }
        return $catalog->flatMessagesWithPluralForms();
    }
}
