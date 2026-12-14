# Mandatory AI Pre-Flight Documentation Analysis Rule

**APPLIES TO ALL AI AGENTS & CODING ASSISTANTS (Antigravity, Cursor, Claude Code, Copilot, etc.)**

Before writing a single line of code, modifying existing files, or proposing architecture decisions:

## 1. Mandatory Pre-Flight Reading
You MUST read and analyze the corresponding project `.md` documentation to understand Bitanic's system rules:
1. **Core Operational Manual**: `AGENTS.md` and `.agent/AGENT.md`
2. **System Architecture**: `docs/01_ARSITEKTUR_SISTEM.md` (3-tier thin controller, actions, services)
3. **Database & Tenancy**: `docs/02_SKEMA_DATABASE_DAN_ERD.md` (PostgreSQL schemas, foreign keys, indexes)
4. **RBAC & Security**: `docs/03_MATRIKS_ROLE_DAN_HAK_AKSES_RBAC.md` (School isolation, fail-closed zero-IDOR)
5. **Business & Curriculum**: `docs/04_ALUR_BISNIS_DAN_WORKFLOW_EDUKASI.md` (SMK ATPH 4.0 modules, LKS, 4-tier rubric)
6. **IoT Hardware & Modbus**: `docs/05_SPESIFIKASI_IOT_DAN_PROTOKOL_HARDWARE.md` (Modbus RS485 registers, telemetry provenance)
7. **Developer Standards**: `docs/06_PANDUAN_DEVELOPER_DAN_DEPLOYMENT.md` and `CONTRIBUTING.md`
8. **Anti-Slop Standards**: `.agent/ANTI_AI_SLOP_DOCTRINE.md` (Honest status, tabular numbers, no fake readings)

## 2. Strict Prohibition on Hallucination
- NEVER assume database column names or relationships without inspecting migrations or `docs/02_SKEMA_DATABASE_DAN_ERD.md`.
- NEVER bypass multi-tenant `school_id` scoping.
- NEVER forge sensor data or hardware actuation confirmation.
- NEVER push directly to `development`, `staging`, or `main`.

## 3. Pre-Code Verification
In your response, explicitly acknowledge the relevant `.md` files consulted and the constraints discovered before presenting code or diffs.
