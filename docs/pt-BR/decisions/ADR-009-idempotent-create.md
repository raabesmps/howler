# ADR-009: Criação idempotente, e o que ela faz com o "só o hash é guardado"

[English](../../decisions/ADR-009-idempotent-create.md) · [Português](ADR-009-idempotent-create.md)

Status: aceito (2026-12-21)
Data: 2026-12-21

## Contexto

Criar um howler espera a voz (até duas chamadas de 30 segundos). Se a conexão cai, ou a pessoa toca de novo, o navegador repete a requisição. Hoje isso faz dois howlers e duas vozes pagas, e o primeiro link se perde, porque o token aparece uma vez e só o hash dele é guardado (ADR-003).

Uma nova tentativa não pode criar nem pagar duas vezes, e precisa devolver o mesmo link. Isso exige que o servidor lembre, por um tempo curto, a resposta que deu, e a resposta contém o token. Isso colide com a promessa de que o servidor guarda só o hash do token.

## Decisão

- **O cliente manda uma chave por tentativa de selar**, no cabeçalho `Idempotency-Key`: um UUID aleatório feito no navegador quando "Selar" é tocado. Uma nova tentativa da mesma ação (mesmo texto, mesmo nome) reusa a chave; uma edição começa uma tentativa nova com uma chave nova. Uma requisição sem o cabeçalho se comporta como antes.
- **O servidor lembra a resposta por 10 minutos**, numa tabela própria (`idempotency_keys`): um hash da chave, um hash do conteúdo (recado e nome), a resposta cifrada e a validade. Uma repetição dentro da janela devolve a mesma resposta (o mesmo token), sem howler novo, sem voz nova e sem cobrança nova.
- **A resposta é cifrada com uma chave derivada da própria chave de idempotência** (AES-256-GCM, chave via HKDF-SHA256 da chave crua). A chave crua vive só no navegador de quem enviou o howler; o servidor guarda só o hash dela. Então o banco, um backup ou um dump guarda um token que não se lê sem um segredo que o servidor não tem. "Só o hash é guardado" continua verdadeiro no sentido que importa: nada em repouso no servidor permite a ninguém abrir um howler. Enquanto atende uma requisição o servidor naturalmente vê a chave e o token, como já vê ao criar um howler.
- **A tabela não tem ligação com o howler** (nem id, nem chave estrangeira), então nada da chave fica junto de um howler, e o registro de um howler queimado não diz nada sobre a chave dele.
- **Uma nova tentativa não gasta a cota de criação.** Os limites de criação (5 por minuto, 40 por dia por IP) contariam as perguntas "ainda está criando?" do navegador, e uma voz lenta as transformaria em 429 e num link perdido. Uma requisição cuja chave e conteúdo batem com uma tentativa que o servidor já contou (uma resposta guardada, ou uma reivindicação ainda em andamento) usa um limite próprio, mais generoso, por IP (`HOWLER_REPLAY_PER_MINUTE`, 120). Não há atalho: uma chave nova ou rotacionada, um conteúdo diferente, uma chave expirada e uma reivindicação morta (que criaria e pagaria de novo) contam todas como criações novas.
- **O hash do conteúdo é um HMAC**, com uma chave derivada da chave de idempotência, e não um SHA-256 simples: um recado curto e um nome poderiam ser confirmados contra um palpite (as sugestões são públicas) por quem tivesse um dump. O texto é normalizado (aparado, nome vazio é sem nome) antes do hash.
- **A mesma chave com conteúdo diferente é recusada com 409** (`idempotency_conflict`) e não cria nada.
- **Duas requisições simultâneas com a mesma chave criam um howler.** A primeira reivindica a chave com um insert; a outra vê a reivindicação e responde 409 `idempotency_in_progress` com `Retry-After`, e o navegador tenta de novo em instantes e recebe a resposta guardada. Uma reivindicação cuja requisição morreu (mais velha que dois minutos, mais do que uma criação pode levar) é assumida.
- **Uma criação que falha libera a reivindicação**, para a nova tentativa poder rodar.
- **As linhas são apagadas pela limpeza de hora em hora** depois de expiradas, e uma linha expirada nunca é usada (conta como ausente), então a chave morre em 10 minutos e a linha some dentro da hora.
- **As repetições são contadas** nas métricas agregadas (ADR-007) como `idempotent_replay`, e não contam como howlers criados.

## Alternativas consideradas

- **Guardar a resposta em claro por 10 minutos:** o mais simples, mas por 10 minutos quem lê o banco poderia abrir howlers, e um backup feito nessa janela guardaria tokens. Quebra a promessa. Rejeitada.
- **Não guardar o token; na repetição, devolver um link novo para o mesmo howler:** o token não se reconstrói a partir do hash, e um token novo exigiria reencriptar o howler, o que significa guardar algo que o destranca. Rejeitada.
- **Fazer o token derivável da chave de idempotência** (token = HMAC da chave): aí nenhuma resposta precisa ser guardada, mas o token seria função de um valor que viaja num cabeçalho e aparece em logs de proxies. Rejeitada: o segredo de um link não pode depender do valor de um cabeçalho.
- **Bloquear a segunda requisição até a primeira terminar:** prende um worker do PHP por até um minuto numa VM pequena. Rejeitada em favor do 409 e de uma nova tentativa.
- **Deixar as novas tentativas contarem nos limites de criação:** o mais simples, e errado: achado na revisão, a sexta pergunta "ainda está criando?" no minuto virava 429. Rejeitada.
- **Confiar no botão desabilitado no navegador:** não cobre uma conexão que cai depois de o servidor criar o howler. Esse é o caso que importa.

## Consequências

- Durante 10 minutos o servidor guarda uma cópia cifrada da resposta; a chave para lê-la não está no servidor.
- O frontend precisa de mais um pedaço de estado (a chave da tentativa) e de uma pequena nova tentativa para a resposta "em andamento".
- Quem envia o mesmo texto duas vezes de propósito, na mesma tentativa de selar, recebe um howler. Editar o texto, ou sair e voltar, é uma tentativa nova.
- A janela é curta de propósito: longa o bastante para uma nova tentativa depois de uma conexão caída, curta o bastante para ser esquecida.
