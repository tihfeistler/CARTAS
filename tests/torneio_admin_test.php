<?php
// Painel, aba Torneios: os dois torneios da semana, começar agora (só com torneio aberto ou em andamento) e
// as vagas em Configurações (só 4, 8, 16 ou 32). Cria um torneio de teste numa data futura e o apaga no fim.
// Uso: php tests/torneio_admin_test.php http://127.0.0.1:8099 (só em banco de teste)
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require_once __DIR__ . '/../lib/torneio_admin.php';
require_once __DIR__ . '/../lib/config_jogo.php';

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

$s = ta2_tela();
ok(count($s['torneios']) === 2 && $s['torneios'][0]['dia'] === 'Sábado' && $s['torneios'][1]['dia'] === 'Domingo', 'tela tem sábado e domingo');

db()->exec("INSERT INTO torneios (sabado, inicio, status) VALUES ('2099-01-02', " . (time() + 999999) . ", 'cancelado')");
$id = (int)db()->lastInsertId();
ok(recusa(fn() => ta2_comecar($id)), 'não começa torneio cancelado');
db()->prepare('DELETE FROM torneios WHERE id = ?')->execute([$id]);

ok(recusa(fn() => cj_salvar(['torneio.vagas' => 6], 1)), 'vagas 6 é recusado');
ok(recusa(fn() => cj_salvar(['torneio.vagas' => 64], 1)), 'vagas 64 é recusado (fora do limite)');
$antes = db()->query("SELECT COUNT(*) FROM config_jogo WHERE caminho = 'torneio.vagas'")->fetchColumn();
cj_salvar(['torneio.vagas' => 8], 1);
ok((int)cj_valores(true)['torneio.vagas'] === 8, 'vagas 8 vale (guardado no painel)');
cj_salvar(['torneio.vagas' => ''], 1);
ok(!array_key_exists('torneio.vagas', cj_valores(true)), 'vagas volta ao padrão (sai do painel)');
ok((int)db()->query("SELECT COUNT(*) FROM config_jogo WHERE caminho = 'torneio.vagas'")->fetchColumn() === (int)$antes, 'nada sobra no banco');

echo $falhas ? "\n$falhas falha(s).\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
