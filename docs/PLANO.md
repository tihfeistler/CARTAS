# Plano do jogo

## Ideia

Jogo de comparar atributos de cartas (lembra os jogos de trunfo clássicos), somado a uma coleção: abrir pacotes, juntar cartas de raridades diferentes e montar o próprio deck. Tudo online, com login. Foco em PC, no navegador.

Tema: personagens de anime conhecidos, só com os nomes. Arte das cartas gerada pelo jogo (cores do anime, emblema e iniciais), sem imagens oficiais. Serve para jogar entre amigos; para lançar publicamente seria preciso trocar por personagens próprios.

## Regras da partida (v1)

- Cada jogador entra com o próprio deck de 12 cartas diferentes, embaralhado.
- Quem tem a vez vê a sua carta de cima e escolhe um atributo: Força, Velocidade, Poder especial, Inteligência ou Resistência. O atributo é comparado com a carta de cima do adversário.
- Maior valor vence (o formato aceita atributos em que o menor vence, para temas futuros).
- O vencedor põe as duas cartas no fim do seu monte e escolhe o próximo atributo.
- Empate: as cartas ficam na mesa e vão para quem vencer a próxima rodada; quem escolheu escolhe de novo.
- Carta **Mestra** (hoje: Saitama, 1H): vence qualquer carta, menos as do grupo A (1A a 5A).
- Fim: quem ficar sem cartas perde. Depois de 80 rodadas, vence quem tiver mais cartas.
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
- Deck: 12 cartas diferentes, no máximo 1 Mestra. Botão "montar o mais forte".

## Próximos passos (sugestões)

1. Mais cartas e mais animes (o catálogo é só editar `data/cartas.json` e rodar o instalar).
2. Imagens próprias das cartas (campo `visual` já existe; dá para aceitar um arquivo por carta).
3. Missões diárias e conquistas com moedas.
4. Troca de cartas entre jogadores e mercado.
5. Divisões no ranking e temporadas.
6. Partida melhor de 3 no online; chat rápido com emojis.
7. Animações e sons na revelação das cartas.
