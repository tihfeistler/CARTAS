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
    'cartas_iniciais' => 15,        // cartas comuns/incomuns ganhas no cadastro
    'tamanho_deck' => 12,
    'max_mestras_deck' => 1,
    'max_rodadas' => 30,           // depois disso vence quem tiver mais cartas
    // Energia: +1 a cada N rodadas para os dois; quem perde X rodadas seguidas ganha +1 extra a cada derrota seguida
    // a partir da X-ésima (2ª, 3ª, 4ª...). Vencer uma rodada zera a sequência. Empate não muda a sequência.
    'energia_cada' => 2,
    'energia_sequencia' => 2,
    'seg_por_jogada' => 25,        // tempo para escolher atributo no online
    'pausa_ia' => 2,               // segundos que o computador "pensa" antes de jogar
    'recompensas' => [
        'ia_facil' => [20, 5],      // [vitória, derrota]
        'ia_normal' => [40, 10],
        'ia_dificil' => [70, 15],
        'online' => [100, 25],
        'sala' => [0, 0],           // partida entre amigos: sem prêmio
    ],
    // ----- Visual (não muda o jogo): arenas = fundo da partida; versos = costas das cartas. Imagens opcionais em img/arenas e img/versos.
    // preco 0 = liberado para todos desde o início; os outros são comprados na Loja.
    'arenas' => [
        ['id' => 'vulcao', 'nome' => 'Vulcão', 'icone' => '🌋', 'preco' => 0],
        ['id' => 'biblioteca', 'nome' => 'Biblioteca Antiga', 'icone' => '📚', 'preco' => 0],
        ['id' => 'cidade', 'nome' => 'Telhados da Cidade', 'icone' => '🌃', 'preco' => 0],
        ['id' => 'coliseu', 'nome' => 'Coliseu', 'icone' => '🏟️', 'preco' => 300],
        ['id' => 'desfiladeiro', 'nome' => 'Desfiladeiro dos Ventos', 'icone' => '🌪️', 'preco' => 300],
        ['id' => 'cachoeira', 'nome' => 'Cachoeira Sagrada', 'icone' => '🏞️', 'preco' => 300],
        ['id' => 'fortaleza', 'nome' => 'Fortaleza de Gelo', 'icone' => '🏔️', 'preco' => 400],
        ['id' => 'templo', 'nome' => 'Templo Celestial', 'icone' => '⛩️', 'preco' => 500],
        ['id' => 'lua', 'nome' => 'Lua Vermelha', 'icone' => '🌕', 'preco' => 600],
    ],
    'arena_troca' => 10,  // com "Aleatória", o fundo troca a cada 10 rodadas
    'versos' => [
        ['id' => 'classico', 'nome' => 'Clássico', 'icone' => '🎴', 'preco' => 0],
        ['id' => 'chamas', 'nome' => 'Chamas', 'icone' => '🔥', 'preco' => 0],
        ['id' => 'sakura', 'nome' => 'Sakura', 'icone' => '🌸', 'preco' => 200],
        ['id' => 'oceano', 'nome' => 'Oceano', 'icone' => '🌊', 'preco' => 200],
        ['id' => 'ninja', 'nome' => 'Ninja', 'icone' => '🥷', 'preco' => 300],
        ['id' => 'trovao', 'nome' => 'Trovão', 'icone' => '⚡', 'preco' => 300],
        ['id' => 'galaxia', 'nome' => 'Galáxia', 'icone' => '🌌', 'preco' => 400],
        ['id' => 'dragao', 'nome' => 'Dragão Dourado', 'icone' => '🐉', 'preco' => 800],
    ],
    // ----- Sinergia: cartas do mesmo anime no deck -> % a mais em todos os atributos dessas cartas.
    'sinergia' => [2 => 3, 3 => 6, 4 => 9, 5 => 12],   // quantidade no deck => bônus (5 ou mais = 12%)
    // ----- Estrelas: repetidas evoluem a carta (1 a 5 estrelas), +% em todos os atributos por estrela acima de 1.
    'bonus_estrela' => 2,
    'custo_estrela' => [2 => 1, 3 => 2, 4 => 3, 5 => 4],  // cópias repetidas gastas para chegar a cada nível
    'estrelas_ia' => ['facil' => 1, 'normal' => 1, 'dificil' => 3],
    // ----- Álbum: completar todas as cartas de um anime paga moedas (por carta do álbum).
    'premio_album_por_carta' => 60,
    // ----- Missões diárias: 3 sorteadas por dia para cada jogador + baú por completar as 3.
    'diarias_qtd' => 3,
    'diarias_bau' => 150,
    'diarias' => [   // [objetivo, meta, moedas, texto]
        ['jogar', 3, 60, 'Jogue 3 partidas'],
        ['vencer', 2, 100, 'Vença 2 partidas'],
        ['vencer_ia', 2, 80, 'Vença o computador 2 vezes'],
        ['vencer_dificil', 1, 150, 'Vença o computador no difícil'],
        ['rodadas', 20, 80, 'Vença 20 rodadas'],
        ['usar_golpe', 4, 70, 'Use 4 golpes'],
        ['sinergia', 5, 70, 'Vença 5 rodadas com bônus de sinergia'],
        ['abrir_pacote', 1, 50, 'Abra 1 pacote'],
    ],
    'fuso' => 'America/Sao_Paulo',  // quando o dia "vira" para as missões diárias
    'venda_repetida' => [          // moedas por carta repetida vendida
        'comum' => 5, 'incomum' => 12, 'rara' => 30, 'epica' => 80, 'lendaria' => 250,
    ],
];
if (is_file(__DIR__ . '/config.local.php')) {
    $config = array_replace($config, require __DIR__ . '/config.local.php');
}
return $config;
