# Bitanic Collaboration Rules

These apply to every contributor and every agent working in this repository.

1. **3-Branch Model**: Never commit or push directly to `main`, `staging`, or `development`. All feature, fix, chore, docs, and test work happens on `feature|fix|chore|docs|refactor|test|hotfix/<topic>` branches and targets `development` via Pull Request.
2. **Promotion Path**: `development` is promoted to `staging` for QC and leadership review. Once validated, `staging` is promoted to `main` for production. Only authorized maintainers / owner merge promotion PRs.
3. **Start from latest development**: Start every new work branch from `origin/development` (`./scripts/dev-sync.sh feature/<topic>`).
4. **AI Pre-Flight Analysis Mandatory**: Every AI coding assistant MUST read and analyze the project's `.md` documentation (`docs/`, `AGENTS.md`, `BACKLOG_REVISED.md`, `.agent/`) before writing or editing code.
5. **One logical change per commit**: Conventional Commits format (`feat|fix|...`), explicit `git add <files>`; never `git add .` / `git add -A` unreviewed.
6. **No AI attribution**: No `Co-Authored-By` or AI attribution markers in commits or PR descriptions. No force-push, no history rewrite, no `--no-verify`.
7. **No unconfirmed deletions**: Never delete files, directories, branches, or database tables without explicit owner confirmation.
8. **Secrets & Baseline preservation**: Never commit `.env`, keys, dumps, or `upi-edge/`. Secrets stay out of code and logs.
9. **Run pre-PR checks**: Run `./scripts/pre-pr-check.sh` before opening a PR. Fill every item of the PR template.
10. **Preserve fail-closed tenancy & IoT provenance**: Keep `school_id` tenancy fail-closed, preserve telemetry provenance (`hardware|simulation|fixture`), and require device ACK before claiming physical actuation.
11. **Official Skills**: Use the official skills in `.agents/skills/`: `bitanic-contributor-workflow`, `bitanic-backend-dev`, `bitanic-frontend-blade`, `bitanic-iot-telemetry`, `bitanic-security-hygiene`, `bitanic-pr-review`.
