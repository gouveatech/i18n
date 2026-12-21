# GT-FRAMEWORK-019 — Internationalization candidate

## Status

Candidate `v0.1.0` is ready for independent audit. The source and archive checks passed locally and the final
GitHub Actions run passed 12/12 jobs. CI initially exposed one PHP 8.1 syntax incompatibility in an integration
test; it was corrected and the full matrix passed on the subsequent run. No tag, GitHub Release or Packagist
publication was created.

## Implemented contracts

- `TranslatorInterface` supports hierarchical keys, named scalar interpolation, domains, explicit locale
  selection, configurable missing-key behavior, ordered locale fallback and ICU plural forms.
- `CatalogLoaderInterface` has array and file implementations. PHP and JSON catalogs use the layout
  `<root>/<locale>/<domain>.{php,json}`; ambiguous pairs are rejected.
- `LocaleContextInterface` uses an instance-local stack per Fiber. The optional Core provider registers both
  context and translator at Core's `SCOPED` lifetime.
- `AcceptLanguageNegotiator` applies bounded parsing, quality order, specific `q=0` exclusions, deterministic
  locale matching and configured-default fallback.
- `IntlLocalizedFormatter` provides localized dates, numbers, percentages and floating-point currency values.
  `ExactMoneyFormatter` accepts exact decimal text, currency code and scale without converting a money value
  to float; its output uses locale separators/digits and an ISO currency code.
- Optional adapters supply validation catalog messages, MVC translation callables and explicit tenant-to-locale
  scope mapping. None adds a runtime dependency on Core, Validator, MVC, Multitenant or Money.

## Security and behavior

- Locale, domain, key and parameter identifiers are validated. Catalogs are limited to 4 MiB, 10000 entries,
  32 map levels and 64 KiB per message. Translation calls accept at most 128 parameters and 256 KiB combined.
- File paths are built from validated identifiers, checked against the canonical root, and direct symlinks are
  rejected. PHP catalogs are trusted executable application code. As documented, PHP does not provide a
  portable race-free `openat` equivalent here; the catalog root must not be concurrently writable by an
  untrusted principal.
- Translation output is text, not sanitized HTML. Consumers escape at the final output context. Tenant locale
  selection requires an identity already established by the consumer.
- Without `ext-intl`, translation and interpolation work. Locale-aware plural selection and formatting throw
  `IntlExtensionRequiredException`; they do not silently use English rules or machine-local formatting.

## Verification

- `composer validate --strict`: passed.
- `composer audit --locked`: passed; no advisories.
- PHP lint: passed.
- PHPUnit on PHP 8.5.13 / Windows without `ext-intl`: 23 tests, 46 assertions passed.
- PHPUnit on PHP 8.5.13 / Windows with `php_intl.dll` enabled: 23 tests, 53 assertions passed.
- PHPStan maximum level, no baseline: passed.
- Executable example: passed in the checkout and from the installed package directory.
- Code Audit content scan: 0 findings. Git metadata audit checked the four initial commits and the later
  PHP 8.1 correction (one commit after the first push); both returned 0 findings. The final CI Code Audit job
  also passed.
- GitHub Actions run 1 failed only on PHP 8.1 Ubuntu/Windows because PHP 8.1 cannot parse the standalone `null`
  return type in `OptionalIntegrationTest`. The test closure's redundant return annotation was removed in
  `de4ef02a1ae3d0c7f25d3c5ca28173f474866ac1`; its behavior is unchanged.
- GitHub Actions run 2 passed 12/12 jobs, including PHP 8.1–8.5 on Ubuntu and Windows, PHP 8.5 Ubuntu without
  `ext-intl`, and Code Audit: https://github.com/gouveatech/i18n/actions/runs/50917497357.
- One symlink regression was skipped locally because Windows denied symlink creation. The CI matrix also runs on
  Ubuntu, where the symlink case is expected to execute.

## Composer archive consumer

- `composer archive --format=zip` output SHA-256: `3a35e77840ded85a4140aaca25ee1cb9e1dbbf5f9470b3c0b3742cdc53691259`.
- The archive excluded `.gt-agentes`, PHPStan/PHPUnit caches, tests, `.github`, `vendor` and the development lock.
- A temporary Composer artifact consumer installed the archive as `gouveatech/i18n 0.1.0`; Composer strict
  validation and online audit passed, PSR-4 autoload resolved `Translator`, and the distributed example printed
  localized output.
- The artifact repository requires a version field for an untagged local ZIP. The consumer-only ZIP added
  `version: 0.1.0` to its copied manifest; the 45 other archived files matched the original archive byte for
  byte. The repository manifest remains unversioned so a future Git tag supplies the release version.
- This is a local candidate archive check, not public Packagist/source/dist homologation.

## Commits and CI

- Functional candidate SHA: `be36cb55de50b10c5151357d05d550a969032a62`.
- PHP 8.1 compatibility correction: `de4ef02a1ae3d0c7f25d3c5ca28173f474866ac1` (test-only; runtime code is
  unchanged).
- Final verified code SHA: `de4ef02a1ae3d0c7f25d3c5ca28173f474866ac1`.
- CI run 2: 12/12 jobs passed at the final verified code SHA.
- Workflow matrix: PHP 8.1–8.5 on Ubuntu and Windows with `ext-intl`, plus PHP 8.5 Ubuntu without it, and a
  Code Audit job.

## Remaining limits

The local machine only supplied PHP 8.5.13; PHP 8.1–8.4 acceptance and the full operating-system matrix depend
on the repository CI run. The local PHP process did not have `ext-intl` enabled by default; positive formatter
and plural tests loaded the existing PHP extension DLL for that test command. No production or customer data
was used.
