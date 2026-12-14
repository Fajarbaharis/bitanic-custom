---
name: bitanic-frontend-blade
description: >-
  Use this skill when developing or modifying Blade templates, Tailwind CSS v4 styling,
  Alpine.js interactive components, ApexCharts visualizations, or UI layouts in Bitanic.
---

# Bitanic Frontend & Blade Skill

## 0. Mandatory Pre-Flight Markdown Analysis (AI Step 0)
**CRITICAL**: Before modifying or creating any Blade view or UI asset, the AI assistant **MUST** read and analyze:
1. `.agent/ANTI_AI_SLOP_DOCTRINE.md` — Strict anti-slop visual and semantic design rules.
2. `docs/04_ALUR_BISNIS_DAN_WORKFLOW_EDUKASI.md` — User flows, rubric displays, and teacher/student views.
3. `resources/views/layouts/app.blade.php` — Shell layout, sidebar structure, and breakpoint behavior.
4. Existing views in `resources/views/pages/<domain>/` for component reuse and visual consistency.

## Tech Stack & Layout
- **Blade Views**: Placed under `resources/views/pages/<domain>/<action>.blade.php` (never directly in root `resources/views/`).
- **Shared Shell**: `resources/views/layouts/app.blade.php`.
- **Navigation**: Sidebar lives in the layout (`lg` breakpoint >= 1024px always visible; mobile < 1024px uses drawer). No global topbar navigation.
- **Styling**: Tailwind CSS v4 with semantic colors (leaf green scale `leaf-50`..`leaf-900`, slate surfaces). No gratuitous rainbow gradients.

## Anti-Layout Shift & Typography
- Sensor measurements and numerical counters must **always** use `.font-tabular` (monospace with tabular-nums) to prevent layout shifts during live polling.
- Font families: Inter for UI/body; JetBrains Mono reserved for raw sensor telemetry, hex Modbus frames, and technical identifiers.

## Data Presentation & Honest States
- Empty states: Explicit, informative copy (e.g. "Belum ada telemetri segar untuk dievaluasi"), never placeholder zero cards.
- Provenance Badges:
  - Hardware: Emerald (`bg-emerald-50 text-emerald-700`)
  - Simulasi: Indigo (`bg-indigo-50 text-indigo-700`)
  - Fixture: Slate (`bg-slate-100 text-slate-700`)

## Review Protocol
- One page per PR. Do not redesign pages simultaneously.
- Responsive breakpoints to verify: Mobile (390px), Tablet (768px), Desktop (1440px), Ultrawide (1920px).
