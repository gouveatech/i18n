# GouveaTech I18n

Framework-agnostic translation, locale context, negotiation and localized formatting for PHP 8.1–8.5.
The runtime has no required package dependencies. PHP and JSON catalogs, hierarchical keys, explicit fallback
chains and Fiber-local locale context are provided. ICU plural rules and localized formatting require `ext-intl`.

Status: **0.2.0**, source-available release; the PHP API and runtime requirements are unchanged.

## Install

```sh
composer require gouveatech/i18n:^0.2.0
```

For date, number, percent, currency and locale plural formatting, install/enable PHP's `intl` extension.
Without it, ordinary translation and interpolation continue to work; plural selection and formatting throw
`IntlExtensionRequiredException` instead of silently using incorrect locale rules.

## Translate

```php
use GouveaTech\I18n\Catalog\FileCatalogLoader;
use GouveaTech\I18n\Locale\LocaleContext;
use GouveaTech\I18n\Translation\Translator;
use GouveaTech\I18n\Translation\TranslatorConfig;

$catalogs = new FileCatalogLoader(__DIR__ . '/translations');
$localeContext = new LocaleContext();
$translator = new Translator(
    $catalogs,
    $localeContext,
    new TranslatorConfig(defaultLocale: 'en-US', fallbackLocale: 'en-US'),
);

$localeContext->run('pt-BR', function () use ($translator): void {
    echo $translator->translate('account.welcome', ['name' => 'Ada'], domain: 'messages');
});
```

Catalog files use `translations/<locale>/<domain>.json` or `.php`. Do not provide both formats for the same
locale and domain. PHP catalogs are executable trusted application code. JSON catalogs are data and are
validated for structure, UTF-8, depth, entry count and configured byte size. Catalogs are limited to 4 MiB,
10000 entries and 32 nested map levels. A JSON catalog must be an object; repeated member names and JSON arrays
are rejected because `json_decode()` would otherwise keep only the last duplicate or turn a list into numeric
keys. Digit-only segments such as `errors.404` are valid keys. A map whose keys are all plural categories
(`zero`, `one`, `two`, `few`, `many`, `other`) is a plural map and must contain `other`.

A `FileCatalogLoader` parses each catalog file once and reuses the immutable result for later lookups; create a
new loader to pick up edited files in a long-running worker. Missing catalogs are not remembered.

```json
{
  "account": { "welcome": "Welcome, {name}." },
  "cart": {
    "items": { "zero": "Empty", "one": "{count} item", "other": "{count} items" }
  }
}
```

## Fallback

For a locale such as `zh-Hant-TW` the translator tries the locale itself, its configured fallbacks in order, its
truncation parents (`zh-Hant`, then `zh`; extension sequences such as `-u-nu-latn` are dropped whole), then the
configured fallback locale and the default locale. A script is therefore never skipped in favour of the bare
language. Locale tags are normalized to BCP 47 casing (`pt_br` becomes `pt-BR`, `AR-eg-U-NU-LATN` becomes
`ar-EG-u-nu-latn`); catalog directories must use the normalized spelling.

## Interpolation

Hierarchical keys use dot-separated segments. Interpolation accepts finite scalar values and valid UTF-8
strings (at most 128 parameters and 262144 combined parameter bytes per call). It does not HTML-escape output. Escape at the final HTML, attribute, URL, JavaScript or other output
context using that context's encoder.

## Plural forms and formatting

`TranslatorInterface::plural()` uses ICU plural categories for a category map (`zero`, `one`, `two`, `few`,
`many`, `other`) or an ICU plural message pattern. `ext-intl` is required for both forms because plural rules
vary by locale. Use an ICU exact selector such as `=0` when a message needs a special exact-count branch.

`IntlLocalizedFormatter` formats `DateTimeInterface`, finite numbers, fractions as percentages and floating
point currency amounts through `ext-intl`. For precise money, use `ExactMoneyFormatter::format()` with the
exact decimal string, currency code and minor-unit scale. It never converts the amount to float; output uses
the locale's separators and digits and appends an unambiguous ISO currency code.

## Scope and security

`LocaleContext` has an independent stack per object and Fiber. Keep one context instance per execution scope;
Core integration registers it with Core's `SCOPED` lifetime. Tenant locale selection is explicit and accepts a
trusted tenant ID-to-locale resolver. This package does not infer or authorize tenant identity.

`AcceptLanguageNegotiator` accepts a bounded `Accept-Language` header, ignores malformed ranges and `q=0`,
prefers quality then header order, matches exact tags then the first configured locale with the same language,
and finally uses the configured default. It does not trust arbitrary request headers as authorization data.

## Optional integrations

See [Integration](docs/INTEGRATION.md) for Core, Validator, MVC, Multitenant and Money usage. None is a
mandatory runtime dependency. See [API](docs/API.md), [Architecture](ARCHITECTURE.md), [Security](SECURITY.md)
and [Threat model](THREAT-MODEL.md) for contracts and limits.

Run `composer check` for strict metadata validation, lint, tests, PHPStan, audit and the executable example.

## License

Version `0.2.0` is source-available under the MIT License, Commons Clause 1.0 and GouveaTech Commercial Integration and Attribution Addendum 1.0. It permits free use, study, modification, redistribution and integration into commercial software and paid SaaS products with substantial independent functionality, including where I18n contributes substantially to product value. Selling or hosting I18n itself, or a substantially equivalent renamed or mechanically modified package, remains restricted. Preserve original notices and identify authorship accurately. The published `v0.1.0` release remains under its original MIT terms. This is not an OSI-approved Open Source license. See [LICENSE](LICENSE).
