<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Catalog;

use GouveaTech\I18n\Locale\LocaleNormalizer;

/** @internal Catalog source for applications that already load translations. */
final class ArrayCatalogLoader implements CatalogLoaderInterface
{
    /** @var array<string, array<string, Catalog>> */
    private array $catalogs = [];

    /** @param array<array-key, mixed> $catalogs locale => domain => messages */
    public function __construct(array $catalogs)
    {
        foreach ($catalogs as $locale => $domains) {
            if (!is_string($locale) || !is_array($domains)) {
                throw new \InvalidArgumentException('Catalog sources must map locale strings to domain maps.');
            }
            $normalizedLocale = LocaleNormalizer::normalize($locale);
            foreach ($domains as $domain => $messages) {
                if (!is_string($domain) || !is_array($messages)) {
                    throw new \InvalidArgumentException('Catalog domains must map strings to message arrays.');
                }
                if (isset($this->catalogs[$normalizedLocale][$domain])) {
                    throw new \InvalidArgumentException('Duplicate catalog after locale normalization.');
                }
                $this->catalogs[$normalizedLocale][$domain] = new Catalog($normalizedLocale, $domain, $messages);
            }
        }
    }

    public function load(string $locale, string $domain): ?Catalog
    {
        $locale = LocaleNormalizer::normalize($locale);
        Catalog::assertDomain($domain);
        return $this->catalogs[$locale][$domain] ?? null;
    }
}
