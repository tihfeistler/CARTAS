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

## Antes de colocar num servidor público

- Use HTTPS (o cookie fica `Secure` sozinho).
- Se o servidor ficar atrás de um proxy (Cloudflare ou nginx), o endereço do jogador vem em outro cabeçalho. Ajuste `seg_ip()` em `lib/seguranca.php`, e a checagem de "localhost" do `instalar.php`, para não tratar todo mundo como local.
- Troque a senha do MySQL (no XAMPP o padrão é root sem senha) e coloque-a em `config.local.php`.
- Confira se o Apache lê o `.htaccess` (`AllowOverride All`). Se for nginx, bloqueie as mesmas pastas na configuração.
