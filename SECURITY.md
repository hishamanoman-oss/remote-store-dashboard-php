# Security Policy

## Supported Versions
| Version | Supported |
| :--- | :--- |
| `2.0.0-rc1` (`platform/` + `agent/`) | Yes |
| Legacy v1 root scripts | Frozen baseline (not for production) |

## Architectural Security Controls
- **Tenant & Branch Isolation:** Global `BelongsToTenant` scoping plus `user_branch_access` filtering enforced across Livewire components, REST controllers, exports, and analytics queries.
- **Cryptographic Integrity:**
  - Single-use agent enrollment codes and bearer tokens stored exclusively as SHA-256 hashes.
  - Remote write commands and Self-Hosted licenses signed with **Ed25519** (`libsodium` on Laravel, `BouncyCastle` on `.NET 10`).
  - Generic webhooks authenticated via **HMAC-SHA256** (`X-Webhook-Signature`) with replay protection (`X-Webhook-Delivery-Id`).
- **Endpoint Hardening:** Strict Content-Security-Policy (CSP), `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, and targeted rate limiters (`login`, `agent-enroll`, `agent-sync`, `webhooks`, `reports-download`).

## Reporting a Vulnerability
Please report security findings responsibly by contacting the repository maintainers privately rather than filing a public issue. Include reproduction steps, affected component (`platform/` or `agent/`), and potential impact.
