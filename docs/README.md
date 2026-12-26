# Documentation

[English](README.md) · [Português](pt-BR/README.md)

Everything here is in English, and each document has its Portuguese twin at the same path under [pt-BR/](pt-BR/). `python scripts/check-docs.py` (it runs in CI) checks that every link works and that no document is missing its twin.

## Guides: how to do things

| Document | For |
|----------|-----|
| [DEVELOPMENT.md](guides/DEVELOPMENT.md) | Running the database, the API and the site on your machine; the configuration variables; when something goes wrong |
| [TESTING.md](guides/TESTING.md) | The test strategy: the layers, how to run them, the accessibility checklist, performance, coverage notes |
| [SSH-IAP.md](guides/SSH-IAP.md) | The owner's checklist to reach the VM through Google's IAP tunnel and close port 22 to the world |
| [DEPLOYMENT.md](guides/DEPLOYMENT.md) | The runbook: creating and preparing the VM, connecting GitHub, deploying, rolling back, monitoring, backups, secrets |

## Decisions: why it is the way it is

| Document | Decision |
|----------|----------|
| [ADR-001](decisions/ADR-001-stack-and-layout.md) | Stack and repository layout |
| [ADR-002](decisions/ADR-002-voice-approach.md) | The voice: model, tone, treatment, guards, fallback |
| [ADR-003](decisions/ADR-003-data-model-and-retention.md) | Data model and retention |
| [ADR-004](decisions/ADR-004-hosting.md) | Hosting and how it is built |
| [ADR-005](decisions/ADR-005-error-monitoring.md) | Error monitoring and what may leave the server |
| [ADR-006](decisions/ADR-006-analytics.md) | Analytics on the write screen only |
| [ADR-007](decisions/ADR-007-aggregate-metrics.md) | Aggregate metrics, without tracking anyone |
| [ADR-008](decisions/ADR-008-voice-budget.md) | The daily voice ceiling counts attempts and reserves them first |
| [ADR-009](decisions/ADR-009-idempotent-create.md) | Idempotent creation, and what it does to "only the hash is kept" |
| [ADR-010](decisions/ADR-010-offsite-backup.md) | No copy of the backup outside the VM (for now) |
| [ADR-011](decisions/ADR-011-ssh-over-iap.md) | SSH to the VM through Google's IAP tunnel |

A new decision is a short ADR (context, decision, alternatives, consequences) numbered in order.

## Reference

| Document | What it describes |
|----------|-------------------|
| [api/README.md](api/README.md) · [api/openapi.yaml](api/openapi.yaml) | The four endpoints, the single-use behaviour, the contract (OpenAPI 3.1) |
| [design/tokens.md](design/tokens.md) · [design/wireframes.md](design/wireframes.md) | The visual direction: colours, type, spacing, the screens. [reference.html](design/reference.html) is the approved visual reference |

## Project: how it is run

| Document | What it is |
|----------|-----------|
| [project/PLAN.md](project/PLAN.md) | The master plan: phases, checkpoints, the rules, and the changes made along the way |
| [project/STATUS.md](project/STATUS.md) | Where the project is right now, with its history |
| [project/releases/v1.1.0.md](project/releases/v1.1.0.md) · [project/releases/v1.0.0.md](project/releases/v1.0.0.md) · [CHANGELOG.md](../CHANGELOG.md) | The release notes of v1.1.0 and v1.0.0 (what each does well, its known limits) and the changelog of every release |

## Other

[assets/](assets/) holds the images used by the READMEs. Each of [backend/](../backend/README.md) and [frontend/](../frontend/README.md) has its own README for working inside it.
