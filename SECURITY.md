# Security policy

Report vulnerabilities privately through the repository's GitHub Security Advisories. Do not include real
customer data, tokens or production catalog contents in an issue.

Catalog paths are generated from validated locale and domain identifiers, checked against the configured root,
and catalog files are size limited. PHP catalogs are trusted executable code and must not be writable by
untrusted users. JSON catalogs are validated before use. Catalog values are not HTML-safe output: applications
must apply contextual escaping after translation. A translated URL or HTML fragment is not trusted merely
because it came from a catalog.

The library does not authenticate a tenant or bind a tenant ID to a request. Tenant locale selection must use
an identity already established by the application. Keep locale contexts scoped to one work unit; the optional
Core provider uses Core's scoped lifetime.

Security fixes follow the project policy and are released only after regression tests and review.
