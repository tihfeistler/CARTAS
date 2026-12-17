# Segurança do jogo

O que já protege o jogo (revisão de 09/12/2026):

- **O servidor decide tudo.** Moedas, cartas, pacotes, vitórias, pontos e prêmios são calculados no PHP. O navegador só pede ("jogar Força", "abrir pacote") e o servidor confere se pode. A carta do rival não vai para o navegador antes da hora.
- **Gastos e prêmios sem duplicar.** Compras e resgates travam a linha do jogador no banco (`FOR UPDATE`) ou só valem uma vez (`INSERT IGNORE`, `resgatada = 1`), então clicar duas vezes rápido não paga dobrado.
- **Banco de dados.** Todas as consultas com dados do jogador usam parâmetros (`?`), o que impede injeção de SQL. Os erros do banco não aparecem para o jogador.
- **Ações só por POST com o cabeçalho `X-Cartas`.** Um link ou um formulário de outro site não consegue gastar moedas nem vender cartas pela conta de quem está logado (CSRF). Cada `api/*.php` lista as ações que só leem e podem vir por GET.
- **Senhas.** São guardadas com `password_hash` (bcrypt). Depois de 5 senhas erradas em 15 minutos, a conta fica bloqueada por 15 minutos. Depois de 20 erros, o endereço inteiro também fica. Login certo zera os erros. Os números ficam em `config.php`, em `seguranca`.
- **Contas em massa.** No máximo 3 contas novas por endereço por hora, para evitar contas falsas criadas para juntar prêmios. O próprio computador (localhost) não tem esse limite.
- **Sessão.** O cookie é `HttpOnly` e `SameSite=Lax`, e passa a ser `Secure` quando o site usa HTTPS. O modo estrito não aceita um id de sessão inventado, e o id muda no login.
- **Páginas e arquivos.** As respostas não podem ser abertas dentro de outro site (`X-Frame-Options`). O `.htaccess` bloqueia `tests/`, `scripts/`, `sql/`, `docs/`, `data/fonte/`, `.git` e cópias de configuração. Os testes só rodam pela linha de comando.
- **Ferramentas.** `instalar.php` só roda no próprio computador. `imagens.html` e `prompts.html` (api/imagens.php) só abrem para o administrador logado e ficam linkadas no painel Admin.
- **Textos na tela.** Nomes e textos passam por `esc()` antes de ir para o HTML. O nome de jogador aceita só letras, números, espaço, ponto, hífen e _.
- **Segredos.** O token do Mercado Pago fica só em `config.local.php`, fora do git.


O que entrou na preparação para o servidor público (10/12/2026):

- **Limite de pedidos.** Cada conta pode fazer até 120 pedidos à API a cada 10 segundos, e cada endereço até 300. O jogo normal fica bem abaixo disso (a partida consulta 1 vez por segundo). Um robô clicando sem parar recebe "espere alguns segundos" (429). No próprio computador (localhost) não há limite. Números em `config.php`, em `seguranca`.
- **Desistir não paga.** Antes, quem desistia ganhava o prêmio de derrota (5 a 25 moedas). Dava para abrir uma partida e desistir na hora, sem parar, para juntar moedas e avançar missões. Agora quem desiste ou abandona não ganha moedas, XP, Passe nem missões (config `antitrapaca.desistencia_paga`).
- **Uma partida por vez de verdade.** Dois cliques no mesmo instante (ou duas abas) abriam duas partidas. Agora o pedido de partida nova trava o jogador até terminar, e quem já está numa partida não é pareado no Online.
- **Contas do mesmo dono.** O jogo guarda de quais endereços cada conta jogou (`usuario_ips`). Contas que usaram a mesma conexão nos últimos 30 dias não compram uma da outra no Mercado e não trocam entre si (no Online podem se enfrentar desde 17/12). Isso evita criar contas falsas para passar moedas e cartas para a principal. A tentativa fica anotada no Admin, na aba "💳 Passe e compras", em "🛡️ Proteção contra trapaça". Atenção: duas pessoas da mesma casa também ficam impedidas de negociar entre si. Para desligar, use `'antitrapaca' => ['dias_ligadas' => 0]` no `config.local.php`.
- **Mercado a partir do nível 3.** Conta recém-criada não anuncia, não compra e não troca (config `antitrapaca.nivel_mercado`).
- **Mesmo rival no dia.** No Online, a partir da 6ª partida no mesmo dia contra a mesma pessoa, a partida não vale moedas, pontos, XP nem missões (config `antitrapaca.mesmo_rival_dia`). O mata-mata do campeonato semanal não entra nessa conta.
- **Estornos do Mercado Pago.** Um pagamento aprovado pode ser devolvido depois (reembolso ou contestação no cartão). O botão "↩️ Conferir estornos" no Admin e o backup diário perguntam ao Mercado Pago: a compra estornada vira "Estornado", o jogador perde as moedas do pacote (até zerar) ou o Passe premium, e fica anotado.
- **Muita gente ao mesmo tempo.** Com dezenas de jogadores abrindo pacotes juntos, o MySQL às vezes desfazia uma compra para destravar outra (deadlock) e o jogador via "Erro no banco de dados". Agora o jogo tenta de novo sozinho (até 4 vezes).
- **Proxy.** O cabeçalho `X-Forwarded-For` só é aceito vindo de um proxy listado em `seguranca.proxies`. Um pedido que passou por proxy nunca conta como "localhost" (nem no `instalar.php`).

O que entrou depois da análise de 17/12/2026 (decisões do Tiago):

- **Sala (partida com amigo).** Não vale moedas, pontos, XP, missões, eventos nem conquistas. Só o campeonato do painel conta Sala, porque é onde os inscritos se enfrentam.
- **Campeonato.** A mesma dupla só soma pontos em 5 partidas por dia, com Online e Sala juntos (config `antitrapaca.mesmo_rival_dia`).
- **Desistência e mesma conexão no Online.** Quem ficou na partida não é punido: a vitória conta normal, mesmo que o rival desista logo, e contas da mesma conexão podem cair juntas no pareamento. O limite de 5 partidas por dia contra o mesmo rival continua valendo para todos.
- **Tempo por jogada no Online (25 s, config `seg_por_jogada`; par ou ímpar 15 s).** Quando o tempo acaba, o jogo escolhe o PIOR atributo da carta de quem sumiu, que quase sempre perde a rodada. Três jogadas seguidas perdidas por tempo dão derrota por abandono. Quem ficou espera no máximo uns 75 s.
- **Testes isolados.** Os testes só rodam no banco `cartas_teste` (`php tests/rodar.php`).

## Backup

- `php scripts/backup.php` grava `backups/cartas-AAAA-MM-DD-HHMM.sql.gz` com o banco inteiro e guarda os 14 mais novos (config `backup`). Dá para rodar com gente jogando: o backup tira uma "foto" do banco num instante só. Com `--imagens`, também guarda a pasta `img/` (imagens das cartas, avatares e fundos) num `.zip`.
- No XAMPP, `scripts\backup.bat` faz isso com um clique. Para rodar todo dia sozinho, abra o Agendador de Tarefas do Windows, crie uma tarefa básica diária e escolha o `backup.bat` (o MySQL precisa estar ligado na hora).
- No servidor Linux, use o cron: `30 4 * * * php /caminho/do/jogo/scripts/backup.php --imagens`.
- Para voltar um backup: `php scripts/restaurar.php backups/cartas-....sql.gz`. Ele confere se o arquivo está inteiro, pede para digitar SIM e faz um backup do estado atual antes de trocar.
- A pasta `backups/` fica fora do git e é bloqueada para o navegador. Guarde também uma cópia FORA do servidor (Google Drive, HD externo): se o disco do servidor quebrar, o backup vai junto.

## Teste com várias contas

`tests/carga_test.php` cria 24 contas (ou o número que você passar) e faz tudo ao mesmo tempo: 12 cliques em pacote com moedas para 3, 8 cliques no prêmio de login, todos tentando comprar o mesmo anúncio enquanto o dono cancela, aceitar e cancelar uma troca juntos, partidas contra o computador e Online simultâneas com um backup rodando, contas da mesma conexão, mesmo rival, pagamento conferido 10 vezes e estorno. Confere que nada paga duas vezes, que nenhuma carta ou moeda aparece ou some, e que o servidor não dá erro.

```
php tests/rodar.php carga        # no banco de teste (cartas_teste), com um servidor de teste próprio
```

Os testes nunca rodam no banco do jogo: `tests/guarda.php` recusa se o banco não terminar em `_teste` ou se o servidor
não for o de teste (ele responde com o cabeçalho `X-Cartas-Teste`). Nunca rode testes no servidor público.

## Antes de colocar num servidor público

- Use HTTPS (o cookie fica `Secure` sozinho).
- Se o servidor ficar atrás de um proxy (Cloudflare ou nginx), ponha o endereço do proxy em `'seguranca' => ['proxies' => ['127.0.0.1']]` no `config.local.php`. Sem isso, todos os jogadores parecem o mesmo endereço: o limite de pedidos e a regra de "contas do mesmo dono" passariam a valer para todo mundo junto.
- Ligue o backup diário (acima) e guarde cópias fora do servidor.
- No `php.ini` do servidor: `display_errors = Off` e `expose_php = Off`.
- Troque a senha do MySQL (no XAMPP o padrão é root sem senha) e coloque-a em `config.local.php`.
- Confira se o Apache lê o `.htaccess` (`AllowOverride All`). Se for nginx, bloqueie as mesmas pastas na configuração.
