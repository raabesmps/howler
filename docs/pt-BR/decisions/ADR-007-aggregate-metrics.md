# ADR-007: Métricas agregadas, sem rastrear ninguém

[English](../../decisions/ADR-007-aggregate-metrics.md) · [Português](ADR-007-aggregate-metrics.md)

Status: aceito (2026-12-21)
Data: 2026-12-21

## Contexto

O ADR-006 colocou o Google Tag Manager só na tela de escrever, por um bom motivo: as telas de compartilhar, abrir e final carregam um token de link ou um recado. O resultado é que ninguém sabe quantos howlers são criados, quantos são abertos, quantos expiram sem abrir, com que frequência a voz do servidor cai para a do navegador, nem quanto custa uma voz. Crescimento e orçamento de voz viram chute.

A promessa do produto é que o recado desaparece e nada identifica uma pessoa. Um sistema de medição não pode enfraquecer isso.

## Decisão

- **Contadores diários agregados no PostgreSQL**, incrementados pelo servidor no momento de cada evento. Uma tabela, `daily_metrics(day, metric, value)`, chave primária `(day, metric)`. **Nenhuma linha por howler**: sem token, IP, recado, nome, horário mais fino que o dia, nem identificador de visitante. Dessa tabela ninguém reconstrói um howler individual, e um teste fixa as colunas.
- **Os contadores:**

  | métrica | quando |
  |---------|--------|
  | `created` | um howler é criado |
  | `opened` | um howler é aberto (uma vez, só para a requisição que levou o conteúdo) |
  | `expired` | a limpeza de hora em hora expira um howler lacrado |
  | `reported` | um howler é denunciado |
  | `voice_generated` | a voz do servidor foi feita e guardada |
  | `voice_fallback` | um howler nasceu sem voz do servidor, por qualquer motivo (sem chave, teto diário, falha): o navegador lê |
  | `voice_failed` | a voz foi tentada e não funcionou (um subconjunto de `voice_fallback`) |
  | `tokens_in`, `tokens_out` | somas dos tokens das chamadas de voz que funcionaram |
  | `voice_latency_ms` | soma dos milissegundos dessas chamadas |

- **Cada incremento é um upsert atômico** (`INSERT ... ON CONFLICT DO UPDATE SET value = value + n`), vários contadores do mesmo evento numa única instrução. Requisições simultâneas nunca perdem contagem (um teste de concorrência com processos reais prova).
- **Medir nunca quebra o produto**: uma falha ao registrar é logada só pelo tipo e engolida.
- **A leitura é um comando**, `php artisan howler:stats --days=30`, rodado no servidor por SSH: uma tabela por dia, os totais e as taxas derivadas (abertos, expirados, denunciados e fallback sobre criados; falhas sobre tentativas; custo e latência médios da voz). O custo é uma estimativa a partir dos contadores de tokens e dos preços em `config/howler.php` (confira na página da OpenAI).
- **A limpeza e a retenção nunca tocam nos contadores.** Os registros de howlers queimados somem em 30 dias; o histórico do produto não.
- **Nada sai do servidor**, então o aviso de cookies não muda.

## O que deliberadamente não é medido

- Quem: nenhum visitante, aparelho, IP, navegador, origem, país ou sessão. Uma contagem de "pessoas únicas" não existe e não vai existir.
- O quê: nenhum recado, nome, tamanho do recado, idioma ou hora de um evento individual.
- O caminho de um howler: seus eventos de criado, aberto e expirado não se ligam entre si. Por isso as taxas numa janela são aproximadas, e isso é aceito.
- Nada do navegador (compartilhou, copiou, ouviu o exemplo, respondeu gritando): exigiria um evento no frontend, que o ADR-006 limita à tela de escrever. Se um dia for preciso, será outra decisão.

## Alternativas consideradas

- **Uma linha de evento por howler (horários, mudanças de estado):** fácil de consultar, mas é a tabela que reconstrói a vida de um howler e convida a mais colunas. Rejeitada.
- **Analytics em todas as telas com o token tirado do endereço:** frágil, ver ADR-006.
- **Uma ferramenta de analytics própria:** mais um serviço numa VM pequena, e ela ainda veria as requisições. Rejeitada por ora.
- **Um painel:** fora do escopo; o comando basta para uma pessoa.

## Consequências

- O funil (criados, abertos, expirados) e a taxa de fallback e o custo da voz passam a ser medidos a partir do dia em que isto for ao ar, e só dali: não há histórico antes.
- Uma métrica nova é uma constante em `App\Services\Metrics`; nomes desconhecidos são recusados no código.
- Um dia é um dia UTC (o fuso da aplicação).
- **O custo médio é um termômetro, não uma fatura**, e tem dois vieses conhecidos. `tokens_out` mistura os tokens de texto de saída (US$ 10 por milhão) com os de áudio e precifica todos pela tarifa do áudio (US$ 64 por milhão), um leve exagero. E uma tentativa cobrada que falha depois da resposta (as palavras não bateram, o armazenamento falhou) não soma tokens, então a estimativa fica baixa quando as falhas sobem. A conta real é a da OpenAI. É também por isso que o teto diário de custo (#46) reserva tentativas antes da chamada e nunca usa essa média como limite.
