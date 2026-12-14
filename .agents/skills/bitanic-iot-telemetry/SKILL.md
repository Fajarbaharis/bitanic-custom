---
name: bitanic-iot-telemetry
description: >-
  Use this skill when developing or modifying IoT, sensor telemetry, Modbus RS485 communication,
  actuator controls, device calibration, or hardware simulation in Bitanic.
---

# Bitanic IoT & Telemetry Skill

## 0. Mandatory Pre-Flight Markdown Analysis (AI Step 0)
**CRITICAL**: Before modifying or creating IoT endpoints, Modbus parsers, or telemetry handlers, the AI assistant **MUST** read and analyze:
1. `docs/05_SPESIFIKASI_IOT_DAN_PROTOKOL_HARDWARE.md` — Modbus RS485 register specifications, sensor addresses, and telemetry schema.
2. `docs/hardware/` — Hardware schematics and calibration specifications.
3. `.agent/KNOWLEDGE.md` — IoT architecture, 7-in-1 sensor parameters, and actuator relay definitions.

## Telemetry Provenance Doctrine
Every telemetry record **must** have an explicit provenance flag:
1. `hardware`: Real physical data sent by an authenticated Trainer Kit via `POST /api/v1/telemetry/ingest` with a valid `X-Device-Key`. **Only this ingress updates `last_seen_at`**.
2. `simulation`: Test or diagnostic injection via `SimulateSensorTelemetryCommand` or UI demo buttons. Must be labelled honestly as "Simulasi". **Never updates `last_seen_at`**.
3. `fixture`: Seeders, historical import, and synthetic test fixtures. **Never updates `last_seen_at`**.

## Honest Status & No Fabricated Readings
- Offline device: Display explicit em dash (`—`) and "Belum Ada Transmisi Data". Never fabricate fallback numbers.
- Heartbeat: Resolved strictly via `DeviceAvailabilityResolver` (default timeout 900s). Never fake online status.

## Hardware Actuation Safety Gate
- Relays (irrigation, misting, nutrient A & B dosing), hardware reboots, and sensor calibration downlinks must remain **simulation-only** in the UI until hardware-in-the-loop acknowledgement (ACK) is verified.
- The UI must show "Simulasi Aktuator" or pending state, never "Aktuator Berhasil Menyala Fisik" without positive device ACK.
