# ADR-008: O teto diário de voz conta tentativas e as reserva antes

[English](../../decisions/ADR-008-voice-budget.md) · [Português](ADR-008-voice-budget.md)

Status: aceito (2026-12-21)
Data: 2026-12-21

## Contexto

Cada howler pode custar uma geração de voz, então o ADR-002 criou um teto diário para todo mundo (`HOWLER_VOICE_DAILY_LIMIT`) além dos limites por IP. A primeira versão contava os howlers que já tinham voz e depois gerava. Isso tem dois buracos, e os dois se abrem justamente quando o teto importa (um pico, um ataque):

1. **Uma corrida.** Criações simultâneas leem a mesma contagem, todas passam, e todas pagam.
2. **Uma chamada que custa e não conta.** Uma geração que foi cobrada e depois falhou (as palavras não bateram, o armazenamento falhou) não deixa voz para trás, então nunca foi contada.

## Decisão

- **Reservar uma tentativa antes de chamar o provedor**, com uma instrução só: `INSERT ... ON CONFLICT (day, metric) DO UPDATE SET value = value + 1 WHERE value < limit RETURNING value`. O PostgreSQL serializa as requisições simultâneas naquela linha, então no máximo `limit` delas ganham uma reserva, não importa quantas cheguem juntas. Sem linha de volta significa que o teto foi atingido.
- **Contar tentativas, não sucessos.** O contador é a linha `voice_attempts` de `daily_metrics` (ADR-007), então também aparece no `howler:stats`.
- **Devolver uma tentativa só quando nada pode ter sido cobrado**: todas as tentativas falharam antes de a conexão ser estabelecida (não resolveu o host, recusada, handshake TLS, timeout de conexão). Qualquer outra coisa continua contada: uma resposta de qualquer status, um timeout com a conexão já de pé, uma conexão derrubada, uma transcrição que não bateu, uma falha de armazenamento. O teto existe para proteger a conta, então na dúvida a tentativa fica.
- **O comportamento no teto não muda**: o howler é criado sem voz do servidor e o navegador lê. Criar nunca falha por causa do orçamento. Se o próprio orçamento não puder ser lido, a resposta também é "sem voz" (fecha para a conta, abre para o produto).
- **O custo médio do ADR-007 nunca é usado como limite.** É um termômetro com vieses conhecidos; o teto conta tentativas.

## Alternativas consideradas

- **Trava consultiva ou `SELECT ... FOR UPDATE` numa linha contadora:** também correto, mas um caminho mais longo e um segundo lugar que conhece as regras de contagem. Um upsert é mais simples.
- **Um contador em cache (Redis, `Cache::increment`):** uma peça nova numa VM de 1 GB, e não sobreviveria a um reinício.
- **Devolver toda tentativa que falhou:** uma falha depois da resposta foi cobrada. Rejeitada.
- **Uma fila para gerar a voz (um spike futuro):** muda a experiência (a voz chegaria depois da criação) e não é necessária para o teto valer.

## Consequências

- Um pico de `N` criações com limite `L` faz no máximo `L` chamadas ao provedor; as outras `N - L` nascem sem voz. Um teste com 10 processos reais e limite 3 fixa isso (e falha contra uma versão ingênua de ler e depois gravar).
- Algumas tentativas podem ser recusadas quando as falhas são frequentes, porque chamadas que falharam continuam contadas. É o objetivo.
- `voice_attempts` é uma contagem líquida: uma tentativa devolvida é subtraída.
- O teto é por dia UTC.
