# Plano do jogo

## Ideia

Jogo de comparar atributos de cartas (lembra os jogos de trunfo clássicos), somado a uma coleção: abrir pacotes, juntar cartas de raridades diferentes e montar o próprio deck. Tudo online, com login. Foco em PC, no navegador.

Tema: personagens de anime conhecidos, só com os nomes. O jogo roda localmente, para uso próprio. Imagens dos personagens ficam só no computador (img/cartas ou endereços buscados pela ferramenta imagens.html), nunca no repositório; sem imagem, a carta usa a arte gerada.

## Regras da partida (v1)

- Cada jogador entra com o próprio deck de 12 cartas diferentes, embaralhado.
- Quem tem a vez vê a sua carta de cima e escolhe um atributo: Força, Velocidade, Técnica, Inteligência, Resistência ou a energia do anime (6º atributo). O atributo é comparado com a carta de cima do adversário.
- Maior valor vence (o formato aceita atributos em que o menor vence, para temas futuros).
- O vencedor põe as duas cartas no fim do seu monte e escolhe o próximo atributo.
- Empate: as cartas ficam na mesa e vão para quem vencer a próxima rodada; quem escolheu escolhe de novo.
- Carta **Capitã** (uma por anime, 68 no total; é a carta mais forte do anime fora do grupo A, e em One Punch Man é o Saitama com atributos 99): vence qualquer carta, menos as do grupo A. Capitã x Capitã compara o atributo. No deck: no máximo 1.
- **Versões**: o mesmo personagem pode ter várias cartas (Eren soldado, Titã de Ataque, Titã Fundador). Cada versão tem força própria (1-10), que define atributos, raridade e golpe. Elas contam como cartas diferentes no deck.
- **Raridades (7)**: Comum, Incomum, Rara, Épica, Lendária, Mítica e Divina. Força → raridade: 1-3 comum, 4-5 incomum, 6-7 rara, 8-9 épica, 10 lendária. Mítica (16 cartas) e Divina (6 cartas, a mais rara) são escolhidas à mão entre as formas máximas (listas MITICA e DIVINA em `scripts/gerar_cartas.py`). Chances dos pacotes também ficam lá (PACOTES); há o Pacote Lendário (3000 moedas, garante 1 lendária ou melhor). Os grupos A..H saem do ranking de poder (A = as mais fortes).
- **Elementos**: Fogo vence Vento, Vento vence Terra, Terra vence Raio, Raio vence Água, Água vence Fogo. Quem tem vantagem ganha +10% no atributo escolhido (vale para os dois lados, não só para quem escolheu).
- **Energia**: cada jogador começa com 1 e ganha +1 a cada 2 rodadas (máximo 5). Quem perde 2 rodadas seguidas ganha +1 extra, e cada nova derrota seguida dá mais +1; vencer uma rodada volta ao normal (empate não muda nada). Valores em `config.php` (energia_cada, energia_sequencia).
- **Golpes**: cada personagem tem o seu golpe (nome, efeito e custo próprios), usado só na sua vez e uma vez por partida. Os efeitos possíveis:
  - Golpe de bônus: +X% no atributo escolhido (ex.: Rasengan +25% por 2, Kamehameha +50% por 4, Soco Sério +100% por 5)
  - Espiar: vê a carta do rival antes de escolher (ex.: Sharingan, Dedução)
  - Trocar: manda a carta para o fim do monte e puxa a próxima (ex.: Eu escolho você!)
  - Foco: anula a vantagem de elemento e o poder de Capitã do rival (ex.: Tsukuyomi, Kienzan)
  - Escudo: se perder, a carta volta para o seu monte (ex.: Infinito, Cristal de Prata)
  A lista completa fica em `data/cartas.json`, no campo `habilidade` de cada carta.
- **6º atributo = energia do anime**: o nome muda por anime (Chakra no Naruto, Ki no Dragon Ball, Haki no One Piece, Energia Amaldiçoada no Jujutsu, Mana no Solo Leveling, Cosmo no Saint Seiya, Nen, Reiatsu...). Por baixo é o mesmo atributo (id `espirito`), então Chakra 62 enfrenta Ki 87. Anime sem energia própria usa "Aura". A lista fica em `scripts/gerar_cartas.py` (SEXTO) e vai no `visual.sexto` de cada carta. O antigo "Poder especial" passou a se chamar "Técnica" para não confundir com a energia.
- **Arena e verso são só visuais** (não dão bônus): a arena é o fundo da partida e o verso é o desenho das costas das cartas (monte e carta escondida do rival). Cada jogador vê a sua arena e o seu verso; o rival aparece com o verso dele; o computador tem o verso próprio. Alguns vêm grátis, os outros se compram na Loja com moedas (lista e preços em `config.php`: arenas, versos). Na arena "Aleatória" o jogo sorteia uma das arenas do jogador por partida. Durante a partida o fundo mostra a arena de quem escolhe o atributo na rodada (a sua ou a do rival). Arenas e versos são temáticos dos animes (Torneio de Artes Marciais, Vila da Folha, Shibuya, Muralha Maria...; versos Kame, Akatsuki, Pokébola, Chapéu de Palha, Sharingan...). Imagens opcionais em `img/arenas/<id>.webp` e `img/versos/<id>.webp`; sem imagem, vale o desenho em SVG gerado por `scripts/gerar_visuais.py` (public/css/visuais.css).
- Sinergia de anime: cartas do mesmo anime no deck ganham bônus em todos os atributos: 3 a 5 cartas +1%, 6 a 11 +2%, 12 (deck todo) +3%. Mesmo grupo: 3 a 5 cartas +1%, 6 ou mais +2%. Teto 5% por carta.
- Estrelas: cada carta da coleção vai de 1 a 5 estrelas; cada estrela acima de 1 dá +2% em todos os atributos (5★ = +8%). No difícil, as cartas do computador têm 3★.
- Todos os bônus se multiplicam (elemento, sinergia, estrelas e golpe). Valores em `config.php`.
- Fim: quem ficar sem cartas perde. Depois de 40 rodadas, vence quem tiver mais cartas.
- As cartas "ganhas" na partida voltam para o dono no fim. Ninguém perde cartas da coleção jogando.

## Modos

| Modo | Prêmio | Observação |
|---|---|---|
| Contra o computador | fácil 20/5, normal 40/10, difícil 70/15 moedas (vitória/derrota) | Deck do computador fica mais forte por nível; no normal às vezes e no difícil sempre ele tem uma Capitã |
| Online (fila) | 100/25 moedas, +25/-20 pontos | Pareia por pontos: até 15 s só ±100; de 15 a 30 s abre até ±400. Depois de 30 s, quem está até o Ouro (< 2200) enfrenta um rival controlado pelo computador que parece um jogador (nome comum, pontos ±60, deck da mesma força); vale ranqueado normal. 25 s por jogada; 3 tempos esgotados seguidos = derrota por abandono, sem moedas |
| Sala com amigo | nenhum | Código de 6 letras; mesmas regras de tempo do online |

O servidor é quem decide tudo (embaralha, compara, guarda o estado). O navegador só vê a própria carta, a contagem de cartas e a última rodada revelada. Os navegadores perguntam o estado a cada 1-2 s.

## Coleção e economia

- Cadastro: 500 moedas e 15 cartas comuns/incomuns diferentes; deck montado automaticamente.
- Raridades: comum (12 cartas), incomum (10), rara (8), épica (6), lendária (4).
- Pacotes: Básico 100 moedas (4 cartas), Avançado 300 (5, ao menos 1 rara), Supremo 1000 (5, ao menos 1 épica). Chances aparecem na loja.
- Repetidas podem ser vendidas: 5 / 12 / 30 / 80 / 250 moedas por raridade.
- Deck: 12 cartas diferentes, no máximo 1 Capitã e 1 Divina; o resto é livre (sem pontos). Botão "montar o mais forte". A tela do deck mostra a sinergia.
- **Vários decks** (lib/decks.php, tabela decks_salvos, config `decks`): 5 espaços com nome; o deck "em uso" (usuarios.deck_ativo) é copiado para a tabela decks, que as partidas usam. Mais espaços na Loja ou na tela do deck: 1000 moedas o 6º, +250 a cada um (1250, 1500, 1750, 2000), até 10. O deck de antes virou o espaço 1 ("Deck principal").
- **Modos (08/12)**: Tutorial (primeiro da lista), Online com Ranqueado (pontos) e Casual (fila separada, só moedas 60/15 e XP; rival automático para qualquer divisão depois de 30 s), Batalha (antes "Computador"), Treino (um deck seu contra o deck temático de um anime: as 12 mais fortes dele com a Capitã; animes pequenos completam com cartas de força parecida; não vale moedas, XP, vitórias nem missões), História e Sala com amigo.
- **Nível do jogador** (lib/nivel.php, usuarios.xp, config `xp`): vitória +30 XP, derrota +10, empate +20 (Sala, Treino e desistência não dão). Do nível 1 ao 2 são 100 XP e cada nível pede +50; subir de nível paga 100 moedas.
- **Início estilo lobby** (public/js/lobby.js): herói com a arena do jogador no fundo, avatar com a cor da divisão e progresso até o próximo nível, leque com 3 cartas do deck em uso e troca de deck, painel do modo com o botão JOGAR; modos como botões (Ranqueado, Computador, História, Sala, Tutorial); faixa "Hoje" com anime da semana, eventos, missões e conquistas.
- **Ranqueado com temporadas** (lib/ranqueado.php, config `ranqueado`): partidas Online valem pontos proporcionais ao rival (estilo Elo): mesmo nível +18/−12; vencer alguém bem mais forte até +24, mais fraco +12; perder para mais forte −8, para mais fraco −16. Divisões Bronze, Prata (1400), Ouro (1800), Platina (2200), Diamante (2600), Mestre (3000+), cada uma com 4 níveis (IV → I) de 100 pontos. Temporada de 30 dias; no fim, cada um que jogou ganha o prêmio da divisão (100/300/600/1000/1600/2500 moedas + arenas/versos exclusivos, preço −1) e os pontos voltam metade do caminho até 1000. Admin pode encerrar na tela do Ranking.
- **Mercado e trocas** (lib/mercado.php, api/mercado.php, config `mercado`): só cartas repetidas (sempre fica 1 cópia). Anúncio com preço entre o valor de venda da raridade e 20x ele; a cópia sai da coleção enquanto está anunciada; o jogo fica com 10% de cada venda; até 10 anúncios. Troca: carta repetida (+ moedas opcionais) por uma carta repetida de outro jogador, escolhido pelo nome; aceitar, recusar ou cancelar; avisos chegam como novidades no início.
- **Modo história** (lib/historia.php, config `historia`): um caminho por anime com 3 desafios (Fácil, Normal, Normal) e o chefe (a Capitã do anime, nível Difícil). O inimigo usa cartas do anime até a força do líder da fase, completadas com outras cartas do nível. As fases liberam em ordem; a 1ª vitória em cada uma paga 60/90/120/200 moedas além do prêmio normal, e o chefe dá uma carta do anime que o jogador não tem (até Épica).
- **Anime da semana** (lib/destaque.php, config `destaque`, tabela destaques): toda segunda (Brasília) sorteia um anime que não saiu nas últimas 10 semanas; o admin pode trocar na Loja. Pacote temático (400 moedas, 5 cartas, ≥1 rara, 70% de cada carta ser do anime), +20% de chance do anime nos outros pacotes (troca por carta da mesma raridade) e +10% de moedas ao vencer com 3+ cartas dele no deck.
- **Perfil e conquistas** (lib/perfil.php, tabelas perfil_stats, perfil_cartas, conquistas): números por modo, aproveitamento, sequência de vitórias, carta favorita (mais usada) e craque (mais rodadas vencidas), últimas 20 partidas e 12 conquistas com níveis e prêmio em moedas. Perfil dos outros (clicando no nome no Ranking) mostra tudo menos o histórico.
- **Tutorial** (lib/tutorial.php, public/js/tutorial.js, config `tutorial`): partida guiada de 5 cartas e até 8 rodadas contra o Treinador, com cartas fixas em ordem (atributo alto, golpe com energia cheia, Capitã) e par ou ímpar sempre a favor. Um balão explica cada passo e destaca o que clicar. A 1ª vitória paga 200 moedas (usuarios.tutorial_feito). Aparece no Início para quem ainda não fez e em "Como se joga".
- Evoluir: na Coleção, clicando na carta, repetidas viram estrelas: 2★ gasta 1 repetida, 3★ gasta 2, 4★ gasta 3, 5★ gasta 4 (10 no total).
- Álbuns: completar todas as cartas de um anime paga 60 moedas por carta do álbum (uma vez por anime).
- **Missões da semana e de nível** (08/12): 4 missões da semana sorteadas toda segunda (Brasília) + baú da semana (300), guardadas na tabela diarias com dia = segunda e idx 10+. 10 missões de nível (config `missoes_nivel`, tabela missoes_nivel) que liberam ao chegar ao nível 2, 3, 4, 5, 6, 8, 10, 12, 15 e 20; o progresso conta a partir daí; prêmios de 150 a 1500 moedas e algumas dão carta Rara/Épica/Lendária (de preferência nova). O sorteio das diárias passou de 8 para 15 tipos.
- Missões do dia: 3 sorteadas por jogador a cada dia (vira à meia-noite de Brasília), de 50 a 150 moedas, e um baú de 150 moedas ao completar as 3.

## Próximos passos (sugestões)

1. Mais cartas e mais animes (o catálogo é só editar `data/cartas.json` e rodar o instalar).
3. Mais cartas especiais além da Capitã (Coringa, Vilão final).
6. Partida melhor de 3 no online; chat rápido com emojis.
7. Animações e sons na revelação das cartas.
