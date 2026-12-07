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
    'max_rodadas' => 80,           // depois disso vence quem tiver mais cartas
    'seg_por_jogada' => 25,        // tempo para escolher atributo no online
    'pausa_ia' => 2,               // segundos que o computador "pensa" antes de jogar
    'recompensas' => [
        'ia_facil' => [20, 5],      // [vitória, derrota]
        'ia_normal' => [40, 10],
        'ia_dificil' => [70, 15],
        'online' => [100, 25],
        'sala' => [0, 0],           // partida entre amigos: sem prêmio
    ],
    'venda_repetida' => [          // moedas por carta repetida vendida
        'comum' => 5, 'incomum' => 12, 'rara' => 30, 'epica' => 80, 'lendaria' => 250,
    ],
];
if (is_file(__DIR__ . '/config.local.php')) {
    $config = array_replace($config, require __DIR__ . '/config.local.php');
}
return $config;
