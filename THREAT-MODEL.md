# Threat model

## Assets

- Correct translation and locale selection for each request, Fiber and work unit.
- Application directory integrity and confidentiality.
- Trusted catalog content and bounded parser/resource use.
- Reliable numeric and monetary representation.

## Trust boundaries

- Catalog PHP files are trusted application code; JSON files are treated as bounded data.
- Request headers are untrusted hints and are parsed with length and entry limits.
- Tenant identifiers are supplied by the application's trusted tenant boundary, not by this package.
- Translation parameters may be untrusted data; only finite scalars and valid UTF-8 strings are accepted.
- Rendered translations remain untrusted output and need context-specific escaping.

## Protections

- Locale and domain validation prevents traversal tokens from reaching file paths.
- Canonical path checks, symlink rejection, byte limits and JSON depth limits constrain catalog loading.
- Immutable catalog value objects and per-instance Fiber stacks avoid process-global locale state.
- Explicit fallback configuration rejects cycles.
- Missing extension support fails with a typed exception rather than silently using the wrong plural or format rules.
- Exact money formatting accepts decimal strings and never casts monetary values to float.

## Limits

PHP does not provide a portable race-free `openat`-style API in this package. Catalog roots must not be
concurrently writable by an untrusted principal while catalogs are loaded. PHP catalogs execute code by
design. Locale isolation does not establish tenant authorization. Escaping is the responsibility of the output
consumer. `ext-intl` and its ICU data determine the available locale data and formatting behavior.
