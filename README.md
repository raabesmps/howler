<div align="center">

# Howler

**Write it. We scream it. It burns after it's heard.**

[English](README.md) · [Português](README.pt-BR.md)

[![CI](https://github.com/raabesmps/howler/actions/workflows/ci.yml/badge.svg)](https://github.com/raabesmps/howler/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/raabesmps/howler)](https://github.com/raabesmps/howler/releases)
[![License: MIT](https://img.shields.io/github/license/raabesmps/howler)](LICENSE)
![Live](https://img.shields.io/badge/live-howler.aquifunciona.dev.br-brightgreen)
![Vue](https://img.shields.io/badge/Vue-3-42b883?logo=vuedotjs&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-13-ff2d20?logo=laravel&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-17-4169e1?logo=postgresql&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-Compose-2496ed?logo=docker&logoColor=white)

<img src="docs/assets/screens.png" alt="Six screens of Howler on a phone: the first screen with its one-line pitch and the Hear an example button, the sealed link, the closed envelope with its loud-sound warning, the envelope screaming, the burn and the end screen with Scream back" width="100%">

</div>

Howler is a one-time message with a temper. You write up to 140 characters and get a link. Whoever opens it sees a closed envelope that rumbles, tears open and **screams the message in a hysterical, furious mother's voice**, shaking with every shout. Then it closes, burns from the centre outward and falls into powder. **The link works once.** Afterwards the message is gone from the server, and the link only says it was delivered.

**Try it:** <https://howler.aquifunciona.dev.br> (live, with the real voice). Start with the volume low: it is meant to be loud.

<p align="center"><img src="docs/assets/demo.gif" alt="A screen recording of the whole product on a phone: the first screen, hearing the example, typing a message, the sealed link, the envelope opening and screaming with the words lighting up, the burn and the end screen" width="260"></p>

> Fan project. No affiliation with Warner Bros. or J.K. Rowling. The character is a tone, never an impersonation, and nothing here uses franchise names, art or sounds.

## What v1.1 brought

The theme was **understand it, measure it, hold the load** (epic [#41](https://github.com/raabesmps/howler/issues/41); the story is in the [v1.1.0 release notes](docs/project/releases/v1.1.0.md)).

- **Hear an example** before sending anything, and **scream back** from the end screen, plus ready-made suggestions by occasion.
- **Aggregate metrics that track nobody:** daily counters, no identifier, no IP, no cookie ([ADR-007](docs/decisions/ADR-007-aggregate-metrics.md)).
- **A cost ceiling by reservation:** the daily voice limit is reserved before the call, so a burst cannot pass it ([ADR-008](docs/decisions/ADR-008-voice-budget.md)). **Idempotent creation:** a retry never makes a second howler or pays for a second voice ([ADR-009](docs/decisions/ADR-009-idempotent-create.md)).
- **End-to-end tests on three engines:** Chromium runs all 80, WebKit (iPhone) and Firefox run the 43 critical ones.
- **Sentry that cannot leak a secret,** proved on the serialized payload ([ADR-005](docs/decisions/ADR-005-error-monitoring.md)), and **SSH only through Google's IAP tunnel,** with port 22 closed ([ADR-011](docs/decisions/ADR-011-ssh-over-iap.md)).
- **Dependabot, CodeQL and a restore that was tested,** with its time measured ([ADR-010](docs/decisions/ADR-010-offsite-backup.md)).

## How it works

```mermaid
sequenceDiagram
    participant S as Sender
    participant API as Laravel API
    participant O as OpenAI audio model
    participant R as Recipient

    S->>API: POST /api/howlers (message up to 140 characters)
    API->>O: make the scream (the key exists only on the server)
    O-->>API: audio
    API-->>S: token, shown once (only its SHA-256 is stored)
    S->>R: the link, https://…/#/h/{token}
    R->>API: GET /api/howlers/{token} (the state only)
    R->>API: POST /api/howlers/{token}/open
    Note over API: transaction + SELECT … FOR UPDATE<br/>burn it, delete the message, read the audio once
    API-->>R: message and audio, to the first caller only
    R->>API: POST …/open (anyone, any time later)
    API-->>R: 410 Gone
```

## Engineering notes

The product is small; the interesting part is keeping its promises.

| Promise | How it is kept |
|---------|----------------|
| **A link opens exactly once**, even if many people open it at the same instant | Opening is a `POST` that runs in a transaction with `SELECT … FOR UPDATE`: the first caller burns the howler and gets the message, every other one gets `410`. A test starts 12 separate PHP processes against PostgreSQL and asserts that exactly one gets it (and fails if the lock is removed). Link previews and crawlers only send `GET`, so they cannot burn a howler |
| **The message is not kept** | The token is stored only as a SHA-256 hash, so a copy of the database holds no working link. Opening deletes the message in the same transaction (and the audio file right after), expiring does the same, and database `CHECK` constraints make it impossible to keep content on a burned or expired howler even through a bug. An hourly job expires overdue howlers and removes tombstones after 30 days. No IP or device is stored with a howler; the rate limiter keeps only a short-lived counter |
| **The voice is a fixed character**, nobody picks the tone | A pinned snapshot of OpenAI's `gpt-audio` (voice Coral) acts the line as a comedy-sketch actress; the model's transcript must match the text word for word, otherwise it retries once and falls back to the browser's own voice. The audio is made once, when the howler is created, and the device cleans it and levels its loudness: no echo, no hiss, no ear pain ([ADR-002](docs/decisions/ADR-002-voice-approach.md)) |
| **The envelope shakes with the voice** | The shaking is driven, every frame, by the real loudness of the audio (Web Audio analyser), so it hits on the stressed words and rests in the pauses |
| **The burn is smooth on any phone** | A canvas burn (a per-pixel burn front, flame sprites, falling fragments, a heap of powder) watches its own frame time and steps down through four quality levels until it keeps up |
| **Abuse and cost are bounded** | Per-IP limits (5 creations a minute and 40 a day, 30 reads a minute), a daily budget of server voices, a 140-character limit, requests over 8 KB refused at the edge; the daily voice ceiling is reserved before the call ([ADR-008](docs/decisions/ADR-008-voice-budget.md)), and a retry never pays for a second voice ([ADR-009](docs/decisions/ADR-009-idempotent-create.md)) |
| **Use is counted without tracking anyone** | Daily counters in PostgreSQL (created, opened, expired, reported, voice made or not), read with `php artisan howler:stats`. No identifier, no IP, no cookie, no device: the numbers cannot say who did what ([ADR-007](docs/decisions/ADR-007-aggregate-metrics.md)) |
| **A failure never loses a message** | No voice, no problem: the browser reads it. A dropped connection while opening leaves the envelope closed and retryable. Every error has its own plain words |
| **Error monitoring cannot leak the secrets** | Sentry is optional and scrubbed: the link token, the message, IPs, headers and breadcrumbs never leave the server or the page ([ADR-005](docs/decisions/ADR-005-error-monitoring.md)) |

## Architecture

```mermaid
flowchart LR
    V(["Browser"]) -->|https| C
    subgraph VM["One Google Cloud VM"]
        C["Caddy<br/>TLS, security headers, the site"]
        A["Laravel API<br/>PHP-FPM"]
        S["Scheduler<br/>hourly purge"]
        D[("PostgreSQL 17")]
        C -->|"/api and /up, FastCGI"| A
        A --> D
        S --> D
    end
    A -->|"voice, at creation"| O["OpenAI audio"]
    A -.->|"scrubbed errors"| X["Sentry, optional"]
```

One origin serves the site and the API, so there is no CORS, and the visitor's real address reaches PHP for the rate limits. Only Caddy publishes ports; the database and PHP-FPM stay inside the Docker network ([ADR-004](docs/decisions/ADR-004-hosting.md)).

## Tech stack

| Layer | Choices |
|-------|---------|
| Frontend | Vue 3, Vite, TypeScript, vue-router (hash history, so the token never leaves the browser in a request), Web Audio API, Canvas 2D |
| Backend | Laravel 13 on PHP 8.4, PostgreSQL 17 with ULID keys and `CHECK` constraints, the Laravel scheduler |
| Voice | OpenAI `gpt-audio` through the chat completions API, generated server-side |
| Infra | One Google Cloud VM, Docker Compose, Caddy (automatic HTTPS), images built in GitHub Actions and published to GHCR, manual deploys with an approval, through Google's IAP tunnel (port 22 is closed to the internet), with a smoke test and automatic rollback |
| Quality | PHPUnit on a real PostgreSQL, Vitest, Playwright on Chromium, WebKit and Firefox (with axe for accessibility), Pint, ESLint, `vue-tsc`, CodeQL and Dependabot |

## Run it locally

You need Docker (on Windows it runs inside WSL, see the guide) and Node.js 22.

```bash
git clone https://github.com/raabesmps/howler.git && cd howler
scripts/dev-up.sh                                       # PostgreSQL, ready to accept connections
docker compose run --rm backend php artisan migrate     # the tables
docker compose up -d backend                            # the API on http://localhost:8000
cd frontend && npm install && npm run dev               # the site on http://localhost:5173
```

For the real voice, put `OPENAI_API_KEY=…` in a git-ignored `.env.local` at the repository root (about 1.5 US cents per howler). Without it the browser's voice reads the message. To work on the screens without Docker: `VITE_API=mock npm run dev`. Everything is explained in the [development guide](docs/guides/DEVELOPMENT.md).

## Repository layout

```
frontend/   Vue 3 app: views, components, the audio engine, the canvas burn, the API client
backend/    Laravel API: actions, models, the voice service, the purge command, tests
e2e/        Playwright tests (journey, single use, failures, sound, accessibility, first visit)
docker/     Dockerfiles: the development PHP image and the production app and web images
deploy/     What runs on the server: compose file, Caddyfile, deploy, rollback, backup and setup scripts
docs/       project/ guides/ decisions/ api/ design/ assets/, each with a Portuguese mirror in pt-BR/
scripts/    Development helpers and the documentation checker
.github/    CI (frontend, backend, e2e, images, docs), CodeQL, Dependabot, the SSH check and the production deploy workflow
```

## Quality

| Layer | Tool | Proves |
|-------|------|--------|
| Backend | PHPUnit on PostgreSQL | States and their database constraints, the four endpoints, rate limits, retention, the voice (OpenAI faked: any stray request fails the test), headers and CORS, the monitoring scrubber, the 12-process concurrency test |
| Frontend | Vitest | The API client and its errors, error wording, text timing, audio helpers, the burn's performance budget |
| End to end | Playwright: Chromium on a phone viewport (all 80 tests), WebKit with an iPhone profile and Firefox (the 43 critical ones) | A real browser against the real stack: the journey, a second open from anywhere, connection failures, keyboard-only and reduced motion, the sound controls, axe checks on every screen |
| Delivery | GitHub Actions | `frontend`, `backend`, `e2e`, `images` and `docs` on every pull request, plus CodeQL; the Dockerfiles must build before anything reaches `main` |

How to run each layer, what is deliberately not covered and the manual accessibility checklist are in the [testing guide](docs/guides/TESTING.md).

## Deployment

Merging to `main` only builds and tests. **A release is a button that needs an approval:** you run the `Deploy production` workflow, GitHub asks the owner to approve the `production` environment, and only then the two images are built from a commit with a green CI, published to the GitHub registry and deployed to the VM through Google's IAP tunnel (no SSH port is open to the internet) with a pinned host key. A database dump is taken first. `deploy.sh` migrates, starts the new version and checks `/up`, and **if it is not healthy within about a minute it puts the previous version back by itself**. Then a smoke test lives a howler's whole life against the real site (create, look, open, open again, the closed doors, an expiry and the purge); if it fails, the previous version comes back too. Rolling back by hand works from the server (`rollback.sh`) or by deploying an older tag from the workflow. A daily dump is kept for 7 days. All of it, with the VM setup, the secrets and the troubleshooting table, is in the [deployment runbook](docs/guides/DEPLOYMENT.md).

## Documentation

Everything is in English with a Portuguese tab. The [documentation index](docs/README.md) lists it all; the essentials:

| | |
|---|---|
| [Development guide](docs/guides/DEVELOPMENT.md) | Run the database, the API and the site on your machine |
| [Testing guide](docs/guides/TESTING.md) | The strategy, how to run each layer, coverage notes |
| [Deployment runbook](docs/guides/DEPLOYMENT.md) | VM, GitHub, deploy, rollback, monitoring, backups, secrets |
| [API](docs/api/README.md) · [OpenAPI](docs/api/openapi.yaml) | The four endpoints and the single-use behaviour |
| [Design](docs/design/tokens.md) | The visual direction, tokens and wireframes |
| [Plan](docs/project/PLAN.md) · [Status](docs/project/STATUS.md) · [Changelog](CHANGELOG.md) | The master plan, where the project is now, and what each release changed |

## Architecture decisions

| | Decision |
|---|----------|
| [ADR-001](docs/decisions/ADR-001-stack-and-layout.md) | Stack and repository layout |
| [ADR-002](docs/decisions/ADR-002-voice-approach.md) | The voice: model, tone, treatment, guards, fallback |
| [ADR-003](docs/decisions/ADR-003-data-model-and-retention.md) | Data model and retention: hashed tokens, deletion, tombstones |
| [ADR-004](docs/decisions/ADR-004-hosting.md) | Hosting: one VM with Docker Compose, and why not Netlify |
| [ADR-005](docs/decisions/ADR-005-error-monitoring.md) | Error monitoring and what may leave the server |
| [ADR-006](docs/decisions/ADR-006-analytics.md) | Analytics on the write screen only |
| [ADR-007](docs/decisions/ADR-007-aggregate-metrics.md) | Aggregate metrics, without tracking anyone |
| [ADR-008](docs/decisions/ADR-008-voice-budget.md) | The daily voice ceiling counts attempts and reserves them first |
| [ADR-009](docs/decisions/ADR-009-idempotent-create.md) | Idempotent creation, and what it does to "only the hash is kept" |
| [ADR-010](docs/decisions/ADR-010-offsite-backup.md) | No copy of the backup outside the VM (for now) |
| [ADR-011](docs/decisions/ADR-011-ssh-over-iap.md) | SSH to the VM through Google's IAP tunnel |

## Status

The project is built in checkpoints, one pull request each, merged without squash and tagged.

| | Checkpoint | |
|---|-----------|---|
| CP0 – CP1 | Repository and rules, visual direction and wireframes | done |
| CP2 – CP5 | The frontend-only prototype: audio lab (superseded by a fixed tone), envelope and burn, sound and voice, the full flow | done |
| CP6 – CP7 | Data model and the single-use API | done |
| CP8 | Frontend connected to the backend | done |
| CP9 | Tests, accessibility and CI | done |
| CP10 | Staging: images, deploy, rollback, monitoring | done |
| CP11 | Production and launch: manual deploy with approval, smoke test, license | done, **v1.0.0** |
| v1.1 | Understand it, measure it, hold the load (epic #41) | built; the release is made after the metrics have collected |

Current details are in [docs/project/STATUS.md](docs/project/STATUS.md), and every release is in the [changelog](CHANGELOG.md) (the story of each release, with its known limits, is in the release notes of [v1.1.0](docs/project/releases/v1.1.0.md) and [v1.0.0](docs/project/releases/v1.0.0.md)). The next piece of work is closing v1.1: reading the first week of metrics, then the tag.

## License

[MIT](LICENSE). It covers the code and the original art of this repository. It grants nothing about any third-party franchise, which this project neither uses nor claims: see the fan-project notice at the top.
