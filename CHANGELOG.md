# Changelog

## 0.2.0 - 2026-12-28

- Apply the approved GouveaTech source-available license terms. The published `v0.1.0` release remains under MIT.
- Update installation guidance to select the source-available series.
- No PHP API or runtime requirements changed.

## 0.1.0 - 2026-12-21

First stable release, after an independent audit.

- Initial release: translation catalogs, locale negotiation and Fiber-local scope, explicit fallback,
  pluralization, localized formatting and optional framework adapters.
- Independent audit GT-FRAMEWORK-019-AUDIT fixes before release:
  - `AcceptLanguageNegotiator` falls back to the first supported locale of the same language, as documented
    (`pt-PT` selects `pt-BR`, `pt-BR` selects `pt`), without overriding `q=0` exclusions.
  - Fallback chains include every truncation parent (`zh-Hant-TW` → `zh-Hant` → `zh`).
  - Locale normalization keeps BCP 47 casing for variants and extensions (`ar-EG-u-nu-latn`).
  - Digit-only key segments (`errors.404`) are accepted.
  - JSON catalogs with repeated member names, arrays or a non-object root are rejected.
  - `FileCatalogLoader` parses each catalog once per instance instead of on every lookup.
  - `ValidatorMessages` expands plural maps to Validator's `min.string` / `min.string.one` keys.
  - Dates with abbreviation time zones (`CEST`) format at the value's offset instead of failing.
  - `TenantLocaleScope` refuses a non-string resolver result with `TenantLocaleUnavailableException`.
  - With `intl.use_exceptions=1`, intl errors keep the typed `InvalidCatalogException`/`IntlFormattingException`.
