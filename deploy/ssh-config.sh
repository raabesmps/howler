#!/usr/bin/env bash
# Prepares SSH for the deploy workflows (deploy-production.yml and ssh-check.yml): the deploy key, the pinned host key and an
# ssh config with one host, `howler-prod`. After it, `ssh howler-prod ...` and `scp file howler-prod:/opt/howler/` work.
#
# The VM is reached through Google's Identity-Aware Proxy tunnel (docs/guides/SSH-IAP.md, ADR-011): the same deploy key, user
# and pinned host key as always, with `gcloud compute start-iap-tunnel` as the road. The firewall allows port 22 from Google's
# IAP range only, so there is no other way in from a runner. `gcloud` must be signed in already (the workflows do it first).
#
# Everything comes in through the environment (never as arguments, never printed):
#   SSH_KEY, SSH_KNOWN_HOSTS, SSH_USER, GCP_PROJECT, GCP_ZONE, GCP_INSTANCE
#   SSH_DIR (default ~/.ssh) is where the files go; the tests point it at a temporary folder.
set -euo pipefail

SSH_DIR="${SSH_DIR:-$HOME/.ssh}"

# These values land in a config file, so each one must look like what it is. All of it is checked before anything is written.
check() { # check <name> <value> <regex>
  [[ "$2" =~ $3 ]] || { echo "ssh-config: $1 is missing or has a shape it should not have" >&2; exit 1; }
}
check SSH_USER "${SSH_USER:-}" '^[a-z_][a-z0-9_-]{0,31}$'
check GCP_PROJECT "${GCP_PROJECT:-}" '^[a-z][a-z0-9-]{4,28}[a-z0-9]$'
check GCP_ZONE "${GCP_ZONE:-}" '^[a-z]+-[a-z]+[0-9]+-[a-z]$'
check GCP_INSTANCE "${GCP_INSTANCE:-}" '^[a-z]([-a-z0-9]{0,61}[a-z0-9])?$'
[ -n "${SSH_KEY:-}" ] || { echo "ssh-config: SSH_KEY is empty" >&2; exit 1; }
[ -n "${SSH_KNOWN_HOSTS:-}" ] || { echo "ssh-config: SSH_KNOWN_HOSTS is empty" >&2; exit 1; }

# The pinned line names the VM by its address; through the tunnel there is no address, so the same key is filed under the name
# the config uses (HostKeyAlias). It is still the pinned key: a different machine behind the tunnel is refused.
KNOWN="$(printf '%s\n' "$SSH_KNOWN_HOSTS" | tr -d '\r' | awk 'NF >= 3 && $1 !~ /^#/ { $1 = "howler-prod"; print }')"
[ -n "$KNOWN" ] || { echo "ssh-config: no usable line in SSH_KNOWN_HOSTS" >&2; exit 1; }

install -m 700 -d "$SSH_DIR"
# tr -d '\r': a secret pasted from Windows carries CRLF line endings, which break both the key and the host key
printf '%s\n' "$SSH_KEY" | tr -d '\r' > "$SSH_DIR/deploy_key"
chmod 600 "$SSH_DIR/deploy_key"
printf '%s\n' "$KNOWN" > "$SSH_DIR/known_hosts"
chmod 644 "$SSH_DIR/known_hosts"

cat > "$SSH_DIR/config" <<CONF
Host howler-prod
  HostName howler-prod
  HostKeyAlias howler-prod
  ProxyCommand gcloud compute start-iap-tunnel ${GCP_INSTANCE} 22 --listen-on-stdin --project=${GCP_PROJECT} --zone=${GCP_ZONE} --verbosity=warning
  User ${SSH_USER}
  IdentityFile ${SSH_DIR}/deploy_key
  IdentitiesOnly yes
  BatchMode yes
  PasswordAuthentication no
  StrictHostKeyChecking yes
  UserKnownHostsFile ${SSH_DIR}/known_hosts
  ServerAliveInterval 30
  ControlMaster auto
  ControlPath ${SSH_DIR}/cm-%C
  ControlPersist 120
CONF
chmod 600 "$SSH_DIR/config"
echo "ssh ready: howler-prod through the IAP tunnel"
