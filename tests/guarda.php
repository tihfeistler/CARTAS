<?php
// Trava dos testes: eles criam contas, apagam o campeonato da semana, desativam cartas e mexem no banco direto.
// Por isso só rodam num banco de TESTE (nome terminando em "_teste") e contra um servidor que usa esse banco.
//
// Jeito fácil: php tests/rodar.php   (cria/atualiza o banco cartas_teste, liga um servidor de teste e roda tudo)
// À mão:  CARTAS_TESTE=1 php instalar.php
//         CARTAS_TESTE=1 php -S 127.0.0.1:8099          (no Windows: set CARTAS_TESTE=1 antes de cada comando)
//         CARTAS_TESTE=1 php tests/api_test.php http://127.0.0.1:8099
// Com CARTAS_TESTE=1 o config.php usa o banco "<db_nome>_teste". Outra opção é uma cópia do jogo com
// 'db_nome' => 'cartas_teste' no config.local.php dela.
if (PHP_SAPI !== 'cli') {
    exit('Só pela linha de comando.');
}

(function () {
    $c = require __DIR__ . '/../config.php';
    $parar = function (string $msg) {
        fwrite(STDERR, "\nTESTE NÃO RODOU: $msg\nVeja como rodar no começo de tests/guarda.php (ou use: php tests/rodar.php).\n\n");
        exit(2);
    };
    if (!str_ends_with((string)$c['db_nome'], '_teste')) {
        $parar("o banco configurado é \"{$c['db_nome']}\", e os testes só rodam num banco que termina em _teste.");
    }
    // O teste fala com um servidor? Então o servidor também precisa estar no banco de teste.
    global $argv;
    $url = null;
    foreach (array_slice($argv ?? [], 1) as $a) {
        if (preg_match('#^https?://#', (string)$a)) {
            $url = rtrim((string)$a, '/');
        }
    }
    $script = (string)@file_get_contents((string)(get_included_files()[0] ?? ''));
    if ($url === null && preg_match('/curl_init|chamar\(/', $script)) {
        $url = 'http://127.0.0.1:8099';
    }
    if ($url === null) {
        return;
    }
    $ch = curl_init("$url/api/conta.php?acao=eu");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_NOBODY => false, CURLOPT_TIMEOUT => 10]);
    $resp = (string)curl_exec($ch);
    if ($resp === '') {
        $parar("o servidor $url não respondeu. Ligue o servidor de teste primeiro.");
    }
    if (!preg_match('/^X-Cartas-Teste:\s*1/mi', $resp)) {
        $parar("o servidor $url não está usando um banco de teste (ele é o jogo de verdade?).");
    }
})();
