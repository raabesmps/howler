# ADR-011: SSH para a VM pelo túnel IAP do Google

[English](../../decisions/ADR-011-ssh-over-iap.md) · [Português](ADR-011-ssh-over-iap.md)

Status: aceito (2026-12-25), em implantação: o caminho antigo fica até o novo se provar
Data: 2026-12-25

## Contexto

O workflow de deploy chega na VM por SSH a partir de runners hospedados pelo GitHub. A porta 22 está aberta para o mundo, protegida só por chaves. O objetivo da issue de operação (#49) era "o SSH responde só do endereço da dona e o deploy continua funcionando", e as duas coisas não valem juntas: os endereços dos runners são muitos e mudam, então liberar só o endereço da dona para o deploy.

## Decisão

Chegar na porta 22 pelo **encaminhamento TCP do Identity-Aware Proxy (IAP)**, e liberar a porta 22 no firewall **só para a faixa do IAP do Google** (`35.235.240.0/20`).

- **O runner entra no Google Cloud com Workload Identity Federation**: o GitHub emite um token OIDC de curta duração para a execução, e o Google o troca pela identidade de uma conta de serviço. Nenhuma chave dessa conta existe em lugar algum. O provedor aceita só tokens deste repositório (pelo id numérico) rodando no ambiente `production`, que espera a aprovação da dona e só roda a partir da `main`.
- **A conta de serviço tem um papel só**, `roles/iap.tunnelResourceAccessor`, que a deixa abrir um túnel e nada além.
- **O login não muda**: o mesmo usuário `deploy`, a mesma chave de deploy, a mesma chave de host fixada. O IAP é só o caminho. Os workflows usam uma config de ssh (`howler-prod`) escrita por `deploy/ssh-config.sh`, com `gcloud compute start-iap-tunnel` como `ProxyCommand`.
- **A dona chega na VM do mesmo jeito** (`gcloud compute ssh --tunnel-through-iap`), então trocar o endereço de casa nunca a deixa trancada para fora.
- **A implantação é aditiva.** Os workflows ganham uma entrada `ssh_path` (`direct` por padrão, `iap`), um workflow só de leitura (`ssh-check`) prova o túnel sem fazer deploy, um deploy da versão que já está no ar prova o caminho inteiro, e só então a regra aberta ao mundo é **desabilitada** (não apagada). Uma pull request pequena depois torna `iap` o padrão e remove o `direct`.

### `start-iap-tunnel` como comando de proxy, e não `gcloud compute ssh`

O `gcloud compute ssh --tunnel-through-iap` usa o mesmo túnel, mas também gerencia o login: coloca uma chave nos metadados do projeto ou usa OS Login, o que pede mais permissões à conta de serviço (editar metadados da instância ou do projeto, ou papéis de OS Login), cria um segundo tipo de credencial na VM e troca a chave de host fixada pelo tratamento de known-hosts do próprio Google. Usar só o túnel mantém o poder da conta no mínimo e a autenticação exatamente como é hoje e como o runbook descreve. O custo é uma linha de `ProxyCommand`. O `scp` funciona sem mudança.

## Alternativas consideradas

- **Liberar as faixas de endereço publicadas do GitHub.** Milhares de faixas que mudam; uma regra de firewall aceita um número limitado de faixas e a lista precisaria de um job para se manter em dia. E ainda liberaria qualquer runner do GitHub, de qualquer repositório. Descartada.
- **Um runner próprio** (na VM ou ao lado). Torna o SSH local, mas coloca uma máquina de vida longa que roda código de workflow ao lado da produção. Descartada.
- **Deixar a 22 aberta só com chaves.** É o que roda hoje; login por senha e login do root estão desligados. É aceitável e é o plano B, mas mantém a internet inteira batendo na porta e o log barulhento. Mantida só até o túnel se provar.
- **Uma VPN ou malha (Tailscale e afins).** Outro serviço em quem confiar, outra credencial na VM e no runner, por algo que o Google já oferece dentro do projeto.
- **Um deploy sem SSH** (a VM puxa por um sinal). Um redesenho maior do deploy; não vale a pena para isto.

## Consequências

- O caminho do deploy passa a depender de três serviços do Google (IAP, Security Token Service, IAM Credentials) além do GitHub. Se eles caírem, o deploy espera; o `direct` fica disponível até o firewall ser fechado, e reativar a regra antiga é uma mudança de firewall que não precisa de SSH.
- Um deploy abre suas conexões SSH pelo `gcloud`, alguns segundos mais lento no total.
- A checklist do que a dona configura no Google Cloud e no GitHub, com os testes e o caminho de volta, é [guides/SSH-IAP.md](../guides/SSH-IAP.md).

## Quando rever

- O Google muda a faixa do IAP ou o preço do túnel (hoje não há cobrança para este uso).
- O deploy passa para algo que não usa SSH.
