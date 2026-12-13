# Security Policy

## Supported versions

| Version | Supported |
| ------- | --------- |
| 1.0.x   | Yes       |

## Security changelog

- **1.0.1** (2026-12): hardening after a Semgrep, PHPStan (level 6) and gitleaks review plus a manual OWASP Top 10 pass.
  - `/llms.txt` and the image sitemap: the cached copy no longer depends on the request's `Host` header (no cache poisoning through a forged host, no cache flooding with invented host names); malformed hosts are refused; non-web image addresses (`javascript:`, `data:` and others) are left out; XML control characters are stripped; `X-Content-Type-Options: nosniff` and `Vary: Host` are sent.
  - Batch JSON answers send `X-Content-Type-Options: nosniff`, `Cache-Control: no-store`, and proper 403/500 status codes.
  - Least privilege: article and module titles and alt texts are only scanned and listed for users who may open the Articles or Modules manager.
  - Data safety: Fix all and Undo never write an empty images field if JSON encoding fails.

## Reporting a vulnerability

Please do not open a public issue for security problems.

Report it privately through GitHub's private vulnerability reporting:
go to the [Security tab](https://github.com/J0L30/joomla-alt-text-fixer/security) of this repository and choose **Report a vulnerability**
(direct link: https://github.com/J0L30/joomla-alt-text-fixer/security/advisories/new).

Please include the Joomla and PHP versions, the steps to reproduce, and what an attacker could do.
You will get a reply as soon as possible, and a fixed release will be published through the normal Joomla update server.
