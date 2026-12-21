# API

## Translator

- `TranslatorInterface::translate(key, parameters, domain, locale)` returns a localized message or the key
  when the configured missing behavior is `RETURN_KEY`; `THROW_EXCEPTION` raises `MissingTranslationException`.
- `TranslatorInterface::plural(key, count, parameters, domain, locale)` selects ICU category forms or formats
  an ICU plural pattern. It throws `IntlExtensionRequiredException` when `ext-intl` is unavailable.
- Parameter placeholders use `{name}`. At most 128 parameters and 262144 combined bytes are accepted per
  translation call. The translator does not perform output escaping.

## Catalogs

`CatalogLoaderInterface::load(locale, domain)` returns an immutable `Catalog` or `null`. Catalog keys are
hierarchical dot paths. A plural map may contain the ICU categories `zero`, `one`, `two`, `few`, `many` and
must contain `other`. `FileCatalogLoader` reads `<root>/<locale>/<domain>.json` or `.php`; PHP files are trusted
code. Catalogs are limited to 4 MiB, JSON catalogs cannot exceed the configured byte limit, nesting is limited
to 32, and the total entry count is limited to 10000.

## Locale context and negotiation

`LocaleContextInterface::run(locale, callback)` pushes a canonical locale and restores the previous value in
`finally`. Stacks are isolated by object and Fiber. `AcceptLanguageNegotiator::resolve()` takes an optional
header, ordered supported locale list and required default locale.

## Formatters

`IntlLocalizedFormatter` requires `ext-intl` for all methods and rejects non-finite values. Its `currency()`
method accepts a float, so applications with exact money values should call `ExactMoneyFormatter` with the
decimal string and currency scale. Exact money output uses localized separators and digits plus an ISO code.
