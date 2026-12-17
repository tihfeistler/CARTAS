<?php
// Roda os testes no banco de TESTE, sem tocar no jogo de verdade:
//   php tests/rodar.php                 todos (menos o de carga)
//   php tests/rodar.php api mercado     só esses (nome sem _test.php)
//   php tests/rodar.php --carga         todos e também o teste de carga
// O que faz: com CARTAS_TESTE=1 o config.php troca o banco para "<db_nome>_teste"; o instalar.php cria ou atualiza esse
// banco; um servidor PHP de teste sobe na porta 8099 só para isso; cada teste roda; no fim o servidor é desligado.
// No Windows (XAMPP), rode pelo Prompt de Comando na pasta do jogo: C:\xampp\php\php.exe tests\rodar.php
if (PHP_SAPI !== 'cli') {
    exit('Só pela linha de comando.');
}
$raiz = dirname(__DIR__);
$php = PHP_BINARY;
$porta = 8099;
$url = "http://127.0.0.1:$porta";
$env = array_merge(getenv(), ['CARTAS_TESTE' => '1', 'PHP_CLI_SERVER_WORKERS' => '8']);
putenv('CARTAS_TESTE=1');

$args = array_slice($argv, 1);
$carga = in_array('--carga', $args, true);
$nomes = array_values(array_filter($args, fn($a) => $a !== '--carga'));
$testes = $nomes ? array_map(fn($n) => "$raiz/tests/" . preg_replace('/(_test)?(\.php)?$/', '', $n) . '_test.php', $nomes)
    : glob("$raiz/tests/*_test.php");
if (!$carga && !$nomes) {
    $testes = array_values(array_filter($testes, fn($t) => basename($t) !== 'carga_test.php'));
}

$rodar = function (array $cmd, ?string $log = null) use ($env, $raiz): int {
    $saida = $log ? ['file', $log, 'w'] : STDOUT;
    $p = proc_open($cmd, [0 => ['pipe', 'r'], 1 => $saida, 2 => $saida], $pipes, $raiz, $env);
    fclose($pipes[0]);
    return proc_close($p);
};

echo "Preparando o banco de teste...\n";
if ($rodar([$php, "$raiz/instalar.php"], sys_get_temp_dir() . '/cartas_instalar_teste.log') !== 0) {
    exit("O instalar.php falhou no banco de teste. Veja " . sys_get_temp_dir() . "/cartas_instalar_teste.log\n");
}
echo "Ligando o servidor de teste em $url...\n";
$servidor = proc_open([$php, '-S', "127.0.0.1:$porta", '-t', $raiz], [0 => ['pipe', 'r'], 1 => ['file', sys_get_temp_dir() . '/cartas_servidor_teste.log', 'w'],
    2 => ['file', sys_get_temp_dir() . '/cartas_servidor_teste.log', 'a']], $pipes, $raiz, $env);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $porta); $i++) {
    usleep(100000);
}

$falhou = [];
$inicio = time();
foreach ($testes as $t) {
    if (!is_file($t)) {
        echo "?? " . basename($t) . " não existe\n";
        $falhou[] = basename($t);
        continue;
    }
    $log = sys_get_temp_dir() . '/cartas_' . basename($t, '.php') . '.log';
    $cod = $rodar([$php, $t, $url], $log);
    $txt = (string)file_get_contents($log);
    $ok = substr_count($txt, '  ok  ');
    $erros = preg_match_all('/FALHOU|Fatal error|Uncaught/', $txt);
    $bom = $cod === 0 && $erros === 0;
    printf("%s %-28s %3d ok%s\n", $bom ? 'OK  ' : 'FALHA', basename($t, '.php'), $ok, $bom ? '' : "  (veja $log)");
    if (!$bom) {
        $falhou[] = basename($t);
    }
}
proc_terminate($servidor);
proc_close($servidor);
printf("\n%d teste(s) em %d s. %s\n", count($testes), time() - $inicio, $falhou ? 'Falharam: ' . implode(', ', $falhou) : 'Tudo certo.');
exit($falhou ? 1 : 0);
