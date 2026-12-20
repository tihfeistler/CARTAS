<?php
// Volta o banco do jogo para um backup feito por scripts/backup.php.
// ATENÇÃO: troca TODO o banco pelo do arquivo (contas, moedas, cartas...). Antes de trocar, faz um backup do estado atual.
//
// Uso:  php scripts/restaurar.php backups/cartas-2026-12-10-0430.sql.gz          (mostra o que vai fazer e pede confirmação)
//       php scripts/restaurar.php backups/cartas-2026-12-10-0430.sql.gz --sim    (sem perguntar)
// No XAMPP: C:\xampp\php\php.exe C:\xampp\htdocs\cartas\scripts\restaurar.php C:\xampp\htdocs\cartas\backups\cartas-....sql.gz
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Só pela linha de comando.');
}
require __DIR__ . '/../lib/base.php';

$arq = null;
foreach (array_slice($argv, 1) as $a) {
    if ($a[0] !== '-') {
        $arq = $a;
    }
}
if (!$arq || !is_file($arq)) {
    fwrite(STDERR, "Diga qual arquivo restaurar. Os backups ficam em backups/. Exemplo:\n  php scripts/restaurar.php backups/cartas-2026-12-10-0430.sql.gz\n");
    exit(1);
}
$gz = gzopen($arq, 'rb');
$cabeca = (string)gzgets($gz);
// backups antigos ainda têm o nome antigo do jogo (Shonen Duel)
if (!str_starts_with($cabeca, '-- Backup do DeckVerso') && !str_starts_with($cabeca, '-- Backup do Shonen Duel')) {
    fwrite(STDERR, "Este arquivo não parece um backup do jogo.\n");
    exit(1);
}
// Confere se o arquivo chegou inteiro (a última linha marca o fim)
$fim = '';
while (($l = gzgets($gz)) !== false) {
    $fim = $l === "\n" ? $fim : $l;
}
if (trim($fim) !== '-- FIM DO BACKUP') {
    fwrite(STDERR, "O arquivo está incompleto (backup interrompido?). Nada foi mudado.\n");
    exit(1);
}
gzclose($gz);

echo 'Restaurar ' . basename($arq) . ' (' . trim(substr($cabeca, 3)) . ")\n";
echo "Isso TROCA o banco inteiro do jogo pelo do backup.\n";
if (!in_array('--sim', $argv, true)) {
    echo 'Digite SIM para continuar: ';
    if (trim((string)fgets(STDIN)) !== 'SIM') {
        echo "Cancelado. Nada foi mudado.\n";
        exit(0);
    }
}

// Guarda o estado atual antes de trocar (dá para desfazer a restauração)
echo "Fazendo um backup do estado atual antes...\n";
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/backup.php'), $cod);
if ($cod !== 0) {
    fwrite(STDERR, "O backup de segurança falhou. Nada foi mudado.\n");
    exit(1);
}

$pdo = db();
$gz = gzopen($arq, 'rb');
$cmd = '';
$n = 0;
// Cada comando termina numa linha que acaba em ";" (os textos do backup nunca têm quebra de linha de verdade).
while (($l = gzgets($gz)) !== false) {
    if ($cmd === '' && (str_starts_with($l, '--') || trim($l) === '')) {
        continue;
    }
    $cmd .= $l;
    if (str_ends_with(rtrim($l), ';')) {
        $pdo->exec($cmd);
        $cmd = '';
        if (++$n % 200 === 0) {
            echo '.';
        }
    }
}
gzclose($gz);
echo "\nPronto: $n comandos. Rode o instalar.php se o backup for de uma versão mais antiga do jogo.\n";
