# Changelog

[English](CHANGELOG.md) · [Português](CHANGELOG.pt-BR.md)

Todas as mudanças relevantes do Howler. O formato segue o [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/) e o projeto usa [Versionamento Semântico](https://semver.org/lang/pt-BR/). Cada versão também é uma tag e uma [release do GitHub](https://github.com/raabesmps/howler/releases). A história da primeira, com os seus limites conhecidos, está nas [notas da versão v1.0.0](docs/pt-BR/project/releases/v1.0.0.md).

## [Não lançado]

### Adicionado
- **Testes ponta a ponta no WebKit e no Firefox** ([#48](https://github.com/raabesmps/howler/issues/48)): além do Chromium, o subconjunto crítico (33 dos 62 testes: a jornada completa, o uso único, som e mudo, movimento reduzido, teclado e a auditoria de acessibilidade) passa a rodar no WebKit com tela de iPhone 15 e no Firefox, um job de CI por motor, lado a lado. Esses dois nunca repetem um teste, para que uma repetição não esconda uma diferença entre motores, e cada um guarda o próprio relatório como artefato quando falha.
- **Criação idempotente** ([#47](https://github.com/raabesmps/howler/issues/47), [ADR-009](docs/pt-BR/decisions/ADR-009-idempotent-create.md)): uma nova tentativa ou um segundo toque depois de uma conexão caída não faz mais um segundo howler e uma segunda voz paga, e o primeiro link não se perde mais. O navegador manda uma `Idempotency-Key` por tentativa de selar; por 10 minutos o servidor responde a uma repetição com o mesmo token. A resposta guardada é cifrada com uma chave derivada da chave de idempotência, que o servidor não guarda, então "só o hash do token é guardado" continua valendo em repouso. A mesma chave com outro recado é recusada (409), repetições simultâneas criam um howler só, e a limpeza de hora em hora apaga as chaves expiradas. Perguntar de novo sobre uma criação que ainda está sendo feita não gasta os limites de criação (ela tem o seu próprio, `HOWLER_REPLAY_PER_MINUTE`), então uma voz lenta nunca transforma as novas tentativas em 429; uma chave nova ou rotacionada continua contando.
- **Métricas agregadas, sem rastrear ninguém** ([#45](https://github.com/raabesmps/howler/issues/45), [ADR-007](docs/pt-BR/decisions/ADR-007-aggregate-metrics.md)): contadores diários no PostgreSQL para howlers criados, abertos, expirados e denunciados, e para a voz do servidor (gerada, fallback para a do navegador, falha, tokens e latência). Uma linha por dia e métrica, nunca uma por howler: sem token, endereço, recado nem nome, então ninguém reconstrói um howler individual a partir dela. Os incrementos são atômicos, a limpeza nunca os apaga, e `php artisan howler:stats --days=30` imprime a tabela e as taxas (abertura, expiração, fallback, custo médio da voz).
- **Recados prontos por ocasião** ([#44](https://github.com/raabesmps/howler/issues/44)): embaixo do papel, três sugestões (cobrar amigo, aniversário, bronca carinhosa, acorda pra vida, parabéns exagerado, hora do jantar; três diferentes a cada visita), nos dois idiomas. Tocar em uma preenche o recado, ainda editável, com o contador e o cursor acompanhando. Só são oferecidas enquanto o recado está vazio, então uma sugestão nunca substitui o que a pessoa escreveu.
- **"Ouvir um exemplo"** ([#42](https://github.com/raabesmps/howler/issues/42)): um botão na tela de escrever toca um howler de demonstração (recado fixo, uma voz feita uma vez e servida como arquivo estático) por cima da mesma tela, com o envelope falante, as palavras acendendo e a queima. Sem chamada à API, sem custo por visualização, funciona com o backend fora do ar; tem o aviso de som alto, o silenciar e o Esc, respeita movimento reduzido, e ao fechar a tela de escrever volta com o texto intacto. As duas vozes do exemplo (inglês e português) são refeitas com `scripts/make-example-voice.php`, com um novo nome de arquivo para que navegadores que guardaram os antigos não os mantenham. ([#43](https://github.com/raabesmps/howler/issues/43)): a tela final de um howler queimado convida a responder em vez de recomeçar. Abre a tela de escrever com um placeholder de resposta e o cursor já no campo do recado. Nada do howler que acabou de ser lido atravessa: nem token, nem nome, nada no endereço.
- **"Responder gritando"** ([#43](https://github.com/raabesmps/howler/issues/43)): a tela final de um howler queimado convida a responder em vez de recomeçar. Abre a tela de escrever com um placeholder de resposta e o cursor já no campo do recado. Nada do howler que acabou de ser lido atravessa: nem token, nem nome, nada no endereço.
- **Créditos:** "Feito por Raabe" com link para o LinkedIn dela, no rodapé de todas as telas.
- **Google Tag Manager, só na tela de escrever** ([ADR-006](docs/pt-BR/decisions/ADR-006-analytics.md)): nunca onde um token de link ou um recado poderia ser visto. Desligado a menos que o build tenha um id, e só depois que a pessoa aceita o novo aviso de cookies (LGPD): recusar e aceitar lado a lado, os detalhes do que é coletado e um link "Cookies" no rodapé para mudar a escolha.
- **Português e inglês.** A interface inteira vem nos dois idiomas. O idioma segue o navegador, um botão no canto superior direito troca, e a escolha fica salva no aparelho. O recado que a pessoa escreve nunca é traduzido.
- **Tema claro e escuro**, um segundo botão ao lado. O escuro é o padrão (o da marca); o grito e a queima ficam escuros em qualquer tema.
- **Testes de ponta a ponta** para os dois (39 no total), incluindo a auditoria de acessibilidade no tema claro e em português.

### Alterado
- **A tela de escrever** é um bilhete compacto com o botão logo abaixo, centralizado na tela, em vez de uma página para preencher. A letra diminui conforme o texto cresce, para sempre caber.
- **O envelope fala.** A aba é articulada como um lábio superior e o bolso da frente é a mandíbula: abrem e fecham cerca de cinco vezes por segundo enquanto a voz está alta, mais largo quando mais alta, e fecham nas pausas. A carta fica em pé acima do envelope, onde dá para ler, e permanece ali até a queima começar.
- **A tela de compartilhar** tem botões menores, lado a lado, com ícones, e um "Copiado" verde.
- **O grito e a queima** são um palco escuro que cobre a janela inteira, o que remove a borda visível da coluna da página atrás deles.
- **Um link mais curto.** O token do link de um howler agora tem 22 caracteres (128 bits, tão forte quanto um UUID) em vez de 43. Os links feitos antes continuam funcionando. Veja a atualização no [ADR-003](docs/pt-BR/decisions/ADR-003-data-model-and-retention.md).

### Corrigido
- **Um relógio de áudio parado não prende mais a tela** ([#48](https://github.com/raabesmps/howler/issues/48)). As palavras seguem o relógio do áudio, e quando ele para (um celular que deixou o áudio suspenso, uma máquina sem placa de som) o exemplo, e o grito de um howler de verdade, nunca terminavam, com o howler já gasto. O relógio de parede, um pouco atrasado, agora é um piso: enquanto o áudio anda nada muda, e quando ele trava o fim ainda chega. Achado porque o Firefox na CI, que não tem placa de som, nunca terminava o exemplo.
- **O envelope fechado não passa mais por baixo das palavras em tela baixa** ([#48](https://github.com/raabesmps/howler/issues/48)). Na altura de um iPhone com as barras do navegador, o envelope era desenhado por cima de "Toque no selo.", deixando texto laranja sobre envelope vermelho (contraste 1,9:1, o mínimo é 3:1); o teste no WebKit achou. Agora o envelope ocupa só o espaço que o texto deixa, e uma tela bem pequena rola em vez de cortar o rodapé.
- **O teto diário de voz aguenta um pico** ([#46](https://github.com/raabesmps/howler/issues/46), [ADR-008](docs/pt-BR/decisions/ADR-008-voice-budget.md)). Ele contava as vozes já feitas e depois gerava, então criações simultâneas liam o mesmo número e todas pagavam, e uma chamada que foi cobrada e depois falhou nunca era contada. Agora cada chamada ao provedor (uma nova tentativa inclusive) reserva a sua parte com uma instrução atômica antes de ser enviada, e só a devolve quando a conexão nem chegou a ser estabelecida. No teto o howler continua sendo criado sem voz do servidor, como antes. As tentativas aparecem no `howler:stats`.

Próximo: refinar o layout.

## [1.0.0] - 2026-11-24

A primeira versão: o produto inteiro, no ar em <https://howler.aquifunciona.dev.br>.

### Adicionado
- **O produto.** Escreva um recado de até 140 caracteres (e um nome opcional) e receba um link de uso único. Quem recebe vê um envelope fechado que ronca, rasga e grita o recado numa voz fixa de mãe histérica, tremendo com o volume do áudio, depois fecha, queima do centro para fora e vira pó. O link funciona uma vez (checkpoints CP0 a CP5, tags `cp0` a `cp5`).
- **A voz.** Feita no servidor quando o howler é criado, com uma versão fixada do `gpt-audio` e a voz Coral; a transcrição precisa bater com o texto palavra por palavra (uma nova tentativa), senão a voz do próprio navegador lê. Entregue junto com a única abertura e apagada logo depois. Limpa e nivelada no aparelho (sem eco, sem chiado). Um controle de mudo antes e durante o grito, lembrado entre visitas ([ADR-002](docs/pt-BR/decisions/ADR-002-voice-approach.md), CP4, CP8, CP9).
- **A API.** `POST /api/howlers`, `GET /api/howlers/{token}` (só o estado), `POST /api/howlers/{token}/open` (uma vez, dentro de uma transação com `SELECT … FOR UPDATE`, `410 Gone` depois) e `POST /api/howlers/{token}/report`. Limites de pedidos por IP e um orçamento diário de vozes do servidor. Contrato OpenAPI 3.1 em [docs/api](docs/api/openapi.yaml) (CP7).
- **Privacidade por construção.** Os tokens são guardados só como hashes SHA-256; abrir ou expirar apaga o recado; restrições `CHECK` do banco proíbem conteúdo num howler queimado ou expirado; uma limpeza de hora em hora remove as marcas de túmulo depois de 30 dias; nenhum IP ou aparelho é guardado ([ADR-003](docs/pt-BR/decisions/ADR-003-data-model-and-retention.md), CP6).
- **Monitoramento de erros** com Sentry, desligado a menos que haja um DSN, com um filtro para que tokens, recados, IPs, cabeçalhos e breadcrumbs nunca saiam ([ADR-005](docs/pt-BR/decisions/ADR-005-error-monitoring.md), CP10).
- **Testes e acessibilidade.** PHPUnit no PostgreSQL (inclusive um teste de concorrência com 12 processos), Vitest, Playwright de ponta a ponta com tela de celular, verificações do axe em todas as telas, caminhos só com teclado e com movimento reduzido, um aviso de som alto (CP9).
- **Desempenho.** A queima em canvas observa o próprio tempo de quadro e desce por quatro níveis de qualidade em celulares lentos (CP9).
- **Entrega.** Imagens de produção (Laravel em PHP-FPM, Caddy com HTTPS automático), Docker Compose, um deploy numa VM do Google Cloud, um workflow de deploy manual que exige aprovação, um dump do banco antes de cada deploy, rollback automático quando a versão nova não fica saudável ou o teste de fumaça falha, um backup diário e um runbook ([ADR-004](docs/pt-BR/decisions/ADR-004-hosting.md), CP10 e CP11).
- **Teste de fumaça pós-deploy** (`deploy/smoke.sh`): a vida inteira de um howler contra o site de verdade, inclusive uma expiração e a limpeza (CP11).
- **Documentação** em inglês com um gêmeo em português de cada documento, um índice, um verificador de links e gêmeos que roda na CI e um README com a arquitetura e as notas de engenharia.
- **Licença:** MIT.

### Alterado
- Os buscadores podem indexar a página inicial (`robots.txt`, sem `noindex`). Um link de howler não pode ser indexado: o token fica depois do `#`, que os robôs nunca pedem (CP11).
- A produção roda na VM que serviu o primeiro deploy, no mesmo domínio. Não há staging online ([ADR-004](docs/pt-BR/decisions/ADR-004-hosting.md), CP11).

### Segurança
- Toda resposta da API leva `nosniff`, `no-referrer`, uma Content-Security-Policy restritiva e política de recurso `same-origin`; a página recebe HSTS, uma Content-Security-Policy e proteções contra frames do Caddy; corpos de pedido acima de 8 KB são recusados na borda; o CORS vem fechado.
- Os segredos vivem só no arquivo de ambiente do servidor e nos secrets do GitHub, nunca no repositório nem numa imagem. O deploy fixa a chave SSH do servidor.

### Limites conhecidos
Veja as [notas da versão](docs/pt-BR/project/releases/v1.0.0.md): a VM de produção é pequena, o Sentry ainda não está ligado, o SSH está aberto para a internet e só o Chromium é testado.

[Não lançado]: https://github.com/raabesmps/howler/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/raabesmps/howler/releases/tag/v1.0.0
