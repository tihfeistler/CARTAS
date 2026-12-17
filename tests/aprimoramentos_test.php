<?php
// Aprimoramentos de 10/12: repetidas (vender uma, vender por raridade, fundir tudo, quem tem), conquistas com
// medalhas/categorias/vitória perfeita, login diário (dias seguidos, semana especial, marcos, recuperar) e o catálogo do tutorial.
// Usa várias contas ao mesmo tempo. Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/aprimoramentos_test.php http://127.0.0.1:8099
// Precisa rodar no computador do banco (prepara coleções e datas direto no banco).
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';
require __DIR__ . '/../lib/extras.php';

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
function moedas(int $uid): int
{
    return (int)db()->query("SELECT moedas FROM usuarios WHERE id = $uid")->fetchColumn();
}
function qtd(int $uid, string $id): int
{
    $st = db()->prepare('SELECT quantidade FROM colecao WHERE usuario_id = ? AND carta_id = ?');
    $st->execute([$uid, $id]);
    return (int)$st->fetchColumn();
}
function por(int $uid, string $id, int $q, int $est = 1): void
{
    db()->prepare('INSERT INTO colecao (usuario_id, carta_id, quantidade, estrelas) VALUES (?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE quantidade = VALUES(quantidade), estrelas = VALUES(estrelas)')->execute([$uid, $id, $q, $est]);
}
function dias(int $n): string
{
    return (new DateTimeImmutable(hoje()))->modify("$n day")->format('Y-m-d');
}

// ---------- várias contas ----------
$s = substr((string)(int)(microtime(true) * 10), -7);
$jar = [];
$uid = [];
foreach (['a', 'b', 'c', 'd'] as $k) {
    $jar[$k] = tempnam(sys_get_temp_dir(), 'jar');
    $r = chamar($jar[$k], 'conta', 'cadastro', ['nome' => "Ap$k$s", 'email' => "ap$k$s@teste.com", 'senha' => 'segredo1']);
    $uid[$k] = (int)($r['usuario']['id'] ?? 0);
}
ok(count(array_filter($uid)) === 4, '4 contas criadas ao mesmo tempo');
[$a, $b, $c, $d] = [$uid['a'], $uid['b'], $uid['c'], $uid['d']];

$cat = catalogo();
$porRar = [];
foreach ($cat as $x) {
    if (!$x['mestra']) {
        $porRar[$x['raridade']][] = $x['id'];
    }
}
$comum = $porRar['comum'][0];
$comum2 = $porRar['comum'][1];
$incomum = $porRar['incomum'][0];
$lend = $porRar['lendaria'][0];
$precos = config('venda_repetida');

// ---------- catálogo: prêmio do tutorial ----------
$k = chamar($jar['a'], 'colecao', 'catalogo');
ok(($k['premio_tutorial'] ?? 0) > 0, 'catálogo traz o prêmio do tutorial (' . ($k['premio_tutorial'] ?? '?') . ')');

// ---------- repetidas: vender uma carta ----------
por($a, $comum, 5);
por($a, $comum2, 3);
por($a, $incomum, 4);
por($a, $lend, 3);
$m0 = moedas($a);
$r = chamar($jar['a'], 'colecao', 'vender_carta', ['id' => $comum, 'qtd' => 1]);
ok($r['ok'] && $r['vendidas'] === 1 && $r['ganhou'] === $precos['comum'] && qtd($a, $comum) === 4 && moedas($a) === $m0 + $precos['comum'], 'vender 1 cópia: tira 1 e paga o preço da Comum');
$r = chamar($jar['a'], 'colecao', 'vender_carta', ['id' => $comum, 'qtd' => 99]);
ok($r['ok'] && $r['vendidas'] === 3 && qtd($a, $comum) === 1, 'vender "todas" de uma carta: fica sempre 1');
$r = chamar($jar['a'], 'colecao', 'vender_carta', ['id' => $comum, 'qtd' => 1]);
ok(!$r['ok'], 'sem repetida, a venda é recusada: ' . ($r['erro'] ?? ''));
$r = chamar($jar['a'], 'colecao', 'vender_carta', ['id' => $comum, 'qtd' => 1], []);
$ch = curl_init("$base/api/colecao.php?acao=vender_carta&id=$comum2&qtd=1");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar['a']]);
$g = json_decode((string)curl_exec($ch), true);
ok(!($g['ok'] ?? false) && qtd($a, $comum2) === 3, 'vender por GET (sem POST) é recusado');

// ---------- repetidas: vender em lote só das raridades escolhidas ----------
$m0 = moedas($a);
$r = chamar($jar['a'], 'colecao', 'vender_repetidas', ['raridades' => ['comum', 'incomum']]);
ok($r['ok'] && qtd($a, $comum2) === 1 && qtd($a, $incomum) === 1 && qtd($a, $lend) === 3, 'lote Comum+Incomum: vende só essas, a Lendária fica');
ok($r['ganhou'] === 2 * $precos['comum'] + 3 * $precos['incomum'] && moedas($a) === $m0 + $r['ganhou'], 'lote paga o valor certo (' . $r['ganhou'] . ')');
$r = chamar($jar['a'], 'colecao', 'vender_repetidas', ['raridades' => ['comum']]);
ok(!$r['ok'], 'lote sem nada para vender é recusado');

// ---------- repetidas: fundir tudo ----------
// Comum: 3 iguais = 1★ (custo 2 repetidas), depois 3 de 1★ = 2★ (custo 6)...; Lendária funde de 2 em 2.
$cust = config('custo_estrela');
por($b, $comum, 1 + (int)$cust[2] + (int)$cust[3]);      // dá exatamente 2 fusões (1★ e 2★)
por($b, $lend, 2);                                       // Lendária: 2 iguais = 1★
por($b, $comum2, 2);                                     // só 1 repetida: não funde
$r = chamar($jar['b'], 'colecao', 'fundir_tudo', ['id' => $comum2]);
ok(!$r['ok'], 'fundir carta sem cópias suficientes é recusado');
$r = chamar($jar['b'], 'colecao', 'fundir_tudo', []);
$est = estrelas($b);
ok($r['ok'] && $r['fusoes'] === 3 && ($est[$comum] ?? 0) === 3 && ($est[$lend] ?? 0) === 2 && qtd($b, $comum) === 1 && qtd($b, $lend) === 1,
    'fundir tudo: Comum sobe 2 estrelas e a Lendária 1 (' . ($r['fusoes'] ?? '?') . ' fusões)');
ok(qtd($b, $comum2) === 2 && ($est[$comum2] ?? 1) === 1, 'carta com cópias de menos fica como estava');
$dia = db()->prepare("SELECT progresso FROM diarias WHERE usuario_id = ? AND objetivo = 'evoluir' AND dia = ?");
$dia->execute([$b, hoje()]);
$prog = $dia->fetchColumn();
ok($prog === false || (int)$prog >= 1, 'fusões contam na missão do dia de fundir (se ela saiu hoje)');

// ---------- trocas: quem tem a carta repetida ----------
por($c, $incomum, 3);
por($d, $incomum, 2);
$r = chamar($jar['a'], 'mercado', 'quem_tem', null, ['carta' => $incomum]);
$nomes = array_column($r['jogadores'] ?? [], 'nome');
ok($r['ok'] && in_array("Apc$s", $nomes, true) && in_array("Apd$s", $nomes, true), 'quem tem: acha as duas contas com a repetida');
ok(!in_array("Apa$s", $nomes, true), 'quem tem: não lista quem perguntou');
$x = array_values(array_filter($r['jogadores'], fn($j) => $j['nome'] === "Apc$s"))[0] ?? [];
ok(($x['repetidas'] ?? 0) === 2, 'quem tem: mostra quantas repetidas (2)');
$r = chamar($jar['a'], 'mercado', 'quem_tem', null, ['carta' => 'nao-existe']);
ok(!$r['ok'], 'quem tem: carta inexistente é recusada');
// troca de verdade entre duas contas (b dá a Comum 2 repetida e pede a Incomum de c). As contas de teste vêm todas
// do mesmo endereço e são novas: a proteção contra trapaça recusaria, então aqui elas ganham nível e endereços apagados.
db()->exec("UPDATE usuarios SET xp = 5000, visto_em = NOW() WHERE id IN ($b, $c)");
db()->exec("DELETE FROM usuario_ips WHERE usuario_id IN ($b, $c)");
$r = chamar($jar['b'], 'mercado', 'propor', ['para' => "Apc$s", 'dou' => $comum2, 'quero' => $incomum, 'moedas' => 0]);
$tid = (int)db()->query("SELECT MAX(id) FROM trocas WHERE de_id = $b")->fetchColumn();
$r2 = chamar($jar['c'], 'mercado', 'responder', ['id' => $tid, 'resposta' => 'aceitar']);
ok($r['ok'] && $r2['ok'] && qtd($b, $incomum) === 1 && qtd($c, $comum2) === 1, 'troca entre duas contas funciona');

// ---------- conquistas ----------
$p = chamar($jar['b'], 'conta', 'perfil')['perfil'] ?? [];
$cq = array_column($p['conquistas'] ?? [], null, 'id');
ok(count($cq) >= 20, count($cq) . ' conquistas');
ok(count($p['conquistas_categorias'] ?? []) === 4 && !array_diff(array_column($p['conquistas'], 'categoria'), array_keys($p['conquistas_categorias'])), 'todas as conquistas têm uma das 4 categorias');
ok(($cq['fusao']['valor'] ?? 0) === 2 && $cq['fusao']['alcancados'] === 1 && $cq['fusao']['niveis'][0]['medalha'] === 'bronze', 'Forjador: 2★ = 1º nível, medalha de bronze');
ok(($cq['trocas']['valor'] ?? 0) === 1 && $cq['trocas']['para_resgatar'] === 1, 'Bom de troca conta a troca aceita');
ok($p['conquistas_pontos'] >= 20 && ($p['medalhas']['bronze']['qtd'] ?? 0) >= 2, 'pontos de conquista e medalhas somados (' . $p['conquistas_pontos'] . ' pts)');
ok(isset($cq['fusao']['dica']) && $cq['fusao']['dica'] !== '' && $cq['fusao']['progresso'] >= 0, 'conquista traz dica e progresso');
$m0 = moedas($b);
$r = chamar($jar['b'], 'conta', 'resgatar_conquista', ['id' => 'fusao']);
$p2 = array_column($r['perfil']['conquistas'] ?? [], null, 'id');
ok($r['ok'] && $r['moedas'] === $cq['fusao']['moedas_resgatar'] && moedas($b) === $m0 + $r['moedas'] && $p2['fusao']['para_resgatar'] === 0 && $p2['trocas']['para_resgatar'] === 1,
    'resgatar uma conquista só paga aquela');
// amigos: a e b viram amigos
chamar($jar['a'], 'amigos', 'pedir', ['nome' => "Apb$s"]);
chamar($jar['b'], 'amigos', 'pedir', ['nome' => "Apa$s"]);
$pa = array_column(chamar($jar['a'], 'conta', 'perfil')['perfil']['conquistas'] ?? [], null, 'id');
ok(($pa['amigos']['valor'] ?? 0) === 1, 'Popular conta amigos aceitos');
// vitória perfeita: registra direto (rival sem rodada) e confere; tutorial não conta
require_once __DIR__ . '/../lib/perfil.php';
pf_registrar($d, ['stats' => ['1' => ['rodadas' => 6], '2' => ['rodadas' => 0]], 'decks' => ['1' => []]], 1, 'vitorias');
pf_registrar($d, ['tutorial' => true, 'stats' => ['1' => ['rodadas' => 8], '2' => ['rodadas' => 0]], 'decks' => ['1' => []]], 1, 'vitorias');
pf_registrar($d, ['stats' => ['1' => ['rodadas' => 6], '2' => ['rodadas' => 2]], 'decks' => ['1' => []]], 1, 'vitorias');
ok((pf_metricas($d)['perfeito'] ?? -1) === 1, 'Vitória perfeita: só a vitória sem rodada perdida (fora do tutorial) conta');
// login: total de dias vira a conquista Presença
db()->prepare('INSERT INTO login_diario (usuario_id, ultimo, dia, total, sequencia) VALUES (?, ?, 1, 7, 1)')->execute([$c, dias(-3)]);
ok((pf_metricas($c)['fiel'] ?? 0) === 7, 'Presença conta o total de dias de login');

// ---------- login diário ----------
$cfgX = config('login_diario_extra');
// dias seguidos
$e = chamar($jar['d'], 'extras', 'login_diario');
ok($e['ok'] && $e['sequencia'] === 0 && $e['semana'] === 1 && isset($e['segundos_amanha']) && count($e['marcos']) >= 3, 'conta nova: sequência 0, semana 1, marcos e relógio');
$r = chamar($jar['d'], 'extras', 'login_resgatar', []);
ok($r['ok'] && $r['sequencia'] === 1 && $r['login']['sequencia'] === 1 && !$r['login']['pode'], '1º resgate: 1 dia seguido');
// simula 6 dias seguidos até ontem e confere o 7º com a sequência
db()->prepare('UPDATE login_diario SET ultimo = ?, dia = 6, sequencia = 6, total = 6 WHERE usuario_id = ?')->execute([dias(-1), $d]);
$e = chamar($jar['d'], 'extras', 'login_diario');
ok($e['dia'] === 7 && $e['sequencia'] === 6 && !$e['premios'][6]['especial'] && $e['premios'][6]['carta'] === 'epica', '7º dia da 1ª semana: Épica normal');
// 4ª semana seguida: o 7º dia vira Lendária
db()->prepare('UPDATE login_diario SET ultimo = ?, dia = 6, sequencia = ?, total = 40 WHERE usuario_id = ?')->execute([dias(-1), 7 * $cfgX['semana_especial'] - 1, $d]);
$e = chamar($jar['d'], 'extras', 'login_diario');
ok($e['semana'] === $cfgX['semana_especial'] && $e['premios'][6]['especial'] && $e['premios'][6]['carta'] === $cfgX['carta_especial'], 'semana ' . $cfgX['semana_especial'] . ': o 7º dia mostra a carta ' . $cfgX['carta_especial']);
$r = chamar($jar['d'], 'extras', 'login_resgatar', []);
ok($r['ok'] && $r['especial'] && $r['carta'] && $cat[$r['carta']]['raridade'] === $cfgX['carta_especial'] && $r['sequencia'] === 7 * $cfgX['semana_especial'], 'resgate da semana especial dá a carta ' . $cfgX['carta_especial']);
// depois do ciclo, volta à semana 1
db()->prepare('UPDATE login_diario SET ultimo = ? WHERE usuario_id = ?')->execute([dias(-1), $d]);
$e = chamar($jar['d'], 'extras', 'login_diario');
ok($e['dia'] === 1 && $e['semana'] === 1 && $e['sequencia'] === 7 * $cfgX['semana_especial'], 'depois do ciclo: dia 1 da semana 1, sem perder os dias seguidos');
// marco de 30 dias
db()->prepare('UPDATE login_diario SET ultimo = ?, dia = 2, sequencia = 2, total = 29 WHERE usuario_id = ?')->execute([dias(-1), $d]);
$m0 = moedas($d);
$r = chamar($jar['d'], 'extras', 'login_resgatar', []);
$m30 = (int)$cfgX['marcos'][30]['moedas'];
ok($r['ok'] && ($r['marco']['dias'] ?? 0) === 30 && moedas($d) === $m0 + $r['moedas'] + $m30, "marco de 30 dias paga +$m30 moedas além do prêmio do dia");
// marco com avatar (100 dias)
db()->prepare('UPDATE login_diario SET ultimo = ?, dia = 2, total = 99 WHERE usuario_id = ?')->execute([dias(-1), $d]);
$r = chamar($jar['d'], 'extras', 'login_resgatar', []);
$tem = db()->prepare("SELECT COUNT(*) FROM visuais WHERE usuario_id = ? AND tipo = 'avatar' AND item = ?");
$tem->execute([$d, $cfgX['marcos'][100]['avatar']]);
ok($r['ok'] && ($r['marco']['avatar'] ?? '') === $cfgX['marcos'][100]['avatar'] && (int)$tem->fetchColumn() === 1, 'marco de 100 dias dá o avatar exclusivo');
// recuperar: faltou só 1 dia
db()->prepare('UPDATE login_diario SET ultimo = ?, dia = 3, sequencia = 10, recuperado = NULL WHERE usuario_id = ?')->execute([dias(-2), $d]);
$e = chamar($jar['d'], 'extras', 'login_diario');
ok($e['perdeu'] && $e['dia'] === 1 && $e['recuperar']['pode'] && $e['recuperar']['sequencia'] === 10, 'faltou 1 dia: a sequência zeraria, mas dá para recuperar');
db()->exec("UPDATE usuarios SET moedas = 50 WHERE id = $d");
$r = chamar($jar['d'], 'extras', 'login_recuperar', []);
ok(!$r['ok'] && moedas($d) === 50, 'recuperar sem moedas suficientes é recusado');
db()->exec("UPDATE usuarios SET moedas = 1000 WHERE id = $d");
$r = chamar($jar['d'], 'extras', 'login_recuperar', []);
ok($r['ok'] && moedas($d) === 1000 - $cfgX['recuperar'] && $r['login']['dia'] === 4 && !$r['login']['perdeu'] && !$r['login']['recuperar']['pode'], 'recuperar cobra ' . $cfgX['recuperar'] . ' e a sequência segue no dia 4');
$r = chamar($jar['d'], 'extras', 'login_resgatar', []);
ok($r['ok'] && $r['dia'] === 4 && $r['sequencia'] === 11, 'depois de recuperar: resgata o dia 4 com 11 dias seguidos');
db()->prepare('UPDATE login_diario SET ultimo = ? WHERE usuario_id = ?')->execute([dias(-2), $d]);
$e = chamar($jar['d'], 'extras', 'login_diario');
ok(!$e['recuperar']['pode'] && $e['recuperar']['proximo'], 'só dá para recuperar de novo depois de ' . $cfgX['recuperar_dias'] . ' dias');
$r = chamar($jar['d'], 'extras', 'login_recuperar', []);
ok(!$r['ok'], 'recuperar 2 vezes na mesma semana é recusado');
// faltou 2 dias: não recupera
db()->prepare('UPDATE login_diario SET ultimo = ?, recuperado = NULL WHERE usuario_id = ?')->execute([dias(-3), $d]);
$e = chamar($jar['d'], 'extras', 'login_diario');
ok(!$e['recuperar']['pode'] && $e['perdeu'], 'faltou 2 dias: não dá para recuperar');
// duas contas pegando ao mesmo tempo (pedidos em paralelo da mesma conta: só um paga)
db()->prepare('UPDATE login_diario SET ultimo = ? WHERE usuario_id = ?')->execute([dias(-1), $d]);
$mh = curl_multi_init();
$hs = [];
for ($i = 0; $i < 4; $i++) {
    $h = curl_init("$base/api/extras.php?acao=login_resgatar");
    curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar['d'], CURLOPT_POST => true, CURLOPT_POSTFIELDS => '{}',
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Cartas: 1']]);
    curl_multi_add_handle($mh, $h);
    $hs[] = $h;
}
do {
    curl_multi_exec($mh, $rodando);
    curl_multi_select($mh);
} while ($rodando);
$oks = 0;
foreach ($hs as $h) {
    $oks += (json_decode((string)curl_multi_getcontent($h), true)['ok'] ?? false) ? 1 : 0;
}
ok($oks === 1, "4 pedidos de resgate ao mesmo tempo: só 1 paga ($oks)");

// limpa as contas de teste
foreach ($uid as $u) {
    db()->prepare('DELETE FROM trocas WHERE de_id = ? OR para_id = ?')->execute([$u, $u]);
    db()->prepare('DELETE FROM amigos WHERE de = ? OR para = ?')->execute([$u, $u]);
    db()->prepare('DELETE FROM login_diario WHERE usuario_id = ?')->execute([$u]);
    db()->prepare('DELETE FROM usuarios WHERE id = ?')->execute([$u]);
}
echo $falhas ? "\n$falhas falha(s).\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
