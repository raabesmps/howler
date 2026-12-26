# Test strategy and coverage notes

[English](TESTING.md) · [Português](../pt-BR/guides/TESTING.md)

What is tested, where, why, and what is deliberately not tested.

## The layers

| Layer | Tool | Where | What it proves | Runs in CI |
|-------|------|-------|----------------|------------|
| Backend | PHPUnit on a real PostgreSQL | `backend/tests` | The rules: states and their database constraints, the four endpoints, rate limits, retention, the voice (with OpenAI faked), and that two simultaneous openings give the message to one caller | `backend` job |
| Frontend units | Vitest + jsdom | `frontend/src/**/*.test.ts` | The pieces with logic: the HTTP client and its errors, the error wording, text timing, audio helpers, mute memory, the link-preview tags, the burn performance budget | `frontend` job |
| End to end | Playwright: Chromium (Pixel 7 screen, everything), WebKit (iPhone 15 screen) and Firefox (the `@critical` subset) | `e2e/tests` | A real browser against the real frontend, API and database: the journey, the single use, the failures, the sound controls, accessibility | `e2e`, `e2e (webkit)` and `e2e (firefox)` jobs |

The three layers answer different questions. The backend tests are the source of truth for the single-use promise (including a real concurrency test with 12 separate processes). The end-to-end tests prove the screens and the API agree with each other and with a person's keyboard and screen reader. The unit tests keep the logic fast to check.

## What the end-to-end tests cover

- **The journey** (`flow.spec.ts`): write, seal, share, a second browser opens it, it screams and burns, "already delivered".
- **Single use:** reload on the same device, another device, the API directly, six simultaneous openings (exactly one 200), and that merely looking at the link (what a chat preview does) does not burn it.
- **Failures:** rate limit (with the wait time, and the text kept), server unreachable on sealing and on arrival (with a working retry), connection lost while opening (the envelope stays closed and retryable), unknown link, reporting.
- **Keyboard and reduced motion:** the whole opening from the keyboard; with `prefers-reduced-motion` the words still arrive and it ends without the fire.
- **Sound** (`sound.spec.ts`): the loud-sound warning is shown before anything plays; muting works before opening, is remembered for the next howler, silences the browser voice too, and is still there to stop it midway.
- **Accessibility** (`a11y.spec.ts`): axe-core (WCAG 2.0 and 2.1, A and AA) on every screen, the page structure, zoom allowed, focus landing on the outcome, touch targets of at least 44 px.

The e2e API runs **without an OpenAI key**: howlers have no server voice and the browser's own voice reads them. That is the fallback path, and it keeps the suite free and deterministic. The server voice itself is covered by the backend tests with OpenAI faked, and by a manual run with the real key (below). No test can reach OpenAI: any outgoing request that is not faked fails the backend test.

## Running it

```
# backend and frontend units: see docs/guides/DEVELOPMENT.md
scripts/e2e-backend.sh            # where Docker runs: the API with the voice off, high rate limits, the howler_test database
cd e2e && npm install && npx playwright install chromium webkit firefox
npm test                          # the three engines; starts the frontend itself; set E2E_API_TARGET if the API is not on :8000
npx playwright test --project=webkit   # one engine (chromium, webkit or firefox)
E2E_ALL=1 npm test                # every test on every engine: to look for differences, not for CI
```

Afterwards, `docker compose up -d --force-recreate backend` returns the API to normal development settings. In CI the same thing runs in one job per engine (`e2e`, `e2e (webkit)`, `e2e (firefox)`), side by side, and each keeps its own report and traces as an artifact when it fails.

**Run WebKit and Firefox where Linux runs (CI, or WSL).** Playwright's WebKit for Windows has no Web Audio and no `speechSynthesis` at all, which no real Safari lacks: every test that opens a howler fails there for that reason alone. On Linux it has both. On Windows, run the three engines in WSL with Node 22 (copy `frontend/` and `e2e/` without `node_modules`, `npm ci`, `npx playwright install --with-deps`).

## The three engines

- **Chromium** runs all of the tests, with one retry in CI.
- **WebKit** (the engine under every iPhone browser, Safari included) and **Firefox** run the tests tagged `@critical` (`CRIT` in `e2e/tests/helpers.ts`): the whole journey and scream back, the single use, a dropped connection while sealing and while opening, the sound warning and the mute control, the keyboard, reduced motion, the example, the axe audit and the touch targets, and the light theme audit. The rest is the same code in the same page, so a second copy would cost minutes and prove nothing new. A new test that guards something an engine could render or play differently gets the tag.
- **No retries** on those two: a retry would hide exactly the difference they are there to find.
- Firefox in Playwright has no mobile emulation: it runs with the same phone size and touch, as a desktop engine.

**What they prove and what they cannot.** They prove the screens, layout, contrast, focus, `fetch` failures, `prefers-reduced-motion` and the Web Audio and `speechSynthesis` calls work in that engine. They do not prove how Safari behaves with a real finger and a real speaker: Playwright clicks without a user gesture policy, so the rule that iOS keeps audio locked until a tap, and that a suspended context needs `resume()` after it, is not tested (the test only proves the app starts the sound on the tap and does not throw). The same goes for Web Share and the clipboard (they need https and a real share sheet) and for the voices the phone actually has. Those stay on the manual checklist below, on a physical iPhone.

## Accessibility: what is automated and what is a manual check

Automated checks find roughly a third of real problems: contrast, names, roles, structure. The audit found and fixed:

- the character counter and the unspoken words in the scream had too little contrast over a gradient and over the paper (the words are now at least 4.5:1, the counter has its own backdrop);
- the mute button's visible text did not match its accessible name (WCAG 2.5.3): the visible text is now the name and never changes, `aria-pressed` carries the state;
- when the burn ended, keyboard focus was lost: it now lands on the outcome heading so a screen reader announces it;
- small touch targets: text buttons are now at least 44 px tall.

**The first-visit layout and contrast (`e2e/tests/first-visit.spec.ts`, issue #70).** Automated: the first screen has the pitch before the paper and the rule under the buttons, in both languages; "Hear an example" is a real outlined button below "Seal it"; the write screen, the sealed screen, the closed envelope and the end screen **do not scroll** (neither the page nor the envelope's own scroll area) at 390x844 and 1280x800, in both themes, with a full 140-character note, and in Portuguese (the longest texts); the loud-sound warning is 17 px or larger, directly under "Tap the seal." and in view; the sealed screen says it expires in 7 days and offers WhatsApp only where there is no share sheet; and the contrast of placeholders, the disabled "Seal it", the rule, "Loud sound." and "Copied" is at least 4.5:1 in both themes (computed from the painted colours, alpha included: axe does not look at placeholders). The contrast check found "Copied" turning into green text on the hovered orange button (1.5:1) as long as the pointer stayed on it. What the cookie notice must do (a close button that is not a choice, the short text first) is covered by unit tests (`CookieBanner.test.ts`); the screen-change bar by `router.test.ts`.

What this cannot prove: how the screen fits a real phone with its browser bars in and out (`dvh` is what the layout uses, and the emulator does not move the bars), and how the cookie notice looks with the real build, which has analytics on (the end-to-end build has none, so the notice itself is checked by unit tests and by hand).

Manual checklist to run on a phone before a release (not automatable):

- [ ] With a screen reader (TalkBack or VoiceOver): write and seal; open a link; the scream is announced as text; the outcome is announced at the end.
- [ ] With the system text size at the largest setting and with zoom at 200 percent: nothing is cut off or overlaps.
- [ ] With "reduce motion" on at the system level: no shaking and no fire.
- [ ] Mute before opening: nothing is heard, including the rumble and the paper tear.
- [ ] Landscape orientation still works.
- [ ] On a physical phone, first visit with no choice made on cookies: the write screen shows the pitch, the note, the buttons and the cookie notice together, covering nothing, and the X closes the notice without choosing.
- [ ] On a physical phone, the write screen and the sealed screen do not scroll with the browser bars showing.
- [ ] Show the first screen to one person who has never seen Howler, without explaining: do they say what it does? (The 5-second test of the issue.)
- [ ] On a physical iPhone (Safari): the first tap on the seal starts the rumble and the voice (audio unlock), muting before opening keeps it silent, and the share button opens the share sheet.

## Performance

The burn is the heavy part: a per-pixel burn pass, hundreds of flame sprites a second and a full-screen glow. Rather than tuning for one phone, it watches its own frame time and steps down through four quality levels (canvas resolution, how often the burn front is recomputed, how many particles are spawned). It only goes down, and a wall-clock deadline ends it on a device too slow to finish. Phones that report few cores or little memory start one level down. See `frontend/src/burn/budget.ts` (unit tested).

Measured in headless Chromium on a development machine, with the browser throttled by a CPU slowdown factor to stand in for a slower phone (a rough stand-in: software rendering, not a real GPU):

| CPU slowdown | Before the budget | With the budget |
|--------------|-------------------|-----------------|
| 1x (this machine) | 23 fps | 52 to 54 fps |
| 4x | 3 fps | 5 to 16 fps |
| 6x | 2 fps | 5 to 13 fps |

The throttled numbers vary from run to run because the budget needs a few frames to step down after the throttle starts. A 6x slowdown is far below any phone sold today; the point of the numbers is the direction. **A test on a real phone is still the validation** (CP9's "how to validate"): note any stutter during the burn.

## Coverage notes

- There is no coverage percentage on purpose. The risks are in behavior (single use, privacy, retention, failure handling), and those are tested directly, not measured by lines.
- **Not covered by automation:** how the voice and the effects *sound* (they are judged by ear, ADR-002), how the burn *looks* on a real phone, the real OpenAI call (covered by a manual run with a key), and Web Share (it needs https and a real share sheet; the copy fallback is what the tests can reach).
- **Known gaps:** WebKit and Firefox run the critical subset only, in Playwright's builds, not on a physical iPhone (what that adds is in "The three engines"); the stress and load behavior of the API is not measured; the daily voice budget is tested with a small limit, not at 300.
