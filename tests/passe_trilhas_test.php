<?php
// Passe: prêmios por nível vindos do painel (temporadas.trilhas) valem por cima do config, e voltam ao config quando vazios.
// Mexe na temporada atual e devolve como estava. Uso: php tests/passe_trilhas_test.php http://127.0.0.1:8099
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require_once __DIR__ . '/../lib/temporada_admin.php';

$falhas = 0;
function ok(bool $c, string $msg): void
{
    global $falhas;
    echo ($c ? '  ok  ' : 'FALHOU ') . $msg . "\n";
    $falhas += $c ? 0 : 1;
}

$t = rq_temporada();
$tid = (int)$t['id'];
$antes = db()->query("SELECT trilhas FROM temporadas WHERE id = $tid")->fetchColumn();


$ta = ta_validar_trilhas(['niveis' => [[2, 'moedas:777', 'carta:lendaria'], [3, 'item:1', ''], [4, 'item:0', '']]]);
db()->prepare('UPDATE temporadas SET trilhas = ? WHERE id = ?')->execute([$ta, $tid]);
$pg = ps_premio('g', 2, $tid);
ok($pg['tipo'] === 'moedas' && $pg['moedas'] === 777, 'nível 2 grátis: 777 moedas do painel');
$pp = ps_premio('p', 2, $tid);
ok($pp['tipo'] === 'carta' && $pp['raridade'] === 'lendaria', 'nível 2 premium: carta lendária do painel');
ok(ps_trilhas($tid)['painel'] === true, 'a temporada usa a trilha do painel');
ok(ps_premio('g', 3, $tid)['tipo'] === 'item' || ps_premio('g', 3, $tid)['tipo'] === 'moedas', 'item do tema (ou moedas se o item estiver vazio)');
ok(ps_premio('g', 50, $tid)['tipo'] === 'moedas', 'nível sem prêmio no painel dá moedas padrão');

$linhas = ta_trilhas_painel($tid);
ok(count($linhas) === 3 && $linhas[0][0] === 2 && $linhas[0][1] === 'moedas:777', 'painel recebe as trilhas no formato da tela');

$bad = fn($in) => (function () use ($in) { try { ta_validar_trilhas($in); return false; } catch (ErroJogo $e) { return true; } })();
ok($bad(['niveis' => [[0, 'moedas:5', '']]]), 'nível 0 é recusado');
ok($bad(['niveis' => [[2, 'carta:inexistente', '']]]), 'raridade inválida é recusada');
ok($bad(['niveis' => [[2, 'item:9', '']]]), 'item fora de 1 a 4 é recusado');
ok(ta_validar_trilhas(['auto' => true]) === null, 'automático grava null (volta ao config)');

db()->prepare('UPDATE temporadas SET trilhas = ? WHERE id = ?')->execute([$antes, $tid]);
echo $falhas ? "\n$falhas falha(s).\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
