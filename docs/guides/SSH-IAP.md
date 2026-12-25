# SSH to the VM through Google's IAP tunnel

[English](SSH-IAP.md) · [Português](../pt-BR/guides/SSH-IAP.md)

Why and what: the deploy connects to the VM over SSH from GitHub's runners, whose addresses change, so port 22 cannot be limited to a list of addresses. Google's Identity-Aware Proxy (IAP) gives the runner a tunnel instead: port 22 is then allowed only from Google's IAP range, and only a signed-in identity with the right permission can use it. The decision and the alternatives are in [ADR-011](../decisions/ADR-011-ssh-over-iap.md).

What does **not** change: the deploy user, the deploy key, the pinned host key and everything the scripts do on the VM. Only the road to port 22 changes. The workflows reach the VM as `howler-prod` (an ssh config written by [deploy/ssh-config.sh](../../deploy/ssh-config.sh)), by the road you pick when you run them: `direct` (the original) or `iap`.

**The order matters, and the old road keeps working until the last step.** Everything below is the owner's to run in Google Cloud and GitHub; the code only reads the values.

| Step | What | Reversible by |
|------|------|---------------|
| 1 to 6 | Google Cloud: APIs, service account, federation, one extra firewall rule | deleting what was created |
| 7 | GitHub variables | deleting them |
| 8 | Test: the SSH check workflow by IAP | nothing changed on the VM |
| 9 | Test deploy by IAP (the version already running) | the deploy rolls itself back |
| 10 | Closing port 22 to the world (needs your go) | one command |

## 1. Values

In [Cloud Shell](https://shell.cloud.google.com) (or any terminal with `gcloud` signed in as the owner):

```
PROJECT=howler-23112026
ZONE=us-central1-c
VM=instance-20261123-233817
REPO=raabesmps/howler
REPO_ID=1467722247          # gh api repos/raabesmps/howler --jq .id
gcloud config set project $PROJECT
NUMBER=$(gcloud projects describe $PROJECT --format='value(projectNumber)'); echo $NUMBER
gcloud compute instances list --format='table(name,zone.basename(),status)'    # this VM must be the only one
```

## 2. Turn on the APIs

```
gcloud services enable iap.googleapis.com iamcredentials.googleapis.com sts.googleapis.com
```

## 3. A service account that can only open the tunnel

```
gcloud iam service-accounts create howler-deployer --display-name="Howler deploy (GitHub Actions)"
SA=howler-deployer@$PROJECT.iam.gserviceaccount.com
gcloud projects add-iam-policy-binding $PROJECT --member="serviceAccount:$SA" --role=roles/iap.tunnelResourceAccessor
```

It gets no other role and **no key is created for it**: GitHub proves who it is each run (step 4). `roles/iap.tunnelResourceAccessor` is "IAP-secured Tunnel User": it lets the account open a tunnel to the VM and does nothing else (no SSH keys in metadata, no OS Login, no instance control; the login is still the deploy key). It is granted on the project because this VM is the only one in it (checked in step 1); to narrow it to this one instance, use the console: **Security → Identity-Aware Proxy → SSH and TCP resources → the VM → Add principal**.

## 4. Let this repository, and only the `production` environment, act as that account

```
gcloud iam workload-identity-pools create github --location=global --display-name="GitHub Actions"
gcloud iam workload-identity-pools providers create-oidc howler --location=global --workload-identity-pool=github \
  --issuer-uri="https://token.actions.githubusercontent.com" \
  --attribute-mapping="google.subject=assertion.sub,attribute.repository=assertion.repository" \
  --attribute-condition="assertion.repository_id=='$REPO_ID' && assertion.environment=='production'"
gcloud iam service-accounts add-iam-policy-binding $SA --role=roles/iam.workloadIdentityUser \
  --member="principalSet://iam.googleapis.com/projects/$NUMBER/locations/global/workloadIdentityPools/github/attribute.repository/$REPO"
```

The condition is the lock: a token is accepted only if it comes from this repository (by its numeric id, so a renamed or recreated repository does not inherit it) **and** from a job that runs in the `production` environment, which is the one that waits for your approval and only runs from `main`. A pull request, a fork or another workflow cannot get in.

## 5. Add the firewall rule for the IAP range (does not remove anything)

```
NET=$(gcloud compute instances describe $VM --zone=$ZONE --format='value(networkInterfaces[0].network.basename())'); echo $NET
gcloud compute firewall-rules create allow-ssh-from-iap --network=$NET --direction=INGRESS --action=ALLOW \
  --rules=tcp:22 --source-ranges=35.235.240.0/20 --description="SSH only through the IAP tunnel"
gcloud compute firewall-rules list --filter="network:$NET" --format='table(name,sourceRanges.list(),allowed[].map().firewall_rule().list(),disabled)'
```

You will see the rule that opens 22 to everyone (`default-allow-ssh`, `0.0.0.0/0`) next to the new one. Leave it for now: it is the old road.

## 6. Your own way in, through the tunnel

So that closing port 22 never locks you out (your home address can change):

```
gcloud compute ssh $VM --zone=$ZONE --tunnel-through-iap --command='echo ok from the tunnel'
```

If it says permission denied, give yourself the same role: `gcloud projects add-iam-policy-binding $PROJECT --member="user:<your google account>" --role=roles/iap.tunnelResourceAccessor`. The last resort, if you are ever locked out, does not need port 22: from Cloud Shell, `gcloud compute firewall-rules update default-allow-ssh --no-disabled` opens the old road again (it is a change to the firewall, not a connection to the VM).

## 7. GitHub variables

In the repository: **Settings → Secrets and variables → Actions → Variables → New repository variable** (these are not secrets, they are addresses). Use the output of step 1 for the provider:

| Name | Value |
|------|-------|
| `GCP_PROJECT` | `howler-23112026` |
| `GCP_ZONE` | `us-central1-c` |
| `GCP_INSTANCE` | `instance-20261123-233817` |
| `GCP_DEPLOY_SERVICE_ACCOUNT` | `howler-deployer@howler-23112026.iam.gserviceaccount.com` |
| `GCP_WORKLOAD_IDENTITY_PROVIDER` | `projects/<NUMBER>/locations/global/workloadIdentityPools/github/providers/howler` |

`PRODUCTION_SSH_KEY`, `PRODUCTION_SSH_KNOWN_HOSTS`, `PRODUCTION_SSH_USER` and `PRODUCTION_SSH_HOST` stay as they are: the key and the pinned host key are the same on both roads, and `PRODUCTION_SSH_HOST` is only used by `direct`.

## 8. Test 1: the SSH check by IAP (changes nothing on the VM)

**Actions → SSH check → Run workflow** on `main`, `ssh_path` = `iap`, then approve the `production` environment. It logs in, prints the user, the host and the running tag, and fails unless the address the VM saw is inside `35.235.240.0/20`. Success looks like `the VM saw 35.235.x.x: the connection came through the IAP tunnel`.

If it fails, the message says where:

| Message | Cause |
|---------|-------|
| `Unable to acquire impersonated credentials` or `failed to generate Google Cloud federated token` | Step 4: the condition, the pool name, or the provider value in step 7 |
| `not authorized` or `PERMISSION_DENIED ... iap.tunnelInstances.accessViaIAP` | Step 3: the role on the service account |
| `... compute.instances.get` | add `roles/compute.viewer` to the service account (same command as step 3) |
| `Connection timed out` or `failed to connect to backend` | Step 5: the firewall rule, or the VM is down |
| `Host key verification failed` | the pinned host key is not the one on the VM (it changed, or the secret is wrong) |

## 9. Test 2: a deploy by IAP, of the version already running

**Actions → Deploy production → Run workflow** on `main`, `ssh_path` = `iap`, and in `tag` the 12 characters printed as `running_tag` in test 1 (or `cat /opt/howler/.current_tag` on the VM). That redeploys the images that already run, so nothing changes for visitors, and it exercises the whole path: copy, dump, login to the registry, deploy, health check, smoke test, and the automatic rollback if the smoke fails. The summary names the road used.

## 10. Close port 22 to the world (only with the owner's go, and only after tests 1 and 2 passed)

Disable, do not delete, so that coming back is one command:

```
gcloud compute firewall-rules list --filter="allowed[].ports:22 AND sourceRanges:0.0.0.0/0" --format='value(name)'
gcloud compute firewall-rules update default-allow-ssh --disabled        # the name(s) listed above
```

Then prove both sides:

1. **From your computer the open road is shut:** `ssh -o ConnectTimeout=8 deploy@<the VM address>` times out.
2. **The tunnel still works:** run the SSH check and the deploy by `iap` again; they pass. And `gcloud compute ssh $VM --zone=$ZONE --tunnel-through-iap` still gets you in.

To go back: `gcloud compute firewall-rules update default-allow-ssh --no-disabled`. After a week without trouble, delete the rule. A small follow-up pull request then makes `iap` the default of the two workflows and removes the `direct` road and `PRODUCTION_SSH_HOST`.

## Good to know

- A deploy by IAP opens a few SSH connections, each starting `gcloud`; the config shares one connection per run (`ControlMaster`), so the extra time is a few seconds.
- The IAP tunnel needs nothing on the VM: it reaches port 22 from `35.235.240.0/20`, which is why that range is the only one the rule allows.
- Nothing here stores a Google key anywhere. If the repository's variables leaked, they hold only names; the token a run gets is short-lived and bound to the repository and the `production` environment.
