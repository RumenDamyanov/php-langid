# Security Policy

## Supported versions

| Version | PHP | Supported |
| --- | --- | --- |
| 0.2.x | 8.4+ | Yes |
| 0.1.x | 8.3+ | Yes |

Use a patched PHP build. PHP2Shell ([CVE-2026-109618](https://www.cve.org/CVERecord?id=CVE-2026-109618), [CVE-2026-109619](https://www.cve.org/CVERecord?id=CVE-2026-109619)) is in the PHP engine. This library cannot patch it. Run PHP **8.6.0+**, **8.5.12+**, **8.4.27+**, or **8.3.36+**.

## What this library reads

`detectFile()` and `detectDirectory()` read local paths the caller supplies. They do not fetch a URL. A path that contains a NUL byte is rejected. Directory scans skip symbolic links. Files larger than the configured limit (5 MiB by default) are rejected. PDF and Office files are reported as binary and their bytes are not scored as text.

## Reporting a vulnerability

Email **contact@rumenx.com**. Do not open a public GitHub issue for a security report.

Include what you found, how to reproduce it, and the impact you see. We aim to acknowledge the report within two business days.
