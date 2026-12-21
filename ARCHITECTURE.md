# Architecture

`TranslatorInterface` is the consumer contract. `Translator` receives a catalog loader, a locale context and
immutable configuration. It resolves the selected locale, walks its ordered fallback chain, looks up a
hierarchical key and interpolates validated scalar parameters.

`CatalogLoaderInterface` separates catalog storage from translation. `ArrayCatalogLoader` supports already
loaded application data. `FileCatalogLoader` reads JSON and trusted PHP files under a configured root and
validates size, structure, UTF-8, JSON ambiguity and path confinement. `Catalog` is immutable after validation, so
a loader instance reuses each parsed catalog; only catalogs that exist are kept, which bounds the memory by the
files under the root.

`LocaleContext` stores a stack on its own instance for the main execution and each Fiber. No static mutable
locale is used. The only static state is a lazily built, read-only list of PHP time zone identifiers. The optional Core provider registers both this context and the translator with Core's scoped
lifetime, so a Core execution scope gets its own instances. Applications without Core pass a context explicitly.

`AcceptLanguageNegotiator` is independent from HTTP packages. Consumers pass the header and their supported
locale list; no request-global state is read. Formatting is separate from translation and uses `ext-intl`.
`ExactMoneyFormatter` works with the Money package's public `decimal()`, `currency()->code()` and
`currency()->minorUnit()` values without converting them to floating point.

Adapters for Validator, MVC and Multitenant depend only on the i18n contracts. They do not make those packages
required and do not modify their APIs.
