# ADR-010: Sem cópia do backup fora da VM (por enquanto)

[English](../../decisions/ADR-010-offsite-backup.md) · [Português](ADR-010-offsite-backup.md)

Status: aceito (2026-12-25)
Data: 2026-12-25

## Contexto

O `deploy/backup.sh` grava um dump diário na VM e guarda 7 deles (seção 8 do guia de deploy). Se a VM ou o disco se perder, os dumps vão junto. A pergunta da issue de endurecimento (#50) é se vale copiá-los para um bucket fora da VM.

O que há no banco: howlers esperando para ser abertos (uma mensagem de até 140 caracteres, um nome, o hash do link, às vezes uma voz guardada) e contadores pequenos. Um howler vive 7 dias e é apagado ao ser aberto (ADR-003). Nada ali é conta, pagamento ou arquivo.

## Decisão

**Sem cópia externa.** Os dados têm vida curta de propósito, e uma cópia fora da VM iria contra as duas promessas do produto.

- **Perder a VM custa pouco, e o custo tem teto.** No máximo os howlers ainda não abertos (7 dias, no máximo) e os contadores diários. A aplicação em si é refeita a partir das imagens e do arquivo compose, com banco vazio, pelo mesmo workflow de deploy. Quem perder um howler pode mandar de novo.
- **Uma cópia enfraqueceria o "apagado ao ser aberto".** Um dump guarda as mensagens dos howlers que ainda estavam lacrados quando ele foi feito. Na VM isso já vale por até 7 dias; num bucket seria um segundo lugar, sob outra conta e outras credenciais, com retenção própria para acertar e uma forma própria de vazar. A mensagem é a coisa mais pessoal que o produto toca.
- **Acrescenta coisas para operar por um problema barato.** Um bucket, uma conta de serviço, uma chave (ou federação) para o cron, uma regra de ciclo de vida que nunca pode passar da retenção dos dumps, e um caminho de restore testado a partir dali. Tudo isso por uma perda barata.
- **O restore a partir do dump local é testado** (`scripts/restore-drill.sh`), e é isso que protege da falha que de fato acontece: uma migração ruim ou um engano. Perder o disco é a mais rara.

## Consequências

- Se o disco da VM se perder, os howlers não abertos vão com ele. Isso está escrito no guia de deploy para ninguém descobrir no meio de um incidente.
- O guia diz o que fazer se a decisão mudar: um bucket no mesmo projeto, regra de ciclo de vida de 7 dias ou menos, envio com uma conta de serviço que só escreve, e o exercício de restore rodado contra a cópia.

## Quando rever

- O produto passa a guardar algo que vale mais que uma semana (contas, pagamentos, histórico).
- Uma perda do disco da VM acontece de verdade, ou o tempo de vida dos howlers aumenta.
- A escala for tal que "mandar de novo" deixe de ser aceitável para quem foi afetado.
