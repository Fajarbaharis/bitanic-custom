---
name: bitanic-contributor-workflow
description: >-
  Use this skill when a Bitanic contributor (not the repository owner) starts a task, wants to
  update their local project, create a branch, commit, push, or open a pull request. It enforces
  the 3-branch lifecycle (development -> staging -> main) where feature PRs target development.
---

# Bitanic Contributor Workflow

The repository enforces a strict 3-tier branch model:
- `development`: Active development branch. All feature/fix PRs target this branch.
- `staging`: Pre-production QC testing and supervisor review branch. Promoted from `development`.
- `main`: Live production branch. Promoted from `staging` after sign-off.

Contributors never push directly to `main`, `staging`, or `development`. All changes go through PRs.

## 0. Mandatory Pre-Flight Markdown Analysis (AI Step 0)
Before starting any development task, the AI assistant **MUST** read and analyze:
1. `CONTRIBUTING.md` — Project contribution standards.
2. `docs/06_PANDUAN_DEVELOPER_DAN_DEPLOYMENT.md` — Dev conventions and git workflow.
3. Relevant domain documentation in `docs/` matching the assigned task.

## 1. First time only
1. Clone: `git clone https://github.com/JexyDev/Bitanic.git && cd Bitanic`
2. Run [setup-dev.sh](../../../scripts/setup-dev.sh). It enables the git hooks and creates `.env` from `.env.example`.
3. `composer install && npm ci && php artisan key:generate`

## 2. Every task
1. Get the latest code and a fresh branch from `origin/development`:
   `./scripts/dev-sync.sh feature/<topic>` (valid prefixes: `feature|fix|chore|docs|refactor|test|hotfix/<lowercase-topic>`).
2. Work in small steps. One logical change per commit, Conventional Commits (`feat(scope): message`).
   Stage files explicitly with `git add <file...>`. Never `git add .` or `git add -A` without reviewing `git status`.
3. Keep the branch current while working: `./scripts/dev-sync.sh` (merges `origin/development` into your branch).
4. Before the PR run [pre-pr-check.sh](../../../scripts/pre-pr-check.sh). Add `--with-postgres` when you touched
   tenancy, scheduling, locking, or migrations. All gates must pass.
5. Push your branch: `git push -u origin feature/<topic>`
6. Open the PR against `development`: `gh pr create --base development --fill`, then complete every item of the PR template.
7. Wait for review. Address comments with new commits on the same branch. Do not force-push.
8. After the PR is merged into `development`, sync your local branch: `git switch development && ./scripts/dev-sync.sh`.

## 3. Promotion to Staging & Production
- When features on `development` are ready for QC testing and supervisor review, open a Promotion PR: `development` -> `staging`.
- On `staging`, the QC team and project supervisors test the build in the staging environment.
- Once staging is verified and approved, open a Promotion PR: `staging` -> `main`.

## 4. Hard rules
- No direct pushes to `development`, `staging`, or `main`; no force-push, no history rewrite.
- No `.env`, keys, tokens, DB dumps, or `upi-edge/` in commits. The pre-commit hook and CI (gitleaks) block these.
- No AI attribution (`Co-Authored-By`, "Generated with") in commits or PR text.
- Every query is scoped by `school_id`. Hardware actuation stays simulation-only without a device ACK.
- Never delete files, branches, or tables without explicit confirmation.
- UI work: one page per PR, screenshots at 390/768/1440/1920, and never redesign without approval.
