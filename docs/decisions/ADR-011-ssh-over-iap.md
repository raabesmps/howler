# ADR-011: SSH to the VM through Google's IAP tunnel

[English](ADR-011-ssh-over-iap.md) · [Português](../pt-BR/decisions/ADR-011-ssh-over-iap.md)

Status: accepted and in force (2026-12-25); port 22 closed to the world and proved both ways
Date: 2026-12-25

## Context

The deploy workflow reaches the VM over SSH from GitHub-hosted runners. Port 22 is open to the world, protected by keys only. The goal of the ops issue (#49) was "SSH answers only from the owner's address and the deploy keeps working", and those two cannot both hold: the runners' addresses are many and change, so an allow-list of the owner's address stops the deploy.

## Decision

Reach port 22 through **Identity-Aware Proxy (IAP) TCP forwarding**, and allow port 22 in the firewall **only from Google's IAP range** (`35.235.240.0/20`).

- **The runner signs in to Google Cloud with Workload Identity Federation**: GitHub issues a short-lived OIDC token for the run, and Google exchanges it for the identity of a service account. No key for that account exists anywhere. The provider accepts only tokens from this repository (by its numeric id) running in the `production` environment, which waits for the owner's approval and only runs from `main`.
- **The service account has one role**, `roles/iap.tunnelResourceAccessor`, which lets it open a tunnel and nothing else.
- **The login does not change**: the same `deploy` user, the same deploy key, the same pinned host key. IAP is only the road. The workflows use an ssh config (`howler-prod`) written by `deploy/ssh-config.sh`, with `gcloud compute start-iap-tunnel` as the `ProxyCommand`.
- **The owner reaches the VM the same way** (`gcloud compute ssh --tunnel-through-iap`), so a change of her home address can never lock her out.
- **The rollout was additive, and is done.** The workflows briefly had a choice of road (`direct` or `iap`), a read-only workflow (`ssh-check`) proved the tunnel without deploying, a deploy of the version already running proved the whole path, and only then the world-open rule was **disabled** (not deleted). After that, `direct` was removed: the workflows use the tunnel only.

### `start-iap-tunnel` as the proxy command, not `gcloud compute ssh`

`gcloud compute ssh --tunnel-through-iap` uses the same tunnel, but it also manages the login: it puts a key in the project's metadata or uses OS Login, which asks for more permissions on the service account (editing instance or project metadata, or OS Login roles), creates a second kind of credential on the VM, and replaces the pinned host key with Google's own known-hosts handling. Using the tunnel alone keeps the account's power minimal and the authentication exactly as it is now and as the runbook describes it. The cost is one `ProxyCommand` line. `scp` works unchanged.

## Alternatives considered

- **Allow GitHub's published address ranges.** Several thousand ranges that change; a firewall rule takes a bounded number of ranges and the list would need a job to keep it in sync. And it would still allow any GitHub-hosted runner, of any repository. Rejected.
- **A self-hosted runner** (on the VM or beside it). Makes the SSH local, but puts a long-lived machine that runs workflow code next to production. Rejected.
- **Leave 22 open with keys only.** What runs today; password login is off and root login is off. It is acceptable and it is the fallback, but it keeps the whole internet knocking and the logs noisy. Kept only until the tunnel is proved.
- **A VPN or a mesh (Tailscale and the like).** Another service to trust, another credential on the VM and on the runner, for what Google already offers inside the project.
- **A deploy that does not use SSH** (the VM pulls on a signal). A larger redesign of the deploy; not worth it for this.

## Consequences

- The deploy path depends on three Google services (IAP, Security Token Service, IAM Credentials) in addition to GitHub. If they are down the deploy waits. The way back is a firewall change that needs no SSH: re-enable the disabled rule (`gcloud compute firewall-rules update default-allow-ssh --no-disabled`) and the VM answers on 22 again, though the workflows would no longer use that road.
- A deploy opens its SSH connections through `gcloud`, a few seconds slower in total.
- The checklist of what the owner configures in Google Cloud and GitHub, with the tests and the way back, is [guides/SSH-IAP.md](../guides/SSH-IAP.md).

## When to revisit

- Google changes the IAP range or the pricing of the tunnel (today it has no charge for this use).
- The deploy moves to something that does not use SSH.
