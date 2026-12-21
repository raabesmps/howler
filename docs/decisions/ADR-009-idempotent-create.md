# ADR-009: Idempotent creation, and what it does to "only the hash is kept"

[English](ADR-009-idempotent-create.md) · [Português](../pt-BR/decisions/ADR-009-idempotent-create.md)

Status: accepted (2026-12-21)
Date: 2026-12-21

## Context

Creating a howler waits for the voice (up to two calls of 30 seconds). If the connection drops, or the person taps again, the browser repeats the request. Today that makes two howlers and two paid voices, and the first link is lost, because the token is shown once and only its hash is stored (ADR-003).

A retry must not create or pay twice, and it must give back the same link. That means the server has to remember, for a short time, the answer it gave, and the answer contains the token. This collides with the promise that the server keeps only the token's hash.

## Decision

- **The client sends a key per sealing attempt** in the `Idempotency-Key` header: a random UUID made in the browser when "Seal it" is tapped. A retry of the same attempt (same text, same name) reuses the key; an edit starts a new attempt with a new key. A request without the header behaves as before.
- **The server remembers the answer for 10 minutes**, in its own table (`idempotency_keys`): a hash of the key, a hash of the payload (message and name), the encrypted answer, and the expiry. A replay inside the window returns the same answer (the same token), with no new howler, no new voice and no new charge.
- **The answer is encrypted with a key derived from the idempotency key itself** (AES-256-GCM, key from HKDF-SHA256 of the raw key). The raw key lives only in the browser of the person who sent the howler; the server stores only its hash. So the database, a backup or a dump holds a token that cannot be read without a secret the server does not keep. "Only the hash is kept" stays true in the sense that matters: nothing at rest on the server lets anyone open a howler. While a request is being served the server naturally sees the key and the token, as it does when it creates a howler.
- **The table has no link to the howler** (no howler id, no foreign key), so nothing of the key stays next to a howler, and a howler's tombstone says nothing about its key.
- **A retry does not spend the creation quota.** The create limits (5 a minute, 40 a day per IP) would otherwise count the browser's "still creating?" questions, and a slow voice would turn them into a 429 and a lost link. A request whose key and payload match an attempt the server already counted (a stored answer, or a claim still being served) uses its own, more generous, per-IP limit (`HOWLER_REPLAY_PER_MINUTE`, 120). There is no bypass: a new or rotated key, a different payload, an expired key and a dead claim (which would create and pay again) all count as new creations.
- **The payload hash is an HMAC**, keyed with a key derived from the idempotency key, not a plain SHA-256: a short message and a name could be confirmed against a guess (the suggestions are public) by anyone holding a dump. The text is normalised (trimmed, an empty name is no name) before hashing.
- **The same key with a different payload is refused with 409** (`idempotency_conflict`) and creates nothing.
- **Two simultaneous requests with the same key create one howler.** The first claims the key with an insert; the other sees the claim and answers 409 `idempotency_in_progress` with `Retry-After`, and the browser tries again shortly and gets the stored answer. A claim whose request died (older than two minutes, longer than a creation can take) is taken over.
- **A creation that fails releases its claim**, so the retry can run.
- **The rows are deleted by the hourly purge** once expired, and an expired row is never used (it counts as absent), so a key is dead after 10 minutes, and the row is gone within the hour.
- **Replays are counted** in the aggregate metrics (ADR-007) as `idempotent_replay`, and they do not count as created howlers.

## Alternatives considered

- **Store the plain answer for 10 minutes:** simplest, but for 10 minutes a database reader could open howlers, and a backup taken in that window would keep tokens. It breaks the promise. Rejected.
- **Do not store the token; on replay, return a new link for the same howler:** the token cannot be rebuilt from its hash, and a new token would need the howler to be re-keyed, which means keeping something that unlocks it. Rejected.
- **Make the token derivable from the idempotency key** (token = HMAC of the key): then no answer needs storing, but the token would be a function of a value that travels in a header and appears in logs of proxies. Rejected: a link's secrecy should not depend on a header value.
- **Block the second request until the first finishes:** it holds a PHP worker for up to a minute on a small VM. Rejected in favour of 409 and a retry.
- **Let retries count against the creation limits:** simplest, and wrong: found in review, the sixth "still creating?" in a minute was a 429. Rejected.
- **Rely on the button being disabled in the browser:** it does not cover a connection that drops after the server created the howler. That is the case that matters.

## Consequences

- During 10 minutes the server holds an encrypted copy of the answer; the key to read it is not on the server.
- The frontend needs one more piece of state (the attempt key) and a small retry for the "in progress" answer.
- A person who sends the same text twice on purpose, within the same sealing attempt, gets one howler. Editing the text, or leaving and coming back, is a new attempt.
- The window is short on purpose: long enough for a retry after a dropped connection, short enough to be forgotten.
