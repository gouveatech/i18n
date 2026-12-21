# Integration

## Core

Construct `I18nServiceProvider` with a catalog loader and `TranslatorConfig`, then register it in the Core
application. It binds `LocaleContextInterface` and `TranslatorInterface` as `Lifetime::SCOPED`; do not promote
either service to a process singleton if locale context is in use.

## Validator

`ValidatorMessages::forLocale('pt-BR', 'validation')` returns a flat key-to-message map suitable for the
existing Validator `messages` argument. A plural map expands to the Validator layout: a catalog entry
`{"min": {"string": {"one": "...", "other": "..."}}}` supplies `min.string` (the `other` form) and
`min.string.one`. This adapter does not depend on Validator and does not change its
message placeholder contract; catalog messages must use the placeholder syntax expected by the consumer.

## MVC

Create `TemplateTranslations` for the current translator, locale and domain. Merge `variables()` into the data
passed to MVC's `render()` method. `t()` returns text only; call the MVC context's `text()` or `attribute()` at
the final output point. Do not use translation output as trusted HTML or JavaScript.

## Multitenant

Use `TenantLocaleScope` with the tenant ID from an already active trusted tenant context and an application
resolver that maps that ID to a configured locale. It pushes the locale into `LocaleContext` for the callback
and always restores it. The i18n package does not resolve, authorize or activate tenants.

## Money

Pass the immutable Money object's `decimal()`, `currency()->code()` and `currency()->minorUnit()` values to
`ExactMoneyFormatter::format()`. The decimal is not converted to float. The adapter intentionally depends on
the Money public value methods, not on its package at runtime.

## HTTP language negotiation

Pass the request's `Accept-Language` header, application-supported locales and default locale to
`AcceptLanguageNegotiator`. Store the selected locale in the active execution's `LocaleContext`; do not treat
the header or selected locale as proof of tenant or user identity.
