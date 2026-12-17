# Shonen Duel

Jogo de cartas para navegador: cada jogador vira a carta de cima do seu monte, quem tem a vez escolhe um atributo e o maior valor leva as duas cartas. Junto vem a coleção: pacotes, raridades, repetidas e montagem de deck. Tema atual: **personagens de anime** (só nomes; arte gerada pelo próprio jogo, sem imagens oficiais).

- Contra o computador (fácil, normal, difícil), valendo moedas
- Online contra outro jogador (fila por pontos, ranking)
- Sala com código para jogar com um amigo (sem prêmio)
- Coleção com 678 cartas de 68 animes (588 personagens + 90 versões, como Goku Super Saiyajin 2 ou Sasuke Mangekyou), em 8 grupos (A a H) e 5 raridades; loja com 3 pacotes
- As cartas saem de `data/fonte/personagens.txt`: edite lá e rode `python3 scripts/gerar_cartas.py` (gera `data/cartas.json`), depois `instalar.php`
- Elementos (Fogo → Vento → Terra → Raio → Água → Fogo): quem tem vantagem ganha +10% no atributo
- Cada personagem tem o próprio golpe (Kamehameha, Rasengan, Sharingan, Infinito...), usado uma vez por partida gastando energia (+1 por rodada, máximo 5)

Stack: PHP 8 + MySQL/MariaDB, HTML/CSS/JS puro (sem etapa de build).

## Rodar no XAMPP

1. Copie (ou clone) esta pasta para `C:\xampp\htdocs\cartas`.
2. No painel do XAMPP, ligue **Apache** e **MySQL**.
3. Abra `http://localhost/cartas/instalar.php` uma vez. Ele cria o banco `cartas`, as tabelas e carrega as cartas.
4. Abra `http://localhost/cartas/` e crie uma conta. Você ganha 500 moedas e 15 cartas.

Para testar o online sozinho, abra uma janela normal e uma anônima com contas diferentes.

Se o seu MySQL tiver senha ou outro usuário, crie `config.local.php`:

```php
<?php
return ['db_usuario' => 'root', 'db_senha' => 'minhasenha'];
```

Qualquer chave de `config.php` pode ser trocada ali (prêmios, tamanho do deck, tempo por jogada...).

## Imagens dos personagens

As imagens ficam só no seu computador (não vão para o GitHub). A antiga busca na wiki (imagens.html) saiu em 09/12;
as imagens que ela já baixou continuam valendo.

- Ponha arquivos em `img/cartas/<id da carta>.png` (ou .jpg/.webp). Arquivo tem prioridade sobre o endereço.
- **Imagens por IA**: abra `http://localhost/cartas/prompts.html`. Cada carta tem um prompt pronto (inglês) para colar no Gemini,
  com enquadramento, pose, cenário e luz variados. Copie a imagem gerada e aperte Ctrl+V na página: ela é recortada em 680x800,
  salva em `img/cartas/<id>.webp` e marcada em `img/cartas/ia.json` .
  Os prompts vêm de `data/fonte/prompts.txt` (descrição de cada carta com série/arco, idade e roupa; cenários por anime e por arco; cartas a pular):
  depois de mudar, rode `python3 scripts/gerar_prompts.py` para gerar `data/prompts.json`.

Carta sem imagem usa a arte gerada (cores, emblema e iniciais).

## Mudar as cartas

As cartas, atributos e pacotes ficam em `data/cartas.json`. Depois de editar, abra `instalar.php` de novo: ele atualiza o catálogo sem apagar contas nem coleções.

## Testes

Os testes criam contas, apagam o campeonato da semana e mexem direto no banco. Por isso eles **só rodam num banco de teste**
(`cartas_teste`), nunca no do jogo: a trava fica em `tests/guarda.php`.

```
php tests/rodar.php                 # todos (cria/atualiza o banco cartas_teste e liga um servidor de teste na porta 8099)
php tests/rodar.php api mercado     # só alguns
php tests/rodar.php --carga         # todos e também o de 40 contas ao mesmo tempo
```

No XAMPP (Windows), no Prompt de Comando, na pasta do jogo: `C:\xampp\php\php.exe tests\rodar.php`.
Com `CARTAS_TESTE=1` no ambiente, o `config.php` usa o banco `<db_nome>_teste` (e o computador joga sem pausa).

## Backup do banco

`scripts\backup.bat` (ou `php scripts/backup.php --imagens`) grava o banco em `backups/` e guarda os 14 mais novos.
Para voltar: `php scripts/restaurar.php backups/cartas-....sql.gz`. Detalhes e como agendar todo dia em `docs/SEGURANCA.md`.


## Estrutura

```
index.html, public/      telas (js/app.js), desenho das cartas (js/cartas.js), estilo
api/                     conta, colecao, loja, partida, online
lib/regras.php           regras puras da partida (comparação, Mestra, empate, fim)
lib/ia.php               computador
lib/partida.php          partidas no banco, tempo esgotado, prêmios
lib/cartas.php           catálogo, coleção, deck, sorteio de pacotes
sql/schema.sql           tabelas
data/cartas.json         tema, atributos, elementos, habilidades, energia, cartas e pacotes
prompts.html             prompts de imagem por IA + importação das imagens geradas (só localhost)
img/cartas/              imagens locais (fora do git)
docs/PLANO.md            plano do jogo e próximos passos
```

Os nomes dos personagens pertencem aos seus autores e estúdios. Os atributos foram inventados para o jogo.

## Painel do administrador

- Torne uma conta administradora: abra `http://localhost/cartas/instalar.php?admin=SEU_NOME` (ou `php instalar.php admin=SEU_NOME`). O botão **Admin** aparece no menu.
- Dados de teste: `instalar.php?exemplos=1` cria 3 eventos, 5 missões e 2 campeonatos marcados "(teste)" (não repete os que já existem). Apague pelo painel quando não quiser mais.
- Nas telas do painel, a carta é escolhida por um seletor com miniaturas e busca; a lista de cartas mostra a miniatura de cada uma.
- **Cartas**: ver todas (inclusive desativadas), criar carta nova (com prévia), editar e ativar/desativar. Cartas criadas no painel não são apagadas pelo `instalar.php`; já as edições em cartas do `cartas.json` voltam ao original quando ele roda de novo.
- **Enviar cartas**: carta e/ou moedas para um ou mais jogadores (ou todos), com mensagem. O jogador vê um aviso de presente ao abrir o início.
- **Eventos**: com início e fim; moedas extras nas partidas (%) ou desconto nos pacotes (%). Aparecem no início.
- **Eventos temáticos e crossover** (aba 🎪 Eventos temáticos): datas, animes, pacote, bônus, missões e prêmio final. Marque **⚔️ Crossover** para juntar até 12 animes e desenhos. Cada evento pode ter:
  - **Chefes**: carta do chefe, deck (o que faltar completa sozinho), nível, estrelas das cartas, até 4 regras (as do Modo História e "chefe mais forte em tudo"), **regra de entrada** do deck do jogador (só tais animes/desenhos, classes, elementos, raridade máxima, quantas cartas precisam cumprir), tentativas por dia, "só depois do anterior", falas e prêmios (1ª vitória: moedas, carta, avatar/verso/arena, fichas; depois: fichas por vitória).
  - **Fichas e loja do evento**: moeda própria (nome e emblema), ganha nos chefes e nas missões (campo Fichas; objetivos "Enfrentar/Vencer chefes do evento"). A loja vende cartas, avatares/versos/arenas e moedas por fichas, com limite por jogador. Só abre durante o evento.
  - **Cartas exclusivas de evento**: em Cartas, marque "Exclusiva de evento". Ela não sai em pacotes, no computador, na História nem nos álbuns: só como prêmio de evento.
  - Teste: `php tests/crossover_test.php http://127.0.0.1:8099`
- **Missões**: objetivo (jogar, vencer, vencer o computador, vencer no online, abrir pacotes), quantidade, prêmio em moedas e/ou carta, prazo opcional. O jogador resgata na tela Missões.
- **Campeonatos**: pontos corridos entre inscritos; partidas online ou em sala entre dois inscritos valem 3 pontos (vitória) e 1 (empate). Ao encerrar, os prêmios vão para os primeiros colocados.
- Teste: `php tests/admin_test.php http://127.0.0.1:8099`

