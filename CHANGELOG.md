# Changelog

[English](CHANGELOG.md) · [Português](CHANGELOG.pt-BR.md)

All notable changes to Howler. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/). Each release is also a tag and a [GitHub release](https://github.com/raabesmps/howler/releases). The story of the first one, with its known limits, is in the [v1.0.0 release notes](docs/project/releases/v1.0.0.md).

## [Unreleased]

### Added
- **`php artisan howler:sentry-test`** ([#49](https://github.com/raabesmps/howler/issues/49)): sends a test error through the application's real Sentry setup, with a fake token in its message and as a call argument, so the report in Sentry shows whether the scrubbing works. Sentry's own `sentry:test` ignores this application's options on purpose and only proves the DSN works. A new test also searches the serialized payload of a real failing request for the token, the message, a cookie, an authorization header and the client address.
- **End-to-end tests on WebKit and Firefox** ([#48](https://github.com/raabesmps/howler/issues/48)): besides Chromium, the critical subset (33 of the 62 tests: the whole journey, single use, sound and mute, reduced motion, keyboard, the accessibility audit) now runs on WebKit with an iPhone 15 screen and on Firefox, one CI job per engine, side by side. These two never retry, so a retry cannot hide a difference between engines, and each keeps its own report as an artifact when it fails.
- **Idempotent creation** ([#47](https://github.com/raabesmps/howler/issues/47), [ADR-009](docs/decisions/ADR-009-idempotent-create.md)): a retry or a second tap after a dropped connection no longer makes a second howler and a second paid voice, and the first link is no longer lost. The browser sends one `Idempotency-Key` per sealing attempt; for 10 minutes the server answers a retry with the same token. The stored answer is encrypted with a key derived from the idempotency key, which the server does not keep, so "only the hash of the token is stored" still holds at rest. The same key with a different message is refused (409), simultaneous retries create one howler, and the hourly purge deletes expired keys. Asking again about a creation that is still being made does not use the creation limits (it has its own, `HOWLER_REPLAY_PER_MINUTE`), so a slow voice never turns the retries into a 429; a new or rotated key still counts.
- **Aggregate metrics, without tracking anyone** ([#45](https://github.com/raabesmps/howler/issues/45), [ADR-007](docs/decisions/ADR-007-aggregate-metrics.md)): daily counters in PostgreSQL for created, opened, expired and reported howlers, and for the server voice (generated, fallback to the browser's, failed, tokens and latency). One row per day and metric, never one per howler: no token, address, message or name, so nobody can rebuild a single howler from it. Increments are atomic, the purge never deletes them, and `php artisan howler:stats --days=30` prints the table and the rates (opened, expired, fallback, average voice cost).
- **Ready-made notes by occasion** ([#44](https://github.com/raabesmps/howler/issues/44)): under the paper, three suggestions (chase a friend, birthday, loving scolding, wake-up call, big congrats, dinner time; a different three each visit), in both languages. Tapping one fills the note, still editable, with the counter and the cursor following. They are only offered while the note is empty, so a suggestion can never replace what a person wrote.
- **"Hear an example"** ([#42](https://github.com/raabesmps/howler/issues/42)): a button on the write screen plays a demonstration howler (fixed message, a voice made once and served as a static file) over the same screen, with the talking envelope, the lit-up words and the burn. No API call, no cost per view, it works with the backend down; it has the loud-sound warning, the mute control and Escape, respects reduced motion, and closing it gives back the write screen with the text untouched. The two example voices (English and Portuguese) are remade with `scripts/make-example-voice.php`, under a new file name so browsers that cached the old ones do not keep them.
- **"Scream back"** ([#43](https://github.com/raabesmps/howler/issues/43)): the end screen of a burned howler invites a reply instead of a fresh start. It opens the write screen with a reply placeholder and the cursor already in the message field. Nothing of the howler that was just read goes along: no token, no name, nothing in the address.
- **Credits:** "Made by Raabe" with a link to her LinkedIn, in the footer of every screen.
- **Google Tag Manager, on the write screen only** ([ADR-006](docs/decisions/ADR-006-analytics.md)): never where a link token or a message could be seen. Off unless the build has an id, and only after the visitor accepts the new cookie notice (LGPD): refuse and accept side by side, the details of what is collected, and a "Cookies" link in the footer to change the choice.
- **Portuguese and English.** The whole interface comes in both languages. The language follows the browser, a button in the top right corner switches it, and the choice is remembered on the device. The message a person writes is never translated.
- **Light and dark theme**, a second button next to it. Dark is the default (the brand's own); the scream and the burn stay dark in either theme.
- **End-to-end tests** for both (39 in total), including the accessibility audit in the light theme and in Portuguese.

### Changed
- **The write screen** is a compact note with its button right under it, centred on the screen, instead of a page to fill. The text gets smaller as it grows so it always fits.
- **The envelope talks.** The flap is hinged like an upper lip and the front pocket is the lower jaw: they open and close about five times a second while the voice is loud, wider when it is louder, and shut in the pauses. The letter stands above the envelope, where it can be read, and stays there until the burn starts.
- **The share screen** has smaller buttons, side by side, with icons, and a green "Copied".
- **The scream and the burn** are a dark stage covering the whole window, which removes the visible edge of the page column behind them.
- **A shorter link.** The token in a howler link is now 22 characters (128 bits, as strong as a UUID) instead of 43. Links made before still work. See the update in [ADR-003](docs/decisions/ADR-003-data-model-and-retention.md).

### Fixed
- **Stack traces no longer carry what a call was given to Sentry** ([#49](https://github.com/raabesmps/howler/issues/49), [ADR-005](docs/decisions/ADR-005-error-monitoring.md)). The SDK puts the arguments of every call into the frames of an error's stack trace, and the production image kept them in exceptions, so an error raised inside opening or creating a howler would have sent its token or its message. Found by checking the real payload before switching Sentry on. The scrubber now empties them and the production PHP settings leave them out of exceptions. Sentry was still off, so nothing had been sent.
- **A silent audio clock can no longer trap the screen** ([#48](https://github.com/raabesmps/howler/issues/48)). The words follow the audio clock, and when that clock stands still (a phone that left the audio suspended, a machine with no sound device) the example, and the scream of a real howler, never ended, with the howler already spent. The wall clock, a little behind, is now a floor: while the audio runs nothing changes, and when it stalls the end still comes. Found because the Firefox run on CI, which has no sound card, never finished the example.
- **The closed envelope no longer runs under the words on a short screen** ([#48](https://github.com/raabesmps/howler/issues/48)). On the height of an iPhone with its browser bars the envelope was drawn over "Tap the seal.", leaving orange text on a red envelope (contrast 1.9:1, the minimum is 3:1); the WebKit run found it. The envelope now takes only the room the text leaves, and a very small screen scrolls instead of cutting off the footer.
- **The daily voice ceiling holds under a burst** ([#46](https://github.com/raabesmps/howler/issues/46), [ADR-008](docs/decisions/ADR-008-voice-budget.md)). It used to count the voices already made and then generate, so simultaneous creations all read the same number and all paid, and a call that was charged and then failed never counted. Now every call to the provider (a retry included) reserves its share with one atomic statement before it is sent, and gives it back only when the connection was never established. At the ceiling the howler is still created without a server voice, as before. The attempts show in `howler:stats`.

Next: refining the layout.

## [1.0.0] - 2026-11-24

The first release: the whole product, live at <https://howler.aquifunciona.dev.br>.

### Added
- **The product.** Write a message of up to 140 characters (and an optional name), get a one-time link. The recipient sees a closed envelope that rumbles, tears open and screams the message in a fixed, hysterical-mother voice, shaking with the loudness of the audio, then closes, burns from the centre outward and falls into powder. The link works once (checkpoints CP0 to CP5, tags `cp0` to `cp5`).
- **The voice.** Made on the server when the howler is created, with a pinned `gpt-audio` snapshot and the voice Coral; the transcript must match the text word for word (one retry), otherwise the browser's own voice reads it. Delivered with the one and only opening and deleted right after. Cleaned and levelled on the device (no echo, no hiss). A mute control before and during the scream, remembered between visits ([ADR-002](docs/decisions/ADR-002-voice-approach.md), CP4, CP8, CP9).
- **The API.** `POST /api/howlers`, `GET /api/howlers/{token}` (state only), `POST /api/howlers/{token}/open` (once, inside a transaction with `SELECT … FOR UPDATE`, `410 Gone` afterwards) and `POST /api/howlers/{token}/report`. Per-IP rate limits and a daily budget of server voices. OpenAPI 3.1 contract in [docs/api](docs/api/openapi.yaml) (CP7).
- **Privacy by construction.** Tokens are stored only as SHA-256 hashes; opening or expiring deletes the message; database `CHECK` constraints forbid content on a burned or expired howler; an hourly purge removes tombstones after 30 days; no IP or device is kept ([ADR-003](docs/decisions/ADR-003-data-model-and-retention.md), CP6).
- **Error monitoring** with Sentry, off unless a DSN is set, with a scrubber so tokens, messages, IPs, headers and breadcrumbs never leave ([ADR-005](docs/decisions/ADR-005-error-monitoring.md), CP10).
- **Tests and accessibility.** PHPUnit on PostgreSQL (including a 12-process concurrency test), Vitest, Playwright end to end on a phone viewport, axe checks on every screen, keyboard-only and reduced-motion paths, a loud-sound warning (CP9).
- **Performance.** The canvas burn watches its frame time and steps down through four quality levels on slow phones (CP9).
- **Delivery.** Production images (Laravel on PHP-FPM, Caddy with automatic HTTPS), Docker Compose, a one-VM deployment on Google Cloud, a deploy workflow that is manual and needs an approval, a database dump before each deploy, automatic rollback when the new version is unhealthy or the smoke test fails, a daily backup, and a runbook ([ADR-004](docs/decisions/ADR-004-hosting.md), CP10 and CP11).
- **Post-deploy smoke test** (`deploy/smoke.sh`): a howler's whole life against the real site, including an expiry and the purge (CP11).
- **Documentation** in English with a Portuguese twin of every document, an index, a checker for links and twins that runs in CI, and a README with the architecture and engineering notes.
- **License:** MIT.

### Changed
- Search engines may index the home page (`robots.txt`, no `noindex`). A howler link cannot be indexed: its token sits after the `#`, which crawlers never request (CP11).
- Production runs on the VM that served the first deploy, at the same domain. There is no online staging ([ADR-004](docs/decisions/ADR-004-hosting.md), CP11).

### Security
- Every API answer carries `nosniff`, `no-referrer`, a restrictive Content-Security-Policy and `same-origin` resource policy; the page gets HSTS, a Content-Security-Policy and frame protections from Caddy; request bodies over 8 KB are refused at the edge; CORS is closed by default.
- Secrets live only in the server's environment file and in GitHub secrets, never in the repository or an image. The deploy pins the server's SSH host key.

### Known limits
See the [release notes](docs/project/releases/v1.0.0.md): the production VM is small, Sentry is not switched on yet, SSH is open to the internet, and only Chromium is tested.

[Unreleased]: https://github.com/raabesmps/howler/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/raabesmps/howler/releases/tag/v1.0.0
