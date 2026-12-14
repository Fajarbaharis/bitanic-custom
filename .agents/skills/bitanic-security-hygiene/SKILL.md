---
name: bitanic-security-hygiene
description: >-
  Use this skill when working on Bitanic code that touches secrets, API keys, environment config,
  authentication, device keys, dependencies, or CI workflows, or when a secret scan or audit fails.
---

# Bitanic Security Hygiene

## 0. Mandatory Pre-Flight Markdown Analysis (AI Step 0)
**CRITICAL**: Before handling credentials, environment variables, authentication, or CI workflows, the AI assistant **MUST** read and analyze:
1. `SECURITY.md` — Vulnerability disclosure policy and security rules.
2. `.agent/WORKFLOW_AND_SAFETY_GATES.md` — Non-negotiable security gates and tenancy contracts.
3. `.gitleaks.toml` — Allowed test patterns and secret detection rules.

## Secrets
- Secrets live only in `.env` (git-ignored) or GitHub Secrets. `.env.example` holds placeholders only.
- Read config via `config/*.php` with `env()`; never call `env()` outside config files; never hardcode keys in `app/`.
- Device keys: create with `DeviceApiKey::generateForDevice()`, store only the SHA-256 hash, show the plain key once.
- Test keys must be obviously fake and live under `tests/` (the only path allowlisted in `.gitleaks.toml`).
- Never allowlist application code to silence gitleaks. Fix the code, or rotate the secret.

## A secret leaked into git
1. Stop and do not push. If pushed, notify the owner now.
2. Rotate the secret first. Removing it from history is not enough.
3. Only the owner decides on history cleanup. Never rewrite shared history yourself.

## Dependencies
- Run `composer audit --locked` and `npm audit --omit=dev` before changing lock files.
- Patch advisories with a targeted update: `composer update vendor/package --with-dependencies`.
- Dependabot PRs follow the same review as any PR.

## CI workflows
- Keep `permissions: contents: read` by default; grant more per job only when needed.
- Pin to maintained major versions of actions; no `pull_request_target` with checkout of PR code.
- Deploys use SSH keys and a pinned host key; never passwords or `StrictHostKeyChecking=no`.

## Verify
`./vendor/bin/pint --test`, `composer audit --locked`, and `git diff --cached` (read it) before every commit.
