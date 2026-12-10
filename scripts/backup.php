<?php
// Backup do banco do jogo: grava backups/cartas-AAAA-MM-DD-HHMM.sql.gz e apaga os mais velhos (guarda 14, config 'backup').
// Feito em PHP puro (não precisa do mysqldump) e com uma "foto" consistente do banco: dá para rodar com gente jogando.
//
// Uso:  php scripts/backup.php                 (no XAMPP: C:\xampp\php\php.exe C:\xampp\htdocs\cartas\scripts\backup.php)
//       php scripts/backup.php --imagens       (também guarda as imagens enviadas: img/ vira backups/imagens-....zip)
// Todo dia sozinho: scripts\backup.bat no Agendador de Tarefas do Windows, ou no servidor Linux (crontab -e):
//       30 4 * * * php /caminho/do/jogo/scripts/backup.php
// Para voltar um backup: php scripts/restaurar.php backups/cartas-....sql.gz
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Só pela linha de comando.');
}
require __DIR__ . '/../lib/base.php';

$cfg = (config('backup') ?? []) + ['pasta' => __DIR__ . '/../backups', 'guardar' => 14];
$pasta = rtrim((string)$cfg['pasta'], '/\\');
foreach ($argv as $a) {
    if (str_starts_with($a, '--pasta=')) { // usado pelos testes
        $pasta = rtrim(substr($a, 8), '/\\');
    }
}
if (!is_dir($pasta) && !mkdir($pasta, 0750, true)) {
    fwrite(STDERR, "Não consegui criar a pasta $pasta\n");
    exit(1);
}
// A pasta de backups nunca pode ser aberta pelo navegador.
if (!is_file("$pasta/.htaccess")) {
    file_put_contents("$pasta/.htaccess", "# Backups do banco: nunca pelo navegador.\nRequire all denied\n");
}

$inicio = microtime(true);
$nome = 'cartas-' . date('Y-m-d-Hi');
$arq = "$pasta/$nome.sql.gz";
$n = 1;
while (file_exists($arq)) { // dois backups no mesmo minuto
    $arq = "$pasta/$nome-" . (++$n) . '.sql.gz';
}
$tmp = "$arq.parcial";
$gz = gzopen($tmp, 'wb6');
if (!$gz) {
    fwrite(STDERR, "Não consegui escrever $tmp\n");
    exit(1);
}

$pdo = db();
$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false); // tabela grande não enche a memória
$pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
$pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT'); // foto do banco neste instante

$banco = (string)config('db_nome');
gzwrite($gz, "-- Backup do Duelo de Cartas, banco `$banco`, " . date('d/m/Y H:i:s') . "\n"
    . "-- Restaurar: php scripts/restaurar.php " . basename($arq) . "\n"
    . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET UNIQUE_CHECKS = 0;\n\n");

$tabelas = [];
$st = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
foreach ($st->fetchAll(PDO::FETCH_NUM) as $l) {
    $tabelas[] = $l[0];
}
$total = 0;
foreach ($tabelas as $t) {
    $cria = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
    gzwrite($gz, "DROP TABLE IF EXISTS `$t`;\n$cria;\n");
    if ($t === 'limites') { // contador de pedidos: não precisa guardar
        gzwrite($gz, "\n");
        continue;
    }
    // Quais colunas são números (vão sem aspas) e quais são binárias (vão em hexadecimal)
    $tipos = [];
    foreach ($pdo->query("SHOW COLUMNS FROM `$t`")->fetchAll() as $c) {
        $tp = strtolower((string)$c['Type']);
        $tipos[$c['Field']] = preg_match('/^(tinyint|smallint|mediumint|int|bigint|decimal|float|double)/', $tp) ? 'n'
            : (preg_match('/(blob|binary)/', $tp) ? 'b' : 's');
    }
    $q = $pdo->query("SELECT * FROM `$t`");
    $lote = [];
    $cols = null;
    while ($l = $q->fetch(PDO::FETCH_ASSOC)) {
        $cols ??= '(`' . implode('`, `', array_keys($l)) . '`)';
        $vals = [];
        foreach ($l as $k => $v) {
            $vals[] = $v === null ? 'NULL' : ($tipos[$k] === 'n' ? (string)$v : ($tipos[$k] === 'b' ? '0x' . bin2hex((string)$v) : $pdo->quote((string)$v)));
        }
        $lote[] = '(' . implode(',', $vals) . ')';
        $total++;
        if (count($lote) >= 200) {
            gzwrite($gz, "INSERT INTO `$t` $cols VALUES\n" . implode(",\n", $lote) . ";\n");
            $lote = [];
        }
    }
    $q->closeCursor();
    if ($lote) {
        gzwrite($gz, "INSERT INTO `$t` $cols VALUES\n" . implode(",\n", $lote) . ";\n");
    }
    gzwrite($gz, "\n");
}
$pdo->exec('COMMIT');
gzwrite($gz, "SET FOREIGN_KEY_CHECKS = 1;\nSET UNIQUE_CHECKS = 1;\n-- FIM DO BACKUP\n");
gzclose($gz);
rename($tmp, $arq);

$extra = '';
if (in_array('--imagens', $argv, true)) {
    if (!class_exists('ZipArchive')) {
        $extra = "\nImagens: o PHP não tem ZipArchive (no XAMPP, ligue extension=zip no php.ini).";
    } else {
        $zipArq = "$pasta/imagens-" . date('Y-m-d-Hi') . '.zip';
        $zip = new ZipArchive();
        $zip->open($zipArq, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $raiz = realpath(__DIR__ . '/../img');
        $qt = 0;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile()) {
                $zip->addFile($f->getPathname(), 'img/' . str_replace('\\', '/', substr($f->getPathname(), strlen($raiz) + 1)));
                $qt++;
            }
        }
        $zip->close();
        $extra = "\nImagens: $qt arquivo(s) em " . basename($zipArq) . '.';
    }
}

// Apaga os mais velhos, guardando os N mais novos de cada tipo
$guardar = max(1, (int)$cfg['guardar']);
foreach (['cartas-*.sql.gz', 'imagens-*.zip'] as $padrao) {
    $lista = glob("$pasta/$padrao") ?: [];
    usort($lista, fn($a, $b) => filemtime($b) <=> filemtime($a) ?: strcmp($b, $a));
    foreach (array_slice($lista, $guardar) as $velho) {
        @unlink($velho);
    }
}

// Aproveita a rotina diária para conferir pagamentos devolvidos (estornos) no Mercado Pago.
try {
    require_once __DIR__ . '/../lib/pagamento.php';
    if (pg_configurado() && !in_array('--sem-estornos', $argv, true)) {
        $e = pg_conferir_estornos();
        $extra .= $e ? "\nEstornos: " . count($e) . ' compra(s) devolvida(s); moedas ou premium retirados (veja Admin > Passe e compras).' : '';
    }
} catch (Throwable $e) {
    $extra .= "\nEstornos: não deu para conferir agora (" . $e->getMessage() . ').';
}

printf("Backup pronto: %s (%d tabelas, %d linhas, %.1f KB, %.1f s).%s\n",
    $arq, count($tabelas), $total, filesize($arq) / 1024, microtime(true) - $inicio, $extra);
