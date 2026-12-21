<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Integration\Multitenant;

use Closure;
use GouveaTech\I18n\Exception\TenantLocaleUnavailableException;
use GouveaTech\I18n\Locale\LocaleContextInterface;

/** Maps a trusted tenant ID to a locale without making Multitenant a runtime dependency. */
final class TenantLocaleScope
{
    /** @param Closure(string): mixed $localeForTenant returns the tenant's locale or null; any other result is refused */
    public function __construct(
        private readonly LocaleContextInterface $context,
        private readonly Closure $localeForTenant,
    ) {
    }

    /** @param callable(string): mixed $callback */
    public function run(string $tenantId, callable $callback): mixed
    {
        if ($tenantId === '' || strlen($tenantId) > 128 || preg_match('//u', $tenantId) !== 1) {
            throw new TenantLocaleUnavailableException('A valid tenant identity is required to select a tenant locale.');
        }
        $locale = ($this->localeForTenant)($tenantId);
        if ($locale === null) {
            throw new TenantLocaleUnavailableException('No locale is configured for the active tenant.');
        }
        if (!is_string($locale)) {
            throw new TenantLocaleUnavailableException('The tenant locale resolver must return a locale string or null.');
        }
        return $this->context->run($locale, $callback);
    }
}
