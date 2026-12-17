<?php
// Atualizações agendadas: criar, planejar mudanças de cartas, publicar o aviso, jogadores veem as notas, a data chega
// e as mudanças entram sozinhas (e no histórico de ajustes), aplicar agora, cancelar. No fim desfaz e apaga tudo.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/atualizacoes_test.php http://127.0.0.1:8099
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8099', '/');
$falhas = 0;
function ok(bool $c, string $msg): void
{
    global $falhas;
    echo ($c ? '  ok  ' : 'FALHOU ') . $msg . "\n";
    $falhas += $c ? 0 : 1;
}
function chamar(string $jar, string $arq, string $acao, ?array $dados = null, array $get = []): array
{
    global $base;
    $ch = curl_init("$base/api/$arq.php?acao=$acao" . ($get ? '&' . http_build_query($get) : ''));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar]);
    if ($dados !== null) {
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($dados),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Cartas: 1']]);
    }
    $r = json_decode((string)curl_exec($ch), true) ?? ['ok' => false, 'erro' => 'sem JSON'];
    unset($ch);
    return $r;
}
function valores(string $id): array
{
    $st = db()->prepare('SELECT valores, habilidade FROM cartas WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    return ['v' => json_decode($r['valores'], true), 'h' => json_decode((string)$r['habilidade'], true)];
}

$s = substr((string)(int)(microtime(true) * 10), -7);
$adm = tempnam(sys_get_temp_dir(), 'jar');
$jog = tempnam(sys_get_temp_dir(), 'jar');
chamar($adm, 'conta', 'cadastro', ['nome' => "At$s", 'email' => "at$s@teste.com", 'senha' => 'segredo1']);
chamar($jog, 'conta', 'cadastro', ['nome' => "Atb$s", 'email' => "atb$s@teste.com", 'senha' => 'segredo1']);
exec('php ' . escapeshellarg(__DIR__ . '/../instalar.php') . ' ' . escapeshellarg("admin=At$s"));

// cartas ativas com golpe, sem ajuste anterior
$livres = db()->query("SELECT id FROM cartas WHERE ativa = 1 AND JSON_EXTRACT(habilidade, '$.valor') > 0
    AND id NOT IN (SELECT carta_id FROM carta_ajustes) AND id NOT IN (SELECT carta_id FROM atualizacao_itens) ORDER BY id LIMIT 3")->fetchAll(PDO::FETCH_COLUMN);
[$id, $id2, $id3] = $livres;
$orig = valores($id);
$v0 = (int)$orig['v']['forca'];
$novo = $v0 > 50 ? $v0 - 4 : $v0 + 4;
$g0 = (int)$orig['h']['valor'];
$gNovo = $g0 > 1 ? $g0 - 1 : 2;
$criadas = [];

ok(!chamar($jog, 'admin', 'atu_criar', ['titulo' => 'x', 'notas' => '', 'vigor' => time() + 3600])['ok'], 'conta comum não cria atualização');
ok(!chamar($adm, 'admin', 'atu_criar', ['titulo' => 'Velha', 'notas' => '', 'vigor' => time() - 7200])['ok'], 'data no passado é recusada');
ok(!chamar($adm, 'admin', 'atu_criar', ['titulo' => '  ', 'notas' => '', 'vigor' => time() + 3600])['ok'], 'sem título é recusada');
$r = chamar($adm, 'admin', 'atu_criar', ['titulo' => "Equilíbrio $s", 'notas' => '', 'vigor' => time() + 3 * 86400]);
$aid = (int)$r['id'];
$criadas[] = $aid;
$a = array_values(array_filter($r['atualizacoes'], fn($x) => $x['id'] === $aid))[0];
ok($r['ok'] && $a['status'] === 'rascunho', 'cria como rascunho');
$pub = chamar($jog, 'extras', 'atualizacoes', null);
ok($pub['ok'] && !in_array($aid, array_column($pub['proximas'], 'id'), true), 'rascunho não aparece para os jogadores');
ok(!chamar($adm, 'admin', 'atu_status', ['id' => $aid, 'status' => 'agendada'])['ok'], 'não publica sem mudanças');

// Planejar mudanças: não mexe na carta antes da data
$r = chamar($adm, 'admin', 'atu_planejar', ['id' => $aid, 'carta' => $id, 'valores' => ['forca' => $novo, 'golpe_valor' => $gNovo], 'motivo' => 'vence demais']);
ok($r['ok'] && $r['mudou'] === 2, 'planeja Força e golpe da carta');
ok((int)valores($id)['v']['forca'] === $v0, 'a carta ainda não mudou');
ok(!chamar($adm, 'admin', 'atu_planejar', ['id' => $aid, 'carta' => $id, 'valores' => ['forca' => 0]])['ok'], 'limite dos atributos vale no planejamento');
chamar($adm, 'admin', 'atu_planejar', ['id' => $aid, 'carta' => $id, 'valores' => ['forca' => $v0]]); // igual ao atual: tira a mudança
$r = chamar($adm, 'admin', 'ajustes', null, ['carta' => $id]);
$pl = $r['atualizacoes']['planejado'];
ok(count($pl) === 1 && $pl[0]['campo'] === 'golpe_valor' && in_array($aid, array_column($r['atualizacoes']['abertas'], 'id'), true), 'painel da carta mostra o planejado e as atualizações abertas');
chamar($adm, 'admin', 'atu_planejar', ['id' => $aid, 'carta' => $id, 'valores' => ['forca' => $novo], 'motivo' => 'vence demais']);
chamar($adm, 'admin', 'atu_planejar', ['id' => $aid, 'carta' => $id2, 'valores' => ['velocidade' => 50]]);
$r = chamar($adm, 'admin', 'atualizacoes', null);
$a = array_values(array_filter($r['atualizacoes'], fn($x) => $x['id'] === $aid))[0];
ok(count($a['itens']) === 3, '3 mudanças em 2 cartas');
$item2 = array_values(array_filter($a['itens'], fn($i) => $i['carta'] === $id2))[0]['id'];
chamar($adm, 'admin', 'atu_tirar', ['item' => $item2]);
$a = array_values(array_filter(chamar($adm, 'admin', 'atualizacoes', null)['atualizacoes'], fn($x) => $x['id'] === $aid))[0];
ok(count($a['itens']) === 2, 'tira uma mudança');

// Publicar o aviso
ok(!chamar($adm, 'admin', 'atu_status', ['id' => $aid, 'status' => 'agendada'])['ok'], 'não publica sem notas');
$vigor = time() + 2 * 86400;
chamar($adm, 'admin', 'atu_editar', ['id' => $aid, 'titulo' => "Equilíbrio $s", 'notas' => "A Força caiu porque vencia demais.\nO golpe também.", 'vigor' => $vigor]);
$r = chamar($adm, 'admin', 'atu_status', ['id' => $aid, 'status' => 'agendada']);
ok($r['ok'], 'publica o aviso');
$pub = chamar($jog, 'extras', 'atualizacoes', null);
$p = array_values(array_filter($pub['proximas'], fn($x) => $x['id'] === $aid))[0] ?? null;
ok($p && count($p['itens']) === 2 && str_contains($p['notas'], 'vencia demais') && $p['vigor'] === $vigor && $p['segundos'] > 86400, 'jogador vê as notas, as mudanças e quanto falta');
$nov = chamar($jog, 'extras', 'novidades', null);
ok(($nov['atualizacao']['id'] ?? 0) === $aid && $nov['atualizacao']['status'] === 'agendada' && $nov['atualizacao']['cartas'] === 1, 'Início avisa a atualização chegando');

// A data chega: a primeira requisição aplica
db()->prepare('UPDATE atualizacoes SET vigor = ? WHERE id = ?')->execute([time() - 1, $aid]);
$nov = chamar($jog, 'extras', 'novidades', null);
$v = valores($id);
ok((int)$v['v']['forca'] === $novo && (int)$v['h']['valor'] === $gNovo, 'na data, a carta muda sozinha');
ok(($nov['atualizacao']['status'] ?? '') === 'aplicada', 'Início mostra a atualização nova em vigor');
$aj = db()->query("SELECT * FROM carta_ajustes WHERE atualizacao_id = $aid ORDER BY id")->fetchAll();
$ajF = array_values(array_filter($aj, fn($x) => $x['campo'] === 'forca'))[0] ?? [];
ok(count($aj) === 2 && (int)($ajF['antes'] ?? -1) === $v0 && (int)$ajF['depois'] === $novo && str_contains($ajF['motivo'], "Equilíbrio $s"), 'as mudanças entram no histórico de ajustes');
$pub = chamar($jog, 'extras', 'atualizacoes', null);
ok(in_array($aid, array_column($pub['aplicadas'], 'id'), true) && !in_array($aid, array_column($pub['proximas'], 'id'), true), 'nas notas, passa para "já em vigor"');
ok(!chamar($adm, 'admin', 'atu_planejar', ['id' => $aid, 'carta' => $id, 'valores' => ['forca' => 40]])['ok'], 'depois de aplicada não aceita mudanças');
ok(chamar($adm, 'admin', 'atu_editar', ['id' => $aid, 'titulo' => '', 'notas' => 'Texto corrigido.', 'vigor' => 0])['ok']
    && db()->query("SELECT notas FROM atualizacoes WHERE id = $aid")->fetchColumn() === 'Texto corrigido.', 'depois de aplicada, ainda dá para corrigir as notas');

// Aplicar agora (sem esperar a data)
$r = chamar($adm, 'admin', 'atu_criar', ['titulo' => "Correção $s", 'notas' => 'Urgente.', 'vigor' => time() + 86400]);
$aid2 = (int)$r['id'];
$criadas[] = $aid2;
$vel0 = (int)valores($id2)['v']['velocidade'];
$velNovo = $vel0 > 50 ? $vel0 - 3 : $vel0 + 3;
chamar($adm, 'admin', 'atu_planejar', ['id' => $aid2, 'carta' => $id2, 'valores' => ['velocidade' => $velNovo]]);
$r = chamar($adm, 'admin', 'atu_aplicar', ['id' => $aid2]);
ok($r['ok'] && $r['mudou'] === 1 && (int)valores($id2)['v']['velocidade'] === $velNovo, 'aplicar agora muda a carta na hora');
ok((int)db()->query("SELECT vigor FROM atualizacoes WHERE id = $aid2")->fetchColumn() <= time(), 'a data passa a ser a de quando foi aplicada');

// Cancelar
$r = chamar($adm, 'admin', 'atu_criar', ['titulo' => "Cancelada $s", 'notas' => 'x', 'vigor' => time() + 86400]);
$aid3 = (int)$r['id'];
$criadas[] = $aid3;
$res0 = (int)valores($id3)['v']['resistencia'];
chamar($adm, 'admin', 'atu_planejar', ['id' => $aid3, 'carta' => $id3, 'valores' => ['resistencia' => $res0 > 50 ? $res0 - 2 : $res0 + 2]]);
chamar($adm, 'admin', 'atu_status', ['id' => $aid3, 'status' => 'agendada']);
chamar($adm, 'admin', 'atu_status', ['id' => $aid3, 'status' => 'cancelada']);
db()->prepare('UPDATE atualizacoes SET vigor = ? WHERE id = ?')->execute([time() - 1, $aid3]);
chamar($jog, 'extras', 'novidades', null);
ok((int)valores($id3)['v']['resistencia'] === $res0, 'cancelada não muda a carta, mesmo depois da data');
ok(!in_array($aid3, array_column(chamar($jog, 'extras', 'atualizacoes', null)['proximas'], 'id'), true), 'cancelada some das notas');

// O instalar.php mantém as mudanças aplicadas por cima do cartas.json
exec('php ' . escapeshellarg(__DIR__ . '/../instalar.php'));
ok((int)valores($id)['v']['forca'] === $novo && (int)valores($id2)['v']['velocidade'] === $velNovo, 'instalar.php mantém as mudanças aplicadas');

// Limpeza: desfaz os ajustes e apaga as atualizações
require_once __DIR__ . '/../lib/atualizacoes.php';
$ids = implode(',', $criadas);
foreach (db()->query("SELECT id FROM carta_ajustes WHERE atualizacao_id IN ($ids) AND desfeito = 0 ORDER BY id DESC")->fetchAll(PDO::FETCH_COLUMN) as $x) {
    aj_desfazer((int)$x);
}
db()->exec("DELETE FROM carta_ajustes WHERE atualizacao_id IN ($ids)");
db()->exec("DELETE FROM atualizacao_itens WHERE atualizacao_id IN ($ids)");
db()->exec("DELETE FROM atualizacoes WHERE id IN ($ids)");
ok((int)valores($id)['v']['forca'] === $v0 && (int)valores($id)['h']['valor'] === $g0 && (int)valores($id2)['v']['velocidade'] === $vel0, 'limpeza: cartas voltaram ao original');

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
