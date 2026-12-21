# AI implementation notes

Use `TranslatorInterface` in consumers. Do not depend on `Translator` when an interface can be injected.
Catalogs contain source strings and are trusted deployment artifacts; user-provided translation files are not
safe PHP code. Do not infer locale from global state. Establish locale in an execution scope and use explicit
fallback configuration. Translation does not sanitize output. Use contextual output encoders.

See [AI reference](ai/README.md) for a compact integration checklist.
