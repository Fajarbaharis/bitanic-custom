---
name: bitanic-pr-review
description: >-
  Use this skill when the repository owner or lead asks to review, analyze, approve, or merge a Bitanic
  Pull Request across development, staging, or main branches.
---

# Bitanic PR Review (Owner & Leads)

## 0. Mandatory Pre-Flight Markdown Analysis (AI Step 0)
Before reviewing or approving any Pull Request, the AI assistant **MUST** read and analyze:
1. `docs/03_MATRIKS_ROLE_DAN_HAK_AKSES_RBAC.md` — Ensure RBAC and tenancy aren't violated.
2. `docs/02_SKEMA_DATABASE_DAN_ERD.md` — Ensure migrations and database schema changes are strictly additive.
3. `.agent/WORKFLOW_AND_SAFETY_GATES.md` — Review the 3-branch promotion rules and safety gates.

## 1. 3-Branch Review Context
- **Target `development`**: Developer feature / bugfix PRs. Verify feature logic, test coverage, and clean coding standards.
- **Target `staging`**: Promotion PR from `development`. Verify batch readiness, automated staging deployment, and prepare for QC / supervisor inspection.
- **Target `main`**: Production release PR from `staging`. Verify complete sign-off from QC and leadership, zero anomalies, and migration safety.

## 2. Security-First Checklist
- **Secrets**: No keys, tokens, `.env`, dumps in the diff. Look at `config/`, seeders, and tests too.
- **Tenancy/IDOR**: Every new query/route is scoped by `school_id`; a policy or test proves cross-school access is denied.
- **AuthZ**: New routes carry `auth` and `role:` middleware that matches the RBAC matrix in `docs/03_MATRIKS_ROLE_DAN_HAK_AKSES_RBAC.md`.
- **Input**: Validation via FormRequest; no raw SQL with interpolation; no `{!! !!}` on user data.
- **Telemetry**: Provenance (`hardware|simulation|fixture`) preserved; only authenticated device ingress updates `last_seen_at`.
- **Hardware**: No UI or endpoint claims actuation success without a device ACK.
- **Migrations**: Additive; no `DROP`/`TRUNCATE` on telemetry; indexes and FKs present.
- **Workflows/hooks/deps**: Any change to `.github/`, `.githooks/`, `composer.json`, `package.json` needs extra scrutiny.
- **Tests**: New behavior has Feature/Unit tests, including denial paths.

## 3. Merge Procedure
- Squash merge for feature PRs into `development` (`gh pr merge <n> --squash --delete-branch`).
- Standard merge / fast-forward for promotion PRs from `development` to `staging` and `staging` to `main`.
- Conventional Commits title, zero AI attribution in commit messages.
