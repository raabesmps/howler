#!/usr/bin/env bash
# Prepares SSH for the deploy workflows (deploy-production.yml and ssh-check.yml): the deploy key, the pinned host key and an
# ssh config with one host, `howler-prod`. After it, `ssh howler-prod ...` and `scp file howler-prod:/opt/howler/` work the same
# whichever way the machine is reached (docs/guides/SSH-IAP.md, ADR-011):
#
#   SSH_PATH=direct  straight to the VM's public address on port 22 (the original path)
#   SSH_PATH=iap     through Google's Identity-Aware Proxy tunnel: the same key, the same user, the same pinned host key;
#                    only the road changes, so the firewall can allow port 22 from Google's IAP range alone.
#
# Everything comes in through the environment (never as arguments, never printed):
#   SSH_KEY, SSH_KNOWN_HOSTS, SSH_USER, SSH_PATH (default direct)
#   direct: SSH_HOST            iap: GCP_PROJECT, GCP_ZONE, GCP_INSTANCE
#   SSH_DIR (default ~/.ssh) is where the files go; the tests point it at a temporary folder.
set -euo pipefail

SSH_DIR="${SSH_DIR:-$HOME/.ssh}"
SSH_PATH="${SSH_PATH:-direct}"

# These values land in a config file, so each one must look like what it is, or the run stops before writing anything.
check() { # check <name> <value> <regex>
  [[ "$2" =~ $3 ]] || { echo "ssh-config: $1 is missing or has a shape it should not have" >&2; exit 1; }
}
check SSH_USER "${SSH_USER:-}" '^[a-z_][a-z0-9_-]{0,31}$'
[ -n "${SSH_KEY:-}" ] || { echo "ssh-config: SSH_KEY is empty" >&2; exit 1; }
[ -n "${SSH_KNOWN_HOSTS:-}" ] || { echo "ssh-config: SSH_KNOWN_HOSTS is empty" >&2; exit 1; }

install -m 700 -d "$SSH_DIR"
# tr -d '\r': a secret pasted from Windows carries CRLF line endings, which break both the key and the host key
printf '%s\n' "$SSH_KEY" | tr -d '\r' > "$SSH_DIR/deploy_key"
chmod 600 "$SSH_DIR/deploy_key"

case "$SSH_PATH" in
  direct)
    check SSH_HOST "${SSH_HOST:-}" '^[A-Za-z0-9.:-]{1,253}$'
    printf '%s\n' "$SSH_KNOWN_HOSTS" | tr -d '\r' > "$SSH_DIR/known_hosts"
    ROAD="HostName ${SSH_HOST}"
    ;;
  iap)
    check GCP_PROJECT "${GCP_PROJECT:-}" '^[a-z][a-z0-9-]{4,28}[a-z0-9]$'
    check GCP_ZONE "${GCP_ZONE:-}" '^[a-z]+-[a-z]+[0-9]+-[a-z]$'
    check GCP_INSTANCE "${GCP_INSTANCE:-}" '^[a-z]([-a-z0-9]{0,61}[a-z0-9])?$'
    # The pinned line names the VM by its address; through the tunnel there is no address, so the same key is filed under the
    # name the config uses (HostKeyAlias). The key is still the one pinned: a different machine behind the tunnel is refused.
    printf '%s\n' "$SSH_KNOWN_HOSTS" | tr -d '\r' | awk 'NF >= 3 && $1 !~ /^#/ { $1 = "howler-prod"; print }' > "$SSH_DIR/known_hosts"
    ROAD="HostName howler-prod
  HostKeyAlias howler-prod
  ProxyCommand gcloud compute start-iap-tunnel ${GCP_INSTANCE} 22 --listen-on-stdin --project=${GCP_PROJECT} --zone=${GCP_ZONE} --verbosity=warning
  ControlMaster auto
  ControlPath ${SSH_DIR}/cm-%C
  ControlPersist 120"
    ;;
  *)
    echo "ssh-config: SSH_PATH must be direct or iap" >&2; exit 1
    ;;
esac
chmod 644 "$SSH_DIR/known_hosts"
[ -s "$SSH_DIR/known_hosts" ] || { echo "ssh-config: no usable line in SSH_KNOWN_HOSTS" >&2; exit 1; }

cat > "$SSH_DIR/config" <<CONF
Host howler-prod
  ${ROAD}
  User ${SSH_USER}
  IdentityFile ${SSH_DIR}/deploy_key
  IdentitiesOnly yes
  BatchMode yes
  PasswordAuthentication no
  StrictHostKeyChecking yes
  UserKnownHostsFile ${SSH_DIR}/known_hosts
  ServerAliveInterval 30
CONF
chmod 600 "$SSH_DIR/config"
echo "ssh ready: howler-prod via ${SSH_PATH}"
