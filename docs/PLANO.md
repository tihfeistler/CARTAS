# Plano do jogo

## Ideia

Jogo de comparar atributos de cartas (lembra os jogos de trunfo clássicos), somado a uma coleção: abrir pacotes, juntar cartas de raridades diferentes e montar o próprio deck. Tudo online, com login. Foco em PC, no navegador.

Tema: personagens de anime conhecidos, só com os nomes. O jogo roda localmente, para uso próprio. Imagens dos personagens ficam só no computador (img/cartas ou endereços buscados pela ferramenta imagens.html), nunca no repositório; sem imagem, a carta usa a arte gerada.

## Regras da partida (v1)

- Cada jogador entra com o próprio deck de 12 cartas diferentes, embaralhado.
- Quem tem a vez vê a sua carta de cima e escolhe um atributo: Força, Velocidade, Poder especial, Inteligência, Resistência ou Espírito (força de vontade). O atributo é comparado com a carta de cima do adversário.
- Maior valor vence (o formato aceita atributos em que o menor vence, para temas futuros).
- O vencedor põe as duas cartas no fim do seu monte e escolhe o próximo atributo.
- Empate: as cartas ficam na mesa e vão para quem vencer a próxima rodada; quem escolheu escolhe de novo.
- Carta **Mestra** (hoje: Saitama, 1B): vence qualquer carta, menos as do grupo A.
- **Versões**: o mesmo personagem pode ter várias cartas (Eren soldado, Titã de Ataque, Titã Fundador). Cada versão tem força própria (1-10), que define atributos, raridade e golpe. Elas contam como cartas diferentes no deck.
- **Força → raridade**: 1-3 comum, 4-5 incomum, 6-7 rara, 8-9 épica, 10 lendária. Os grupos A..H saem do ranking de poder (A = as mais fortes).
- **Elementos**: Fogo vence Vento, Vento vence Terra, Terra vence Raio, Raio vence Água, Água vence Fogo. Quem tem vantagem ganha +10% no atributo escolhido (vale para os dois lados, não só para quem escolheu).
- **Energia**: cada jogador começa com 1 e ganha +1 a cada 2 rodadas (máximo 5). Quem perde 2 rodadas seguidas ganha +1 extra, e cada nova derrota seguida dá mais +1; vencer uma rodada volta ao normal (empate não muda nada). Valores em `config.php` (energia_cada, energia_sequencia).
- **Golpes**: cada personagem tem o seu golpe (nome, efeito e custo próprios), usado só na sua vez e uma vez por partida. Os efeitos possíveis:
  - Golpe de bônus: +X% no atributo escolhido (ex.: Rasengan +25% por 2, Kamehameha +50% por 4, Soco Sério +100% por 5)
  - Espiar: vê a carta do rival antes de escolher (ex.: Sharingan, Dedução)
  - Trocar: manda a carta para o fim do monte e puxa a próxima (ex.: Eu escolho você!)
  - Foco: anula a vantagem de elemento e o poder de Mestra do rival (ex.: Tsukuyomi, Kienzan)
  - Escudo: se perder, a carta volta para o seu monte (ex.: Infinito, Cristal de Prata)
  A lista completa fica em `data/cartas.json`, no campo `habilidade` de cada carta.
- Arena: cada partida começa numa arena sorteada (Vulcão = Força, Desfiladeiro dos Ventos = Velocidade, Templo Celestial = Poder especial, Biblioteca Antiga = Inteligência, Fortaleza de Gelo = Resistência, Cachoeira Sagrada = Espírito...). Quem ESCOLHE o atributo da arena ganha +15% nele. A arena muda a cada 10 rodadas. O computador (normal e difícil) também leva a arena em conta.
- Sinergia de anime: cartas do mesmo anime no deck ganham bônus em todos os atributos: 2 cartas +3%, 3 +6%, 4 +9%, 5 ou mais +12%.
- Estrelas: cada carta da coleção vai de 1 a 5 estrelas; cada estrela acima de 1 dá +2% em todos os atributos (5★ = +8%). No difícil, as cartas do computador têm 3★.
- Todos os bônus se multiplicam (elemento, arena, sinergia, estrelas e golpe). Valores em `config.php`.
- Fim: quem ficar sem cartas perde. Depois de 30 rodadas (3 arenas), vence quem tiver mais cartas.
- As cartas "ganhas" na partida voltam para o dono no fim. Ninguém perde cartas da coleção jogando.

## Modos

| Modo | Prêmio | Observação |
|---|---|---|
| Contra o computador | fácil 20/5, normal 40/10, difícil 70/15 moedas (vitória/derrota) | Deck do computador fica mais forte por nível; no difícil ele tem uma Mestra |
| Online (fila) | 100/25 moedas, +25/-20 pontos | Pareia por pontos; a faixa aceita cresce com a espera. 25 s por jogada; 3 tempos esgotados seguidos = derrota por abandono, sem moedas |
| Sala com amigo | nenhum | Código de 6 letras; mesmas regras de tempo do online |

O servidor é quem decide tudo (embaralha, compara, guarda o estado). O navegador só vê a própria carta, a contagem de cartas e a última rodada revelada. Os navegadores perguntam o estado a cada 1-2 s.

## Coleção e economia

- Cadastro: 500 moedas e 15 cartas comuns/incomuns diferentes; deck montado automaticamente.
- Raridades: comum (12 cartas), incomum (10), rara (8), épica (6), lendária (4).
- Pacotes: Básico 100 moedas (4 cartas), Avançado 300 (5, ao menos 1 rara), Supremo 1000 (5, ao menos 1 épica). Chances aparecem na loja.
- Repetidas podem ser vendidas: 5 / 12 / 30 / 80 / 250 moedas por raridade.
- Deck: 12 cartas diferentes, no máximo 1 Mestra. Botão "montar o mais forte". A tela do deck mostra a sinergia.
- Evoluir: na Coleção, clicando na carta, repetidas viram estrelas: 2★ gasta 1 repetida, 3★ gasta 2, 4★ gasta 3, 5★ gasta 4 (10 no total).
- Álbuns: completar todas as cartas de um anime paga 60 moedas por carta do álbum (uma vez por anime).
- Missões do dia: 3 sorteadas por jogador a cada dia (vira à meia-noite de Brasília), de 50 a 150 moedas, e um baú de 150 moedas ao completar as 3.

## Próximos passos (sugestões)

1. Mais cartas e mais animes (o catálogo é só editar `data/cartas.json` e rodar o instalar).
3. Mais cartas especiais além da Mestra (Coringa, Vilão final).
4. Troca de cartas entre jogadores e mercado.
5. Divisões no ranking e temporadas.
6. Partida melhor de 3 no online; chat rápido com emojis.
7. Animações e sons na revelação das cartas.
