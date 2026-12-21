# AI reference

1. Load only catalogs from trusted, bounded locations.
2. Resolve locale from explicit application policy and a bounded language header.
3. Keep locale context per work unit/Fiber and tenant boundary.
4. Use `TranslatorInterface`; keep adapters optional.
5. Escape at the final output context. Translation is not HTML sanitization.
6. Use `ExactMoneyFormatter` for money decimal strings; do not cast them to float.
7. Require `ext-intl` for plural rules and locale formatting; allow typed failure to surface.
