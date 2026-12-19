<?php
// Painel, aba História: ajustar intro, derrota e regras de um anime (fica no banco por cima do data/historia.json),
// validar os campos e voltar ao padrão. Mexe em historia_ajustes e devolve como estava.
// Uso: php tests/historia_admin_test.php http://127.0.0.1:8099 (só em banco de teste)
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require_once __DIR__ . '/../lib/historia_admin.php';

$falhas = 0;
function ok(bool $c, string $msg): void
{
    global $falhas;
    echo ($c ? '  ok  ' : 'FALHOU ') . $msg . "\n";
    $falhas += $c ? 0 : 1;
}
function recusa(callable $f): bool
{
    try { $f(); return false; } catch (ErroJogo $e) { return true; }
}

$anime = 'Dragon Ball';
$antes = db()->query("SELECT dados FROM historia_ajustes WHERE anime = " . db()->quote($anime))->fetchColumn();
$orig = hist_dados($anime, true);
ok(count($orig['regras']) >= 1 && $orig['intro'] !== '', 'Dragon Ball existe no data/historia.json');
ok(count(ha_lista()['anime']) >= 70, 'a aba lista os animes da História');

ok(recusa(fn() => ha_salvar('Anime Que Não Existe', ['regras' => [['tipo' => 'energia', 'valor' => 0, 'nome' => 'Teste']]], 1)), 'anime desconhecido é recusado');
ok(recusa(fn() => ha_salvar($anime, ['regras' => [['tipo' => 'xyz', 'valor' => 1, 'nome' => 'Teste']]], 1)), 'tipo de regra inválido é recusado');
ok(recusa(fn() => ha_salvar($anime, ['regras' => [['tipo' => 'bonus', 'atributo' => '', 'valor' => 5, 'nome' => 'Teste']]], 1)), 'bônus sem atributo é recusado');
ok(recusa(fn() => ha_salvar($anime, ['regras' => [['tipo' => 'casa', 'valor' => 3.5, 'nome' => 'Teste']]], 1)), 'valor acima de 3% é recusado');
ok(recusa(fn() => ha_salvar($anime, ['regras' => []], 1)), 'sem regra é recusado');

ha_salvar($anime, ['intro' => 'Intro de teste.', 'derrota' => 'Derrota de teste.',
    'regras' => [['tipo' => 'bonus', 'atributo' => 'velocidade', 'valor' => 2.4, 'nome' => 'Teste ki']]], 1);
$h = hist_dados($anime);
ok($h['intro'] === 'Intro de teste.' && $h['derrota'] === 'Derrota de teste.', 'intro e derrota novas valem');
ok(count($h['regras']) === 1 && $h['regras'][0]['valor'] === 2.4 && $h['regras'][0]['atributo'] === 'velocidade', 'regra nova vale');
ok(in_array($anime, db()->query('SELECT anime FROM historia_ajustes')->fetchAll(PDO::FETCH_COLUMN), true), 'ajuste guardado no banco');

ha_padrao($anime);
ok(hist_dados($anime, true)['intro'] === $orig['intro'], 'voltar ao padrão restaura a intro do arquivo');

if ($antes !== false) {
    ha_salvar($anime, json_decode($antes, true), 1);
} else {
    db()->prepare('DELETE FROM historia_ajustes WHERE anime = ?')->execute([$anime]);
}
echo $falhas ? "\n$falhas falha(s).\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
