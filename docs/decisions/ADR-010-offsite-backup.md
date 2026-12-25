# ADR-010: No copy of the backup outside the VM (for now)

[English](ADR-010-offsite-backup.md) · [Português](../pt-BR/decisions/ADR-010-offsite-backup.md)

Status: accepted (2026-12-25)
Date: 2026-12-25

## Context

`deploy/backup.sh` writes a daily dump on the VM and keeps 7 of them (section 8 of the deployment guide). If the VM or its disk is lost, the dumps go with it. The question from the hardening issue (#50) is whether to copy them to a bucket outside the VM.

What is in the database: howlers that are waiting to be opened (a message of up to 140 characters, a name, the hash of the link, sometimes a stored voice), and small counters. A howler lives 7 days and is deleted once opened (ADR-003). Nothing there is an account, a payment or an archive.

## Decision

**No external copy.** The data is short-lived by design, and a copy outside the VM would work against the two promises the product makes.

- **What losing the VM costs is small and bounded.** At most the howlers not yet opened (7 days at the most), plus the daily counters. The application itself is rebuilt from the images and the compose file, with an empty database, by the same deploy workflow. The people who lose a howler can send it again.
- **A copy would weaken "deleted once opened".** A dump holds the messages of howlers that were still sealed when it was taken. On the VM that is already true for up to 7 days; in a bucket it would be a second place, under another account and set of credentials, with its own retention to get right and its own way to leak. The message is the most personal thing the product touches.
- **It adds things to run for a problem that costs little.** A bucket, a service account, a key (or federation) for the cron job, a lifecycle rule that must never be longer than the dump retention, and a restore path that is tested from there. All of it for a loss that is cheap.
- **The restore from the local dump is tested** (`scripts/restore-drill.sh`), which is what protects against the failure that actually happens: a bad migration or a mistake. Disk loss is the rarer one.

## Consequences

- If the VM disk is lost, the unopened howlers are lost with it. This is written in the deployment guide so nobody finds out in the middle of an incident.
- The guide says what to do if the decision changes: a bucket in the same project, a lifecycle rule of 7 days or less, uploads with a service account that can only write, and the restore drill run against the copy.

## When to revisit

- The product starts keeping something that is worth more than a week (accounts, payments, history).
- A loss of the VM disk really happens, or the howlers' lifetime gets longer.
- The scale is such that "send it again" is no longer acceptable to the people affected.
