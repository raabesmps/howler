# SSH para a VM pelo túnel IAP do Google

[English](../../guides/SSH-IAP.md) · [Português](SSH-IAP.md)

Por quê e o quê: o deploy conecta na VM por SSH a partir dos runners do GitHub, cujos endereços mudam, então a porta 22 não pode ser limitada a uma lista de endereços. O Identity-Aware Proxy (IAP) do Google dá ao runner um túnel no lugar: a porta 22 passa a aceitar só a faixa do IAP, e só uma identidade autenticada com a permissão certa consegue usá-lo. A decisão e as alternativas estão no [ADR-011](../decisions/ADR-011-ssh-over-iap.md).

O que **não** muda: o usuário de deploy, a chave de deploy, a chave de host fixada e tudo o que os scripts fazem na VM. Muda só o caminho até a porta 22. Os workflows chegam na VM como `howler-prod` (uma config de ssh escrita por [deploy/ssh-config.sh](../../../deploy/ssh-config.sh)), pelo caminho que você escolhe ao rodá-los: `direct` (o original) ou `iap`.

**A ordem importa, e o caminho antigo continua funcionando até o último passo.** Tudo abaixo é da dona, no Google Cloud e no GitHub; o código só lê os valores.

| Passo | O quê | Como desfazer |
|-------|-------|---------------|
| 1 a 6 | Google Cloud: APIs, conta de serviço, federação, uma regra de firewall a mais | apagar o que foi criado |
| 7 | Variáveis do GitHub | apagá-las |
| 8 | Teste: o workflow de checagem de SSH por IAP | nada muda na VM |
| 9 | Deploy de teste por IAP (a versão que já está no ar) | o deploy se desfaz sozinho |
| 10 | Fechar a porta 22 para o mundo (precisa do seu aval) | um comando |

## 1. Valores

No [Cloud Shell](https://shell.cloud.google.com) (ou qualquer terminal com `gcloud` logado como a dona):

```
PROJECT=howler-23112026
ZONE=us-central1-c
VM=instance-20261123-233817
REPO=raabesmps/howler
REPO_ID=1467722247          # gh api repos/raabesmps/howler --jq .id
gcloud config set project $PROJECT
NUMBER=$(gcloud projects describe $PROJECT --format='value(projectNumber)'); echo $NUMBER
gcloud compute instances list --format='table(name,zone.basename(),status)'    # esta VM deve ser a única
```

## 2. Ligar as APIs

```
gcloud services enable iap.googleapis.com iamcredentials.googleapis.com sts.googleapis.com
```

## 3. Uma conta de serviço que só abre o túnel

```
gcloud iam service-accounts create howler-deployer --display-name="Howler deploy (GitHub Actions)"
SA=howler-deployer@$PROJECT.iam.gserviceaccount.com
gcloud projects add-iam-policy-binding $PROJECT --member="serviceAccount:$SA" --role=roles/iap.tunnelResourceAccessor
```

Ela não recebe nenhum outro papel e **nenhuma chave é criada para ela**: o GitHub prova quem é a cada execução (passo 4). `roles/iap.tunnelResourceAccessor` é o "IAP-secured Tunnel User": deixa a conta abrir um túnel até a VM e nada além disso (sem chaves SSH nos metadados, sem OS Login, sem controle da instância; o login continua sendo a chave de deploy). Ele é concedido no projeto porque esta VM é a única nele (conferido no passo 1); para restringir a esta instância, use o console: **Security → Identity-Aware Proxy → SSH and TCP resources → a VM → Add principal**.

## 4. Deixar este repositório, e só o ambiente `production`, agir como essa conta

```
gcloud iam workload-identity-pools create github --location=global --display-name="GitHub Actions"
gcloud iam workload-identity-pools providers create-oidc howler --location=global --workload-identity-pool=github \
  --issuer-uri="https://token.actions.githubusercontent.com" \
  --attribute-mapping="google.subject=assertion.sub,attribute.repository=assertion.repository" \
  --attribute-condition="assertion.repository_id=='$REPO_ID' && assertion.environment=='production'"
gcloud iam service-accounts add-iam-policy-binding $SA --role=roles/iam.workloadIdentityUser \
  --member="principalSet://iam.googleapis.com/projects/$NUMBER/locations/global/workloadIdentityPools/github/attribute.repository/$REPO"
```

A condição é a tranca: um token só é aceito se vier deste repositório (pelo id numérico, então um repositório renomeado ou recriado não herda) **e** de um job que roda no ambiente `production`, que é o que espera a sua aprovação e só roda a partir da `main`. Uma pull request, um fork ou outro workflow não entram.

## 5. Criar a regra de firewall da faixa do IAP (não remove nada)

```
NET=$(gcloud compute instances describe $VM --zone=$ZONE --format='value(networkInterfaces[0].network.basename())'); echo $NET
gcloud compute firewall-rules create allow-ssh-from-iap --network=$NET --direction=INGRESS --action=ALLOW \
  --rules=tcp:22 --source-ranges=35.235.240.0/20 --description="SSH only through the IAP tunnel"
gcloud compute firewall-rules list --filter="network:$NET" --format='table(name,sourceRanges.list(),allowed[].map().firewall_rule().list(),disabled)'
```

Você verá a regra que abre a 22 para todos (`default-allow-ssh`, `0.0.0.0/0`) ao lado da nova. Deixe como está por enquanto: é o caminho antigo.

## 6. A sua própria entrada, pelo túnel

Para que fechar a porta 22 nunca deixe você de fora (o endereço da sua casa pode mudar):

```
gcloud compute ssh $VM --zone=$ZONE --tunnel-through-iap --command='echo ok from the tunnel'
```

Se disser permissão negada, dê a si mesma o mesmo papel: `gcloud projects add-iam-policy-binding $PROJECT --member="user:<sua conta google>" --role=roles/iap.tunnelResourceAccessor`. O último recurso, se um dia ficar trancada para fora, não precisa da porta 22: no Cloud Shell, `gcloud compute firewall-rules update default-allow-ssh --no-disabled` abre o caminho antigo de novo (é uma mudança no firewall, não uma conexão com a VM).

## 7. Variáveis do GitHub

No repositório: **Settings → Secrets and variables → Actions → Variables → New repository variable** (não são segredos, são endereços). Use a saída do passo 1 para o provedor:

| Nome | Valor |
|------|-------|
| `GCP_PROJECT` | `howler-23112026` |
| `GCP_ZONE` | `us-central1-c` |
| `GCP_INSTANCE` | `instance-20261123-233817` |
| `GCP_DEPLOY_SERVICE_ACCOUNT` | `howler-deployer@howler-23112026.iam.gserviceaccount.com` |
| `GCP_WORKLOAD_IDENTITY_PROVIDER` | `projects/<NUMBER>/locations/global/workloadIdentityPools/github/providers/howler` |

`PRODUCTION_SSH_KEY`, `PRODUCTION_SSH_KNOWN_HOSTS`, `PRODUCTION_SSH_USER` e `PRODUCTION_SSH_HOST` ficam como estão: a chave e a chave de host fixada são as mesmas nos dois caminhos, e `PRODUCTION_SSH_HOST` só é usada pelo `direct`.

## 8. Teste 1: a checagem de SSH por IAP (não muda nada na VM)

**Actions → SSH check → Run workflow** na `main`, `ssh_path` = `iap`, e aprove o ambiente `production`. Ele entra, imprime o usuário, o host e a tag em execução, e falha a menos que o endereço que a VM viu esteja dentro de `35.235.240.0/20`. O sucesso aparece como `the VM saw 35.235.x.x: the connection came through the IAP tunnel`.

Se falhar, a mensagem diz onde:

| Mensagem | Causa |
|----------|-------|
| `Unable to acquire impersonated credentials` ou `failed to generate Google Cloud federated token` | Passo 4: a condição, o nome do pool, ou o valor do provedor no passo 7 |
| `not authorized` ou `PERMISSION_DENIED ... iap.tunnelInstances.accessViaIAP` | Passo 3: o papel na conta de serviço |
| `... compute.instances.get` | dê `roles/compute.viewer` à conta de serviço (mesmo comando do passo 3) |
| `Connection timed out` ou `failed to connect to backend` | Passo 5: a regra de firewall, ou a VM está desligada |
| `Host key verification failed` | a chave de host fixada não é a da VM (mudou, ou o segredo está errado) |

## 9. Teste 2: um deploy por IAP, da versão que já está no ar

**Actions → Deploy production → Run workflow** na `main`, `ssh_path` = `iap`, e em `tag` os 12 caracteres impressos como `running_tag` no teste 1 (ou `cat /opt/howler/.current_tag` na VM). Isso refaz o deploy das imagens que já rodam, então nada muda para quem visita, e exercita o caminho inteiro: cópia, dump, login no registro, deploy, health check, smoke test e o rollback automático se o smoke falhar. O resumo diz o caminho usado.

## 10. Fechar a porta 22 para o mundo (só com o aval da dona, e só depois dos testes 1 e 2 passarem)

Desabilite, não apague, para que voltar seja um comando:

```
gcloud compute firewall-rules list --filter="allowed[].ports:22 AND sourceRanges:0.0.0.0/0" --format='value(name)'
gcloud compute firewall-rules update default-allow-ssh --disabled        # o(s) nome(s) listado(s) acima
```

Depois prove os dois lados:

1. **Do seu computador o caminho aberto está fechado:** `ssh -o ConnectTimeout=8 deploy@<endereço da VM>` dá timeout.
2. **O túnel continua funcionando:** rode a checagem de SSH e o deploy por `iap` de novo; passam. E `gcloud compute ssh $VM --zone=$ZONE --tunnel-through-iap` ainda entra.

Para voltar atrás: `gcloud compute firewall-rules update default-allow-ssh --no-disabled`. Depois de uma semana sem problema, apague a regra. Uma pull request pequena em seguida torna `iap` o padrão dos dois workflows e remove o caminho `direct` e a `PRODUCTION_SSH_HOST`.

## Bom saber

- Um deploy por IAP abre algumas conexões SSH, e cada uma inicia o `gcloud`; a config compartilha uma conexão por execução (`ControlMaster`), então o tempo extra é de alguns segundos.
- O túnel IAP não precisa de nada na VM: ele chega à porta 22 vindo de `35.235.240.0/20`, e por isso essa faixa é a única que a regra permite.
- Nada aqui guarda uma chave do Google em lugar nenhum. Se as variáveis do repositório vazassem, elas só têm nomes; o token que cada execução recebe dura pouco e está preso ao repositório e ao ambiente `production`.
