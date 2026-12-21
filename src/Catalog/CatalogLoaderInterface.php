<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Catalog;

interface CatalogLoaderInterface
{
    /** Return null when the requested locale/domain catalog does not exist. */
    public function load(string $locale, string $domain): ?Catalog;
}
