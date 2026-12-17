<?php
// Configuração padrão (XAMPP). Para mudar sem mexer aqui, crie config.local.php
// retornando um array com as chaves que quer trocar.
$config = [
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_nome' => 'cartas',
    'db_usuario' => 'root',
    'db_senha' => '',
    'moedas_iniciais' => 500,
    // Mestre de boas-vindas: o jogo sorteia 3 cartas Mestre (chance de cada raridade em %) e o jogador escolhe 1.
    // A Divina (Saitama) fica fora do sorteio; só sai em pacote.
    'capita_inicial' => ['comum' => 40, 'incomum' => 30, 'rara' => 20, 'epica' => 10],
    'cartas_iniciais' => 15,        // cartas comuns/incomuns ganhas no cadastro
    'tamanho_deck' => 12,
    'max_mestras_deck' => 1, // carta Mestre (vence tudo menos o grupo A): 1 por deck, 1 por anime
    // Pontos do deck: cada carta custa pela raridade; o deck inteiro não pode passar do limite.
    'deck_max_divinas' => 1,
    'golpe_max' => 10,  // teto do bônus % de um golpe (golpes acima disso são cortados)
    // ----- Equilíbrio (painel › Estatísticas › Alertas): quando uma carta, golpe ou bônus acende alerta.
    // A carta é comparada com a média da PRÓPRIA raridade (uma comum não precisa vencer 50%), e só acende
    // quando a diferença passa da margem mesmo contando a sorte (intervalo de confiança de 95%).
    'balanceamento' => [
        'margem' => 8,          // pontos de % acima/abaixo do esperado
        'min_rodadas' => 30,    // carta, anime ou golpe com menos rodadas que isso não é julgado
        'passo_max' => 3,       // a sugestão mexe no máximo isso por atributo (cuidado para não exagerar)
        // % das rodadas em que o bônus estava presente e mudou o resultado (acima disso: bônus forte demais)
        'decide_max' => ['sinergia' => 6, 'estrelas' => 6, 'elemento' => 15, 'golpe' => 35, 'regra' => 30],
        'mestre_max' => 15,     // % de todas as rodadas decididas pela carta Mestre
        'comeca_max' => 58,     // % de vitória de quem começa a partida
        'simulacao_max' => 10000, // partidas simuladas guardadas no máximo (apague para rodar mais)
    ],
    'max_rodadas' => 40,           // depois disso vence quem tiver mais cartas
    // Energia: +1 a cada N rodadas para os dois; quem perde X rodadas seguidas ganha +1 extra a cada derrota seguida
    // a partir da X-ésima (2ª, 3ª, 4ª...). Vencer uma rodada zera a sequência. Empate não muda a sequência.
    'energia_cada' => 2,
    'energia_sequencia' => 2,
    'seg_parimpar' => 15,          // tempo para o par ou ímpar no online (depois, número sorteado)
    'seg_por_jogada' => 25,        // tempo para escolher atributo no online
    'pausa_ia' => 2,               // segundos que o computador "pensa" antes de jogar
    // ----- Fila do Online (pareamento) -----
    // Até 15 s só rivais de nível parecido (±100 pontos); de 15 a 30 s a faixa abre até ±400.
    // Depois de 30 s sem rival, quem tem menos de 2200 pontos (até o Ouro) enfrenta um "jogador" controlado
    // pelo computador: nome comum, pontos parecidos (±60) e deck da mesma força. Vale pontos do ranqueado normalmente.
    'fila' => ['faixa_inicial' => 100, 'faixa_ate' => 400, 'seg_parecido' => 15, 'seg_abrir' => 30,
        'bot_ate_pontos' => 2200, 'bot_variacao_pontos' => 60],
    // ----- Replay: rever partidas que acabaram (Perfil > Últimas partidas e Ranking > Partidas do topo) -----
    // top = quantos primeiros do ranking entram em "Partidas do topo" (além de todo Grão-Mestre);
    // dias = até quantos dias atrás; lista = quantas partidas aparecem.
    'replay' => ['top' => 10, 'dias' => 14, 'lista' => 20],
    // ----- Ranqueado (partidas Online): temporadas, divisões pelos pontos e prêmios no fim da temporada -----
    'ranqueado' => [
        'dias' => 30,                 // duração de uma temporada
        'pontos_iniciais' => 1000,
        // pontos por partida, proporcionais ao rival (estilo Elo): contra alguém com os mesmos pontos, +18 / −12.
        // Rival mais forte: ganha mais e perde menos; mais fraco: ganha menos e perde mais. A diferença conta até 'escala' pontos.
        'pontos_vitoria' => 18, 'variacao_vitoria' => 6,   // vitória: de +12 (rival bem mais fraco) a +24 (bem mais forte)
        'pontos_derrota' => 12, 'variacao_derrota' => 4,   // derrota: de −8 (rival bem mais forte) a −16 (bem mais fraco)
        'escala' => 400,
        'reinicio' => 0.5,            // na nova temporada os pontos voltam metade do caminho até 1000
        // cada divisão (Bronze a Diamante) tem 4 níveis, IV → I, de 100 pontos: 400 por divisão (~20 vitórias a mais
        // que derrotas). Grão-Mestre não tem níveis nem teto.
        'niveis' => 4, 'pontos_nivel' => 100,
        // prêmio = da divisão em que terminou (só para quem jogou ao menos 1 partida ranqueada).
        // itens = [tipo, id] de arenas/versos EXCLUSIVOS (preço -1: não estão à venda na Loja)
        'divisoes' => [
            ['id' => 'bronze', 'nome' => 'Bronze', 'icone' => '🥉', 'min' => 0, 'premio' => ['moedas' => 100]],
            ['id' => 'prata', 'nome' => 'Prata', 'icone' => '🥈', 'min' => 1400, 'premio' => ['moedas' => 300]],
            ['id' => 'ouro', 'nome' => 'Ouro', 'icone' => '🥇', 'min' => 1800, 'premio' => ['moedas' => 600, 'itens' => [['verso', 'temporada-ouro'], ['avatar', 'av-temporada-ouro']]]],
            ['id' => 'platina', 'nome' => 'Platina', 'icone' => '💠', 'min' => 2200, 'premio' => ['moedas' => 1000, 'itens' => [['verso', 'temporada-ouro'], ['verso', 'temporada-platina'], ['avatar', 'av-temporada-ouro']]]],
            ['id' => 'diamante', 'nome' => 'Diamante', 'icone' => '💎', 'min' => 2600, 'premio' => ['moedas' => 1600, 'itens' => [['verso', 'temporada-ouro'], ['verso', 'temporada-platina'], ['arena', 'salao-campeoes'], ['avatar', 'av-temporada-ouro'], ['avatar', 'av-diamante']]]],
            ['id' => 'mestre', 'nome' => 'Grão-Mestre', 'icone' => '👑', 'min' => 3000, 'premio' => ['moedas' => 2500, 'itens' => [['verso', 'temporada-ouro'], ['verso', 'temporada-platina'], ['arena', 'salao-campeoes'], ['verso', 'coroa-mestre'], ['avatar', 'av-temporada-ouro'], ['avatar', 'av-diamante'], ['avatar', 'av-grao-mestre']]]],
        ],
        // arenas/versos exclusivos (o instalar.php cria no banco; dá para trocar imagem e cores no painel)
        'exclusivos' => [
            ['tipo' => 'verso', 'id' => 'temporada-ouro', 'nome' => 'Ouro da Temporada', 'icone' => '🥇', 'cor1' => '#f59e0b', 'cor2' => '#451a03'],
            ['tipo' => 'verso', 'id' => 'temporada-platina', 'nome' => 'Platina da Temporada', 'icone' => '💠', 'cor1' => '#67e8f9', 'cor2' => '#0e2a47'],
            ['tipo' => 'arena', 'id' => 'salao-campeoes', 'nome' => 'Salão dos Campeões', 'icone' => '🏆', 'cor1' => '#fbbf24', 'cor2' => '#1e1033'],
            ['tipo' => 'verso', 'id' => 'coroa-mestre', 'nome' => 'Coroa do Grão-Mestre', 'icone' => '👑', 'cor1' => '#e11d48', 'cor2' => '#1a0510'],
            ['tipo' => 'avatar', 'id' => 'av-temporada-ouro', 'nome' => 'Medalha de Ouro', 'icone' => '🥇', 'cor1' => '#f59e0b', 'cor2' => '#451a03'],
            ['tipo' => 'avatar', 'id' => 'av-diamante', 'nome' => 'Diamante', 'icone' => '💎', 'cor1' => '#67e8f9', 'cor2' => '#0e2a47'],
            ['tipo' => 'avatar', 'id' => 'av-grao-mestre', 'nome' => 'Grão-Mestre', 'icone' => '👑', 'cor1' => '#e11d48', 'cor2' => '#1a0510'],
            // avatares das missões por nível (missoes_nivel)
            ['tipo' => 'avatar', 'id' => 'av-veterano', 'nome' => 'Veterano', 'icone' => '🎖️', 'cor1' => '#94a3b8', 'cor2' => '#0f172a'],
            ['tipo' => 'avatar', 'id' => 'av-lenda', 'nome' => 'Lenda', 'icone' => '🌟', 'cor1' => '#c084fc', 'cor2' => '#1e0b33'],
            ['tipo' => 'avatar', 'id' => 'av-nivel-max', 'nome' => 'Nível Máximo', 'icone' => '🐉', 'cor1' => '#fbbf24', 'cor2' => '#3b0764'],
        ],
    ],
    'recompensas' => [
        'ia_facil' => [20, 5],      // [vitória, derrota]
        'ia_normal' => [40, 10],
        'ia_dificil' => [70, 15],
        'online' => [100, 25],      // Online ranqueado
        'casual' => [60, 15],       // Online casual: só moedas e XP (sem pontos do ranqueado)
        'sala' => [0, 0],           // partida entre amigos: sem prêmio
    ],
    // ----- Visual (não muda o jogo): arenas = fundo da partida; versos = costas das cartas. Imagens opcionais em img/arenas e img/versos.
    // preco 0 = liberado para todos desde o início; os outros são comprados na Loja.
    'arenas' => [   // padrão inicial: o instalar.php copia para o banco; depois edite no painel admin
        ['id' => 'budokai', 'anime' => 'Dragon Ball', 'nome' => 'Torneio de Artes Marciais', 'icone' => '🥋', 'preco' => 0],
        ['id' => 'konoha', 'anime' => 'Naruto Clássico', 'nome' => 'Vila da Folha', 'icone' => '🍃', 'preco' => 0],
        ['id' => 'shibuya', 'anime' => 'Jujutsu Kaisen', 'nome' => 'Shibuya', 'icone' => '🌃', 'preco' => 0],
        ['id' => 'vale-do-fim', 'anime' => 'Naruto Shippuden', 'nome' => 'Vale do Fim', 'icone' => '🗿', 'preco' => 300],
        ['id' => 'namek', 'anime' => 'Dragon Ball', 'nome' => 'Planeta Namekusei', 'icone' => '🟢', 'preco' => 300],
        ['id' => 'santuario', 'anime' => 'Saint Seiya', 'nome' => 'Santuário: as Doze Casas', 'icone' => '🏛️', 'preco' => 400],
        ['id' => 'seireitei', 'anime' => 'Bleach', 'nome' => 'Seireitei', 'icone' => '🏯', 'preco' => 400],
        ['id' => 'las-noches', 'anime' => 'Bleach', 'nome' => 'Las Noches', 'icone' => '🌙', 'preco' => 400],
        ['id' => 'marineford', 'anime' => 'One Piece Marineford', 'nome' => 'Marineford', 'icone' => '⚓', 'preco' => 500],
        ['id' => 'muralha', 'anime' => 'Attack on Titan', 'nome' => 'Muralha Maria', 'icone' => '🧱', 'preco' => 600],
    ],
    'versos' => [   // padrão inicial (copiado para o banco). O primeiro grátis é o padrão de quem nunca escolheu.
        ['id' => 'kame', 'anime' => 'Dragon Ball', 'nome' => 'Kame (Dragon Ball)', 'icone' => '🐢', 'preco' => 0],
        ['id' => 'akatsuki', 'anime' => 'Naruto Shippuden', 'nome' => 'Akatsuki', 'icone' => '☁️', 'preco' => 0],
        ['id' => 'pokebola', 'anime' => 'Pokémon', 'nome' => 'Pokébola', 'icone' => '🔴', 'preco' => 0],
        ['id' => 'bandana', 'anime' => 'Naruto Shippuden', 'nome' => 'Bandana da Folha', 'icone' => '🍃', 'preco' => 200],
        ['id' => 'haori', 'anime' => 'Demon Slayer', 'nome' => 'Haori do Tanjiro', 'icone' => '🟩', 'preco' => 200],
        ['id' => 'chapeu-de-palha', 'anime' => 'One Piece Dressrosa', 'nome' => 'Bando do Chapéu de Palha', 'icone' => '🏴‍☠️', 'preco' => 300],
        ['id' => 'tropa', 'anime' => 'Attack on Titan', 'nome' => 'Tropa de Exploração', 'icone' => '🪽', 'preco' => 300],
        ['id' => 'death-note', 'anime' => 'Death Note', 'nome' => 'Death Note', 'icone' => '📓', 'preco' => 300],
        ['id' => 'shinigami', 'anime' => 'Bleach', 'nome' => 'Shinigami', 'icone' => '⚔️', 'preco' => 300],
        ['id' => 'sharingan', 'anime' => 'Naruto Shippuden', 'nome' => 'Sharingan', 'icone' => '👁️', 'preco' => 400],
        ['id' => 'esferas', 'anime' => 'Dragon Ball', 'nome' => 'Esferas do Dragão', 'icone' => '🐉', 'preco' => 500],
    ],
    // Avatares (a bolinha do perfil): o instalar.php copia estes para o banco uma vez; depois edite no painel admin
    // (aba Avatares), onde também se envia a imagem (quadrada, ex.: 512x512). Sem imagem, o jogo desenha ícone + cores.
    // Além destes, cada anime ganha sozinho um avatar temático (emblema + cores do anime) por 'avatar_anime_preco';
    // vencer o chefe do anime na História dá esse avatar de graça. O jogador também pode usar a arte de uma carta dele.
    'avatares' => [
        ['id' => 'av-estrela', 'nome' => 'Estrela', 'icone' => '⭐', 'preco' => 0, 'cor1' => '#facc15', 'cor2' => '#1e1033'],
        ['id' => 'av-chama', 'nome' => 'Chama', 'icone' => '🔥', 'preco' => 0, 'cor1' => '#f97316', 'cor2' => '#1f0a05'],
        ['id' => 'av-lua', 'nome' => 'Lua', 'icone' => '🌙', 'preco' => 0, 'cor1' => '#a5b4fc', 'cor2' => '#0c1a33'],
        ['id' => 'av-esfera-4', 'anime' => 'Dragon Ball', 'nome' => 'Esfera de 4 Estrelas', 'icone' => '🟠', 'preco' => 500, 'cor1' => '#fb923c', 'cor2' => '#431407'],
        ['id' => 'av-sharingan', 'anime' => 'Naruto Shippuden', 'nome' => 'Olho Sharingan', 'icone' => '👁️', 'preco' => 500, 'cor1' => '#dc2626', 'cor2' => '#0a0a0a'],
        ['id' => 'av-nuvem-akatsuki', 'anime' => 'Naruto Shippuden', 'nome' => 'Nuvem da Akatsuki', 'icone' => '☁️', 'preco' => 500, 'cor1' => '#ef4444', 'cor2' => '#111827'],
        ['id' => 'av-chapeu-palha', 'anime' => 'One Piece Dressrosa', 'nome' => 'Chapéu de Palha', 'icone' => '👒', 'preco' => 500, 'cor1' => '#fde047', 'cor2' => '#7f1d1d'],
        ['id' => 'av-mascara-hollow', 'anime' => 'Bleach', 'nome' => 'Máscara Hollow', 'icone' => '💀', 'preco' => 500, 'cor1' => '#f8fafc', 'cor2' => '#18181b'],
        ['id' => 'av-asas-liberdade', 'anime' => 'Attack on Titan', 'nome' => 'Asas da Liberdade', 'icone' => '🪽', 'preco' => 500, 'cor1' => '#60a5fa', 'cor2' => '#1c1917'],
        ['id' => 'av-death-note', 'anime' => 'Death Note', 'nome' => 'Caderno da Morte', 'icone' => '📓', 'preco' => 500, 'cor1' => '#e5e7eb', 'cor2' => '#09090b'],
        ['id' => 'av-pokebola', 'anime' => 'Pokémon', 'nome' => 'Pokébola', 'icone' => '🔴', 'preco' => 300, 'cor1' => '#ef4444', 'cor2' => '#f8fafc'],
        ['id' => 'av-pilar', 'anime' => 'Demon Slayer', 'nome' => 'Insígnia dos Hashira', 'icone' => '🗡️', 'preco' => 500, 'cor1' => '#22c55e', 'cor2' => '#0a0a0a'],
    ],
    'avatar_anime_preco' => 250,
    // Pacotes de moedas em dinheiro (Loja › Moedas), pelo Mercado Pago como o Passe premium. bonus = moedas a mais.
    'pacotes_moedas' => [
        ['id' => 'p1', 'nome' => 'Saquinho', 'icone' => '🪙', 'moedas' => 1000, 'bonus' => 0, 'preco' => 4.90],
        ['id' => 'p2', 'nome' => 'Bolsa', 'icone' => '💰', 'moedas' => 2500, 'bonus' => 250, 'preco' => 9.90, 'destaque' => true],
        ['id' => 'p3', 'nome' => 'Baú', 'icone' => '🧰', 'moedas' => 6000, 'bonus' => 1000, 'preco' => 19.90],
        ['id' => 'p4', 'nome' => 'Tesouro', 'icone' => '👑', 'moedas' => 13000, 'bonus' => 3000, 'preco' => 39.90],
    ],
    // ----- Sinergia: cartas do mesmo anime no deck -> % a mais em todos os atributos dessas cartas.
    // Regra do Tiago (10/12): só esses degraus. Anime: 3-5 cartas 1%, 6-11 cartas 2%, deck todo (12) 3%.
    'sinergia' => [3 => 1, 6 => 2, 12 => 3],  // cartas do mesmo anime no deck => bônus %
    // Coleções de desenhos animados (atalho "só desenhos" na regra de entrada dos chefes de evento)
    'desenhos' => ['Nickelodeon', 'Cartoon Network', 'Disney', 'Warner Bros.', 'Clássicos dos Anos 80'], // 12/12: coleções por estúdio
    'sinergia_grupo' => [3 => 1, 6 => 2],     // cartas do mesmo grupo (Akatsuki, Kage...) => bônus % para as cartas do grupo (6 ou mais = 2%)
    'sinergia_teto' => 5,                     // soma de anime + grupos numa carta nunca passa disso (%)
    // ----- Fusão (estrelas): 3 cartas iguais viram 1 de 1★, 3 de 1★ viram 1 de 2★... até 5★.
    // No banco o nível vai de 1 (carta normal, sem estrela) a 6 (5★). Cópias totais: 1★ = 3, 2★ = 9, 3★ = 27, 4★ = 81, 5★ = 243.
    'bonus_estrela' => 1,  // % em todos os atributos por estrela (5★ = +5%)
    'custo_estrela' => [2 => 2, 3 => 6, 4 => 18, 5 => 54, 6 => 162],  // repetidas gastas a mais para chegar a cada nível
    // Lendária, Mítica e Divina fundem de 2 em 2: 1★ = 2, 2★ = 4, 3★ = 8, 4★ = 16, 5★ = 32 cópias.
    'fusao_2em2' => ['lendaria', 'mitica', 'divina'],
    'custo_estrela_2em2' => [2 => 1, 3 => 2, 4 => 4, 5 => 8, 6 => 16],
    'estrelas_ia' => ['facil' => 1, 'normal' => 1, 'dificil' => 3],
    // ----- Álbum: completar todas as cartas de um anime paga moedas (por carta do álbum).
    'premio_album_por_carta' => 60,
    'premio_album_grupo_por_carta' => 20, // álbuns de grupo (Akatsuki...) e de arco: 20 moedas por carta
    'album_min_cartas' => 3,              // grupo/arco só vira álbum com 3 cartas ou mais
    // ----- Missões diárias: 3 sorteadas por dia para cada jogador + baú por completar as 3.
    'diarias_qtd' => 3,
    'diarias_bau' => 150,
    'diarias' => [   // [objetivo, meta, moedas, texto]
        ['jogar', 3, 60, 'Jogue 3 partidas'],
        ['vencer', 2, 100, 'Vença 2 partidas'],
        ['vencer_ia', 2, 80, 'Vença 2 Batalhas contra a IA'],
        ['vencer_dificil', 1, 150, 'Vença uma Batalha no difícil'],
        ['rodadas', 20, 80, 'Vença 20 rodadas'],
        ['usar_golpe', 4, 70, 'Use 4 golpes'],
        ['sinergia', 5, 70, 'Vença 5 rodadas com bônus de sinergia'],
        ['abrir_pacote', 1, 50, 'Abra 1 pacote'],
        ['jogar', 5, 90, 'Jogue 5 partidas'],
        ['vencer_online', 1, 100, 'Vença 1 partida online'],
        ['vencer_ranqueado', 1, 120, 'Vença 1 partida ranqueada'],
        ['vencer_historia', 1, 90, 'Vença 1 fase do Modo História'],
        ['usar_golpe', 8, 100, 'Use 8 golpes'],
        ['rodadas', 40, 120, 'Vença 40 rodadas'],
        ['evoluir', 1, 80, 'Faça 1 fusão de cartas'],
    ],
    // Missões da semana (viram na segunda-feira, Brasília): 4 sorteadas + baú da semana ao completar as 4.
    'semanais_qtd' => 4,
    'semanais_bau' => 300,
    'semanais' => [  // [objetivo, meta, moedas, texto]
        ['vencer', 15, 200, 'Vença 15 partidas'],
        ['jogar', 25, 180, 'Jogue 25 partidas'],
        ['vencer_online', 5, 250, 'Vença 5 partidas online'],
        ['vencer_dificil', 3, 220, 'Vença 3 Batalhas no difícil'],
        ['rodadas', 150, 200, 'Vença 150 rodadas'],
        ['usar_golpe', 30, 180, 'Use 30 golpes'],
        ['sinergia', 30, 180, 'Vença 30 rodadas com bônus de sinergia'],
        ['abrir_pacote', 5, 180, 'Abra 5 pacotes'],
        ['vencer_historia', 4, 220, 'Vença 4 fases do Modo História'],
        ['evoluir', 3, 180, 'Faça 3 fusões de cartas'],
    ],
    // Missões de nível: liberam quando o jogador chega ao nível; o progresso conta a partir daí.
    // [id, nível, objetivo, meta, moedas, raridade da carta de prêmio (ou null), texto]
    'missoes_nivel' => [
        ['n2', 2, 'vencer_ia', 3, 150, null, 'Vença 3 Batalhas contra a IA'],
        ['n3', 3, 'vencer_online', 1, 200, null, 'Vença sua 1ª partida online'],
        ['n4', 4, 'vencer_historia', 3, 200, 'rara', 'Vença 3 fases do Modo História'],
        ['n5', 5, 'evoluir', 1, 250, null, 'Faça sua 1ª fusão de cartas'],
        ['n6', 6, 'sinergia', 20, 250, null, 'Vença 20 rodadas com bônus de sinergia'],
        ['n8', 8, 'vencer_ranqueado', 5, 400, 'epica', 'Vença 5 partidas ranqueadas'],
        ['n10', 10, 'vencer_dificil', 5, 500, 'epica', 'Vença 5 Batalhas no difícil', 'av-veterano'],
        ['n12', 12, 'rodadas', 300, 600, null, 'Vença 300 rodadas'],
        ['n15', 15, 'vencer', 50, 800, 'lendaria', 'Vença 50 partidas'],
        ['n20', 20, 'vencer_ranqueado', 25, 1500, 'lendaria', 'Vença 25 partidas ranqueadas'],
        ['n25', 25, 'vencer', 150, 1800, null, 'Vença 150 partidas', 'av-lenda'],
        ['n30', 30, 'vencer_historia', 40, 2000, 'lendaria', 'Vença 40 fases do Modo História'],
        ['n35', 35, 'rodadas', 2000, 2500, null, 'Vença 2.000 rodadas'],
        ['n40', 40, 'vencer_ranqueado', 100, 3000, 'mitica', 'Vença 100 partidas ranqueadas', 'av-nivel-max'],
    ],
    'fuso' => 'America/Sao_Paulo',  // quando o dia "vira" para as missões diárias
    // Proteção das contas (lib/seguranca.php): senha errada demais bloqueia por alguns minutos; contas novas por endereço.
    // proxies: endereço do Cloudflare/nginx na frente do jogo (o endereço real vem no X-Forwarded-For). limite_*: pedidos à API a cada limite_seg segundos.
    'seguranca' => ['falhas_conta' => 5, 'falhas_ip' => 20, 'janela_min' => 15, 'cadastros_ip_hora' => 3,
        'proxies' => [], 'limite_seg' => 10, 'limite_conta' => 120, 'limite_ip' => 300],
    // Proteção contra trapaça (lib/seguranca.php e lib/partida.php):
    //   nivel_mercado: nível mínimo para usar Mercado e Trocas (contas falsas novas não passam moedas).
    //   dias_ligadas: contas que usaram o mesmo endereço nesse período não negociam entre si nem se enfrentam no Online (0 = desliga).
    //   mesmo_rival_dia: partidas por dia contra a MESMA pessoa no Online que valem moedas e pontos (as seguintes valem 0).
    //   desistencia_paga: desistir paga o prêmio de derrota? (false = não paga, evita "começa e desiste" para juntar moedas)
    'antitrapaca' => ['nivel_mercado' => 3, 'dias_ligadas' => 30, 'mesmo_rival_dia' => 5, 'desistencia_paga' => false],
    // Backup do banco (scripts/backup.php): pasta e quantos arquivos guardar.
    'backup' => ['pasta' => __DIR__ . '/backups', 'guardar' => 14],
    // Prêmio de login diário (lib/login_diario.php): um por dia, em sequência de 7. Perdeu um dia, volta ao dia 1.
    'login_diario' => [1 => ['moedas' => 40], 2 => ['moedas' => 50], 3 => ['moedas' => 60], 4 => ['moedas' => 80],
        5 => ['moedas' => 100], 6 => ['moedas' => 120], 7 => ['moedas' => 200, 'carta' => 'epica']],
    // Extras do login diário: a cada 'semana_especial' semanas seguidas sem faltar, o 7º dia dá uma carta melhor;
    // faltou só 1 dia, dá para 'recuperar' a sequência pagando moedas (1 vez a cada 'recuperar_dias' dias);
    // marcos pelo total de dias de login (não precisam ser seguidos).
    'login_diario_extra' => [
        'semana_especial' => 4, 'carta_especial' => 'lendaria',
        'recuperar' => 100, 'recuperar_dias' => 7,
        'marcos' => [
            30 => ['moedas' => 300],
            60 => ['moedas' => 400, 'carta' => 'epica'],
            100 => ['moedas' => 600, 'avatar' => 'av-fiel'],
            200 => ['moedas' => 1000, 'carta' => 'lendaria'],
            365 => ['moedas' => 2000, 'carta' => 'mitica'],
        ],
        'avatar' => ['avatar', 'av-fiel', 'Presença de Ferro', '📆', '#38bdf8', '#0c1a33'],
    ],
    // Passe de Iniciante (lib/iniciante.php): grátis, para contas novas, do nível 1 ao 'ate_nivel'. Cada etapa libera no
    // nível dela e tem missões de primeiros passos (moedas + XP ao resgatar); com todas resgatadas abre o baú da etapa.
    // A última etapa (formatura) pede o nível final e as etapas anteriores: dá moedas, o avatar e uma carta da raridade
    // 'carta_final' à escolha entre 3. Enquanto o passe está aberto e o jogador está abaixo do nível final, as partidas
    // dão 'bonus_xp' % a mais de XP. Contas que já estavam no nível final quando o passe chegou não entram.
    // Missão: [id, objetivo, meta, moedas, xp, texto, atalho]. Objetivos: os das missões (vencer_ia, abrir_pacote...),
    // mais 'tutorial' e 'mestre' (já feitos ou não), 'login' (dias de login diário no total) e 'deck' (salvar um deck).
    'iniciante' => [
        'ate_nivel' => 10, 'bonus_xp' => 50, 'carta_final' => 'lendaria', 'opcoes_final' => 3,
        'avatar' => ['avatar', 'av-aprendiz', 'Aprendiz Formado', '🎓', '#facc15', '#1e1b4b'],
        'etapas' => [
            1 => ['nome' => 'Boas-vindas', 'icone' => '👋', 'premio' => ['moedas' => 100], 'missoes' => [
                ['tutorial', 'tutorial', 1, 50, 30, 'Termine o Tutorial (partida guiada)', 'tutorial'],
                ['mestre', 'mestre', 1, 30, 20, 'Escolha sua carta Mestre de boas-vindas', 'lobby'],
                ['pacote1', 'abrir_pacote', 1, 40, 20, 'Abra seu 1º pacote na Loja', 'loja'],
            ]],
            2 => ['nome' => 'Primeira vitória', 'icone' => '🤖', 'premio' => ['moedas' => 150], 'missoes' => [
                ['batalha1', 'vencer_ia', 1, 50, 30, 'Vença 1 Batalha contra o computador', 'ia'],
                ['deck', 'deck', 1, 30, 20, 'Monte ou edite um deck em Meu deck', 'deck'],
                ['login1', 'login', 1, 30, 20, 'Pegue o prêmio do login diário', 'login'],
            ]],
            3 => ['nome' => 'Golpes e sinergia', 'icone' => '⚡', 'premio' => ['moedas' => 100, 'carta' => 'rara'], 'missoes' => [
                ['golpes3', 'usar_golpe', 3, 40, 30, 'Use 3 golpes nas partidas', 'ia'],
                ['sinergia5', 'sinergia', 5, 40, 30, 'Vença 5 rodadas com bônus de sinergia', 'deck'],
                ['vencer3', 'vencer', 3, 50, 30, 'Vença 3 partidas', 'ia'],
            ]],
            4 => ['nome' => 'Modo História', 'icone' => '📖', 'premio' => ['moedas' => 200], 'missoes' => [
                ['hist2', 'vencer_historia', 2, 60, 40, 'Vença 2 fases do Modo História', 'historia'],
                ['login3', 'login', 3, 50, 30, 'Pegue o prêmio do login diário em 3 dias', 'login'],
            ]],
            5 => ['nome' => 'Primeiro Online', 'icone' => '⚔️', 'premio' => ['moedas' => 150, 'carta' => 'epica'], 'missoes' => [
                ['online1', 'vencer_online', 1, 80, 50, 'Vença 1 partida Online (ranqueado ou casual)', 'online'],
                ['rodadas60', 'rodadas', 60, 60, 40, 'Vença 60 rodadas', 'ia'],
            ]],
            6 => ['nome' => 'Coleção', 'icone' => '📚', 'premio' => ['moedas' => 250], 'missoes' => [
                ['pacote3', 'abrir_pacote', 3, 60, 30, 'Abra 3 pacotes', 'loja'],
                ['fusao1', 'evoluir', 1, 60, 40, 'Faça sua 1ª fusão (3 cartas iguais viram 1★)', 'repetidas'],
            ]],
            7 => ['nome' => 'Rumo aos chefes', 'icone' => '🐉', 'premio' => ['moedas' => 250], 'missoes' => [
                ['hist5', 'vencer_historia', 5, 80, 50, 'Vença 5 fases do Modo História', 'historia'],
                ['vencer10', 'vencer', 10, 80, 50, 'Vença 10 partidas', 'ia'],
            ]],
            8 => ['nome' => 'Ranqueado', 'icone' => '🏆', 'premio' => ['moedas' => 150, 'carta' => 'epica'], 'missoes' => [
                ['rank2', 'vencer_ranqueado', 2, 100, 50, 'Vença 2 partidas ranqueadas', 'online'],
                ['golpes15', 'usar_golpe', 15, 60, 30, 'Use 15 golpes nas partidas', 'ia'],
            ]],
            9 => ['nome' => 'Desafio', 'icone' => '🔥', 'premio' => ['moedas' => 300], 'missoes' => [
                ['dificil1', 'vencer_dificil', 1, 100, 50, 'Vença 1 Batalha no difícil', 'ia'],
                ['login7', 'login', 7, 80, 40, 'Pegue o prêmio do login diário em 7 dias', 'login'],
            ]],
            10 => ['nome' => 'Formatura', 'icone' => '🎓', 'premio' => ['moedas' => 500, 'avatar' => 'av-aprendiz'], 'missoes' => []],
        ],
    ],
    'venda_repetida' => [          // moedas por carta repetida vendida
        'comum' => 5, 'incomum' => 12, 'rara' => 30, 'epica' => 80, 'lendaria' => 250, 'mitica' => 700, 'divina' => 2000,
    ],
    // Modo história: 12 combates por anime, em ordem: 11 duelos contra personagens do anime (sorteados para cada
    // jogador quando o anime tem mais cartas) e o chefe (a carta Mestre, na versão mais forte que existir). A 1ª vitória
    // em cada fase paga as moedas; vencer o chefe dá a carta básica dele. Estrelas: 'moedas_estrela' por estrela nova
    // além da 1ª; todas as estrelas do anime abrem o baú ('bau_anime').
    'historia' => [
        'fases' => [
            ['nome' => 'Duelo 1', 'nivel' => 'facil', 'moedas' => 20],
            ['nome' => 'Duelo 2', 'nivel' => 'facil', 'moedas' => 20],
            ['nome' => 'Duelo 3', 'nivel' => 'facil', 'moedas' => 25],
            ['nome' => 'Duelo 4', 'nivel' => 'normal', 'moedas' => 25],
            ['nome' => 'Duelo 5', 'nivel' => 'normal', 'moedas' => 30],
            ['nome' => 'Duelo 6', 'nivel' => 'normal', 'moedas' => 30],
            ['nome' => 'Duelo 7', 'nivel' => 'normal', 'moedas' => 35],
            ['nome' => 'Duelo 8', 'nivel' => 'normal', 'moedas' => 35],
            ['nome' => 'Duelo 9', 'nivel' => 'normal', 'moedas' => 40],
            ['nome' => 'Duelo 10', 'nivel' => 'dificil', 'moedas' => 45],
            ['nome' => 'Duelo 11', 'nivel' => 'dificil', 'moedas' => 50],
            ['nome' => 'Chefe', 'nivel' => 'dificil', 'moedas' => 150],
        ],
        'moedas_estrela' => 10,
        'bau_anime' => 200,
    ],
    // Tutorial: partida guiada curta contra o computador, com cartas escolhidas para ensinar.
    'tutorial' => ['rodadas' => 8, 'cartas' => 5, 'premio' => 200],
    // Anime da semana (troca toda segunda, horário de Brasília; o admin pode trocar na Loja).
    'destaque' => [
        'chance_pacotes' => 20,   // % de cada carta dos pacotes normais virar uma do anime (mesma raridade)
        'bonus_moedas' => 10,     // % a mais de moedas ao vencer com 3+ cartas do anime no deck
        'sem_repetir' => 10,      // não repete os animes das últimas 10 semanas
        'pacote' => [             // pacote temático, só durante a semana
            'preco' => 400, 'qtd_cartas' => 5, 'chance_anime' => 70, 'garantia' => 'rara',
            'chances' => ['comum' => 40, 'incomum' => 36, 'rara' => 18, 'epica' => 5, 'lendaria' => 0.85, 'mitica' => 0.13, 'divina' => 0.02],
        ],
    ],
    // Mercado e trocas entre jogadores (só cartas repetidas). Preço: do valor de venda acima até X vezes ele.
    // ----- Nível do jogador (XP por partida; Treino e Sala com amigo não dão). Do nível 1 ao 2: 100 XP; cada nível pede +50.
    'xp' => ['vitorias' => 30, 'derrotas' => 10, 'empates' => 20, 'base' => 100, 'aumento' => 50, 'premio_nivel' => 100, 'max' => 40],  // max = nível máximo
    // ----- Vários decks: espaços grátis, espaços extras comprados na Loja (preço sobe a cada um) e o máximo -----
    'decks' => ['espacos' => 5, 'max' => 10, 'preco' => 1000, 'preco_aumento' => 250],
    'mercado' => [
        'taxa' => 10,              // % que o jogo fica de cada venda
        'max_anuncios' => 10,      // anúncios abertos por jogador
        'max_trocas' => 10,        // propostas de troca esperando resposta
        'preco_max_vezes' => 20,   // preço máximo = 20x o valor de venda da raridade
        'moedas_troca_max' => 5000, // moedas extras que dá para pôr numa troca
    ],
    // Amigos: lista, convite direto para a Sala, quem está online e chat rápido (só frases prontas, sem texto livre).
    'amigos' => [
        'max' => 100,          // amigos por conta
        'online_seg' => 120,   // sem sinal há mais que isso = offline
        'convite_min' => 5,    // convite para a Sala vale por 5 minutos
        'chat_intervalo' => 2, // segundos entre mensagens do mesmo jogador
    ],
    'chat_rapido' => [
        '👋 Oi! Boa sorte!', '👍 Boa jogada!', '😮 Uau!', '🔥 Essa foi forte!', '😅 Ops...',
        '🤔 Hmm, deixa eu pensar...', '😎 Tá fácil!', '😭 Não acredito!', '⚡ Olha o golpe!', '🤝 Bom jogo!',
    ],
    // Passe da temporada: 100 níveis, trilha grátis e premium. Cada temporada tem um TEMA (rodízio da lista 'temas'):
    // nome, cores, animes em destaque (as cartas do passe saem deles) e 3 itens exclusivos [verso grátis, verso premium,
    // arena premium]. O premium é pago em dinheiro (Mercado Pago, ver 'pagamento') ou liberado pelo admin.
    // Prêmios: 'gratis'/'premium' = níveis com prêmio especial; os outros níveis dão as moedas da trilha.
    'passe' => [
        'niveis' => 100, 'pontos_nivel' => 50,
        'ganho' => ['vitorias' => 30, 'empates' => 20, 'derrotas' => 15],
        'moedas_gratis' => 20, 'moedas_premium' => 40,
        'gratis' => [10 => ['carta', 'rara'], 20 => ['carta', 'rara'], 25 => ['item', 3], 30 => ['carta', 'epica'], 40 => ['carta', 'rara'], 50 => ['item', 0],
            60 => ['carta', 'rara'], 70 => ['carta', 'epica'], 80 => ['carta', 'rara'], 90 => ['carta', 'epica'], 100 => ['carta', 'lendaria']],
        'premium' => [1 => ['moedas', 200], 5 => ['carta', 'epica'], 10 => ['carta', 'epica'], 15 => ['carta', 'rara'], 20 => ['carta', 'epica'],
            25 => ['carta', 'lendaria'], 30 => ['item', 1], 35 => ['carta', 'epica'], 40 => ['carta', 'epica'], 45 => ['carta', 'rara'],
            50 => ['carta', 'lendaria'], 55 => ['carta', 'epica'], 60 => ['carta', 'epica'], 65 => ['carta', 'rara'], 70 => ['carta', 'epica'],
            75 => ['carta', 'lendaria'], 80 => ['carta', 'epica'], 85 => ['carta', 'epica'], 90 => ['carta', 'lendaria'], 95 => ['carta', 'epica'],
            100 => ['item', 2], 99 => ['carta', 'mitica']],
        'temas' => [
            ['nome' => 'Caminho Ninja', 'icone' => '🍥', 'cor1' => '#f97316', 'cor2' => '#1c0a00',
                'animes' => ['Naruto Shippuden', 'Demon Slayer', 'Rurouni Kenshin', 'Jujutsu Kaisen'],
                'itens' => [['verso', 'passe-sakura', 'Pétalas de Sakura', '🌸', '#f9a8d4', '#4a0d2e'], ['verso', 'passe-raio', 'Raio Dourado', '⚡', '#facc15', '#1c1917'], ['arena', 'passe-lua', 'Lua Vermelha', '🌕', '#ef4444', '#140a1f'], ['avatar', 'av-passe-ninja', 'Bandana Ninja', '🍥', '#f97316', '#1c0a00']]],
            ['nome' => 'Mares e Piratas', 'icone' => '🏴‍☠️', 'cor1' => '#38bdf8', 'cor2' => '#082f49',
                'animes' => ['One Piece Dressrosa', 'Fairy Tail', 'Black Clover', 'Magi'],
                'itens' => [['verso', 'passe-onda', 'Grande Onda', '🌊', '#38bdf8', '#082f49'], ['verso', 'passe-ancora', 'Âncora Dourada', '⚓', '#fbbf24', '#0c1a33'], ['arena', 'passe-navio', 'Convés do Navio', '🚢', '#0ea5e9', '#0a1626'], ['avatar', 'av-passe-pirata', 'Bandeira Pirata', '🏴‍☠️', '#38bdf8', '#082f49']]],
            ['nome' => 'Guerreiros Lendários', 'icone' => '🐉', 'cor1' => '#facc15', 'cor2' => '#1c1917',
                'animes' => ['Dragon Ball', 'One Punch Man', 'Hokuto no Ken', 'Yu Yu Hakusho', 'Saint Seiya'],
                'itens' => [['verso', 'passe-dragao', 'Dragão Celeste', '🐉', '#34d399', '#052e1f'], ['verso', 'passe-punho', 'Punho Lendário', '👊', '#f87171', '#1f0a0a'], ['arena', 'passe-vulcao', 'Vulcão Ardente', '🌋', '#f97316', '#1f0a05'], ['avatar', 'av-passe-guerreiro', 'Aura de Guerreiro', '💥', '#facc15', '#1c1917']]],
            ['nome' => 'Mundos Sombrios', 'icone' => '🌑', 'cor1' => '#a78bfa', 'cor2' => '#140a1f',
                'animes' => ['Bleach', 'Tokyo Ghoul', 'Hellsing', 'Berserk', 'Chainsaw Man'],
                'itens' => [['verso', 'passe-caveira', 'Caveira Sombria', '💀', '#a78bfa', '#0f0a1a'], ['verso', 'passe-fenix', 'Fênix', '🔥', '#fb923c', '#2a0a0a'], ['arena', 'passe-cemiterio', 'Cemitério da Lua', '🪦', '#7c3aed', '#0a0612'], ['avatar', 'av-passe-sombra', 'Olhar Sombrio', '🌑', '#a78bfa', '#140a1f']]],
            ['nome' => 'Outro Mundo', 'icone' => '🌀', 'cor1' => '#34d399', 'cor2' => '#052e1f',
                'animes' => ['Re:Zero', 'Tensura', 'Overlord', 'Mushoku Tensei', 'Sword Art Online', 'KonoSuba'],
                'itens' => [['verso', 'passe-portal', 'Portal Arcano', '🌀', '#34d399', '#06201a'], ['verso', 'passe-neve', 'Floco de Neve', '❄️', '#bae6fd', '#0c1a33'], ['arena', 'passe-ceu', 'Céu Flutuante', '☁️', '#a5b4fc', '#111633'], ['avatar', 'av-passe-portal', 'Círculo Mágico', '🔮', '#34d399', '#052e1f']]],
            ['nome' => 'Heróis e Campeões', 'icone' => '🦸', 'cor1' => '#f472b6', 'cor2' => '#3b0a2a',
                'animes' => ['My Hero Academia', 'Haikyuu!!', 'Blue Lock', 'Kuroko no Basket', 'Assassination Classroom'],
                'itens' => [['verso', 'passe-estrela', 'Estrela do Herói', '⭐', '#fde047', '#3b0a2a'], ['verso', 'passe-trofeu', 'Troféu de Ouro', '🏅', '#fbbf24', '#1a1205'], ['arena', 'passe-estadio', 'Estádio Lotado', '🏟️', '#f472b6', '#1a0a14'], ['avatar', 'av-passe-heroi', 'Emblema de Herói', '🦸', '#f472b6', '#3b0a2a']]],
        ],
    ],
    // Pagamento em dinheiro (Passe premium) pelo Mercado Pago: Pix e cartão no Checkout do Mercado Pago. O jogo consulta
    // o pagamento pela API (não precisa de site público). O access_token fica no config.local.php, nunca no git:
    //   'pagamento' => ['access_token' => 'APP_USR-...'] + o resto daqui.
    'pagamento' => [
        'access_token' => '',
        'api' => 'https://api.mercadopago.com',
        'preco_passe' => 9.90,           // em reais
        'moeda' => 'BRL',
        'validade_min' => 60,            // minutos que um pedido de pagamento fica aberto
    ],
    // Torneios automáticos de fim de semana: um no SÁBADO e outro no DOMINGO, cada um num dia só. Chave de 16 (mata-mata).
    // Inscrição até 'inicio_hora' do dia (Brasília); as vagas que sobram viram rivais automáticos. Cada fase tem prazo
    // ('rodadas_ate' = hora do mesmo dia): quem não jogar até o prazo perde por W.O. As partidas são Online casual.
    // Prêmio: sai das inscrições de pessoas de verdade. 'premio_pct'% do total vira o prêmio (o resto some da economia),
    // com um mínimo garantido pelo jogo ('garantia'), dividido conforme 'divisao' (% do prêmio; 3 = cada semifinalista).
    'torneio' => [
        'vagas' => 16, 'inscricao' => 200, 'inicio_hora' => 14,
        'rodadas_ate' => [16, 18, 20, 22],   // oitavas até 16h, quartas 18h, semifinal 20h, final 22h
        'dias' => ['sab' => 'Sábado', 'dom' => 'Domingo'],
        'premio_pct' => 90, 'garantia' => 400,
        'divisao' => [1 => 50, 2 => 25, 3 => 12.5],  // campeão, vice, cada semifinalista
        'item_campeao' => ['verso', 'taca-torneio', 'Taça do Torneio', '🏆', '#fde047', '#3b0764'],
        'avatar_campeao' => ['avatar', 'av-campeao-torneio', 'Campeão do Torneio', '🏆', '#fde047', '#3b0764'],
        'pronto_seg' => 25,               // contra outra pessoa: os dois precisam estar prontos ao mesmo tempo
    ],
    // Campeonato semanal (lib/semanal.php). Segunda a sexta, das 19h às 22h, toda partida do Online (casual ou ranqueado)
    // vale 3 pontos na vitória e 1 no empate. Na sexta, os 128 melhores vão para o mata-mata: sábado em jogo único
    // (sorteio novo a cada fase) até sobrarem 8; domingo quartas, semifinal, final e 3º lugar em melhor de 3.
    'semanal' => [
        'ligado' => true,
        'dias' => [1, 2, 3, 4, 5],        // 1 = segunda ... 5 = sexta
        'hora_ini' => 19, 'hora_fim' => 22,
        'vagas' => 128,
        'folga_min' => 30,                // o sorteio sai 30 min depois do fim da sexta (partidas que começaram às 21h59 terminam)
        'sabado_horas' => [13, 15, 17, 19],  // hora de cada fase do sábado (usa as primeiras que precisar)
        'domingo_horas' => [14, 16, 18],     // quartas, semifinal, final + 3º lugar
        'lobby_min' => 10,                // o lobby do confronto abre 10 min antes da hora
        'tolerancia_min' => 30,           // até hora + 30 min os dois precisam estar no lobby; quem não estiver perde por W.O.
        'preparo_seg' => 120,             // os dois no lobby: a partida começa 2 min depois (tempo de escolher o deck)
        'serie_min' => 10,                // MD3: depois de cada partida, 10 min para os dois voltarem ao lobby
        'presenca_seg' => 20,             // está "no lobby" quem abriu a tela do campeonato nos últimos 20 s
        'premios' => ['campeao' => 5000, 'vice' => 2500, 'terceiro' => 1500, 'quarto' => 1000, 'quartas' => 500],
        'substitui_torneio' => true,      // desliga o torneio automático de sábado/domingo (os especiais do painel continuam)
        'substitui_campeonatos' => true,  // desliga o campeonato de pontos corridos do painel
    ],
];
if (is_file(__DIR__ . '/config.local.php')) {
    $config = array_replace($config, require __DIR__ . '/config.local.php');
}
// Testes (tests/guarda.php): com CARTAS_TESTE=1 no ambiente, o jogo usa o banco "<nome>_teste" e nunca o de verdade.
if (getenv('CARTAS_TESTE') === '1' && !str_ends_with((string)$config['db_nome'], '_teste')) {
    $config['db_nome'] .= '_teste';
}
if (str_ends_with((string)$config['db_nome'], '_teste')) {
    $config['pausa_ia'] = 0; // no banco de teste o computador joga na hora (testes rápidos)
}
return $config;
