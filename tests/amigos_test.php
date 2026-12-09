<?php
// Amigos: pedidos, lista com situação (online/em partida/offline), convite para a Sala e chat rápido.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/amigos_test.php http://127.0.0.1:8099
// Precisa rodar no computador do banco (muda o "visto" direto no banco).
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/amigos.php';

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

$s = substr((string)(int)(microtime(true) * 10), -7);
$c = [];
foreach (['A', 'B', 'C'] as $k) {
    $jar = tempnam(sys_get_temp_dir(), 'jar');
    $u = chamar($jar, 'conta', 'cadastro', ['nome' => "Am$k$s", 'email' => "am$k$s@teste.com", 'senha' => 'segredo1'])['usuario'];
    $c[$k] = ['jar' => $jar, 'id' => (int)$u['id'], 'nome' => $u['nome']];
}
[$A, $B, $C] = [$c['A'], $c['B'], $c['C']];

// Pedidos
ok(!chamar($A['jar'], 'amigos', 'pedir', ['nome' => $A['nome']])['ok'], 'não dá para se adicionar');
ok(!chamar($A['jar'], 'amigos', 'pedir', ['nome' => "ninguem$s"])['ok'], 'nome que não existe dá erro');
$r = chamar($A['jar'], 'amigos', 'pedir', ['nome' => $B['nome']]);
ok($r['ok'] && !$r['aceito'], 'A pede amizade a B');
ok(!chamar($A['jar'], 'amigos', 'pedir', ['nome' => $B['nome']])['ok'], 'pedido repetido dá erro');
$p = chamar($B['jar'], 'amigos', 'pulso', null);
ok($p['ok'] && $p['pedidos'] === 1, 'B vê 1 pedido no sinal');
$l = chamar($B['jar'], 'amigos', 'lista', null);
ok(count($l['recebidos']) === 1 && $l['recebidos'][0]['nome'] === $A['nome'], 'B vê o pedido de A');
$pf = chamar($A['jar'], 'conta', 'perfil', null, ['nome' => $B['nome']]);
ok(($pf['perfil']['amizade'] ?? '') === 'enviado', 'perfil de B mostra "pedido enviado" para A');
$l = chamar($B['jar'], 'amigos', 'responder', ['id' => $A['id'], 'aceitar' => true]);
ok($l['ok'] && count($l['amigos']) === 1 && $l['amigos'][0]['situacao'] === 'online', 'B aceita; A aparece online');
$l = chamar($A['jar'], 'amigos', 'lista', null);
ok(count($l['amigos']) === 1 && $l['amigos'][0]['nome'] === $B['nome'] && isset($l['amigos'][0]['divisao']['nome']), 'A vê B como amigo (com nível e divisão)');
ok(!chamar($A['jar'], 'amigos', 'pedir', ['nome' => $B['nome']])['ok'], 'pedir quem já é amigo dá erro');
$pf = chamar($A['jar'], 'conta', 'perfil', null, ['nome' => $B['nome']]);
ok(($pf['perfil']['amizade'] ?? '') === 'amigo', 'perfil mostra que são amigos');

// Pedido cruzado vira amizade na hora; recusar e remover
chamar($C['jar'], 'amigos', 'pedir', ['nome' => $A['nome']]);
$r = chamar($A['jar'], 'amigos', 'pedir', ['nome' => $C['nome']]);
ok($r['ok'] && $r['aceito'], 'pedido cruzado (C pediu, A pede) vira amizade');
$l = chamar($A['jar'], 'amigos', 'remover', ['id' => $C['id']]);
ok(count($l['amigos']) === 1, 'A desfaz a amizade com C');
chamar($C['jar'], 'amigos', 'pedir', ['nome' => $A['nome']]);
$l = chamar($A['jar'], 'amigos', 'responder', ['id' => $C['id'], 'aceitar' => false]);
ok(count($l['recebidos']) === 0 && count($l['amigos']) === 1, 'A recusa o pedido de C');

// Convite para a Sala
ok(!chamar($A['jar'], 'amigos', 'convidar', ['id' => $C['id']])['ok'], 'não dá para convidar quem não é amigo');
db()->prepare('UPDATE usuarios SET visto_em = NOW() - INTERVAL 1 HOUR WHERE id = ?')->execute([$B['id']]);
$l = chamar($A['jar'], 'amigos', 'lista', null);
ok($l['amigos'][0]['situacao'] === 'offline', 'B sem sinal há 1 hora aparece offline');
ok(!chamar($A['jar'], 'amigos', 'convidar', ['id' => $B['id']])['ok'], 'não dá para convidar amigo offline');
db()->prepare('UPDATE usuarios SET visto_em = NOW() WHERE id = ?')->execute([$B['id']]);
$r = chamar($A['jar'], 'amigos', 'convidar', ['id' => $B['id']]);
ok($r['ok'] && $r['partida'] > 0, 'A convida B: a sala é criada');
$pid = (int)$r['partida'];
$v = chamar($A['jar'], 'partida', 'estado', null, ['id' => $pid])['partida'];
ok($v['status'] === 'aguardando' && ($v['convidados'][0]['nome'] ?? '') === $B['nome'] && !$v['convidados'][0]['recusou'], 'na sala, A vê B convidado');
$p = chamar($B['jar'], 'amigos', 'pulso', null);
ok(count($p['convites']) === 1 && $p['convites'][0]['de'] === $A['nome'], 'B recebe o convite no sinal');
chamar($B['jar'], 'amigos', 'recusar_convite', ['id' => $p['convites'][0]['id']]);
$v = chamar($A['jar'], 'partida', 'estado', null, ['id' => $pid])['partida'];
ok($v['convidados'][0]['recusou'] === true, 'B recusa e A vê "recusou"');
ok(count(chamar($B['jar'], 'amigos', 'pulso', null)['convites']) === 0, 'convite recusado some para B');
$r = chamar($A['jar'], 'amigos', 'convidar', ['id' => $B['id']]);
ok($r['ok'] && (int)$r['partida'] === $pid, 'convidar de novo usa a mesma sala');
$cv = chamar($B['jar'], 'amigos', 'pulso', null)['convites'];
$r = chamar($B['jar'], 'amigos', 'aceitar_convite', ['id' => $cv[0]['id']]);
ok($r['ok'] && (int)$r['partida'] === $pid, 'B aceita e entra na sala');
$v = chamar($A['jar'], 'partida', 'estado', null, ['id' => $pid])['partida'];
ok($v['status'] === 'andamento' && $v['oponente']['nome'] === $B['nome'], 'a partida começa entre A e B');
ok(!chamar($B['jar'], 'amigos', 'aceitar_convite', ['id' => $cv[0]['id']])['ok'], 'o mesmo convite não vale duas vezes');
$l = chamar($B['jar'], 'amigos', 'lista', null);
ok($l['amigos'][0]['situacao'] === 'partida', 'A aparece "em partida" para B');

// Chat rápido
ok(isset($v['chat']) && $v['chat']['pode'] && count($v['chat']['frases']) >= 5, 'a partida traz as frases do chat');
$r = chamar($A['jar'], 'amigos', 'chat', ['partida' => $pid, 'msg' => 0]);
ok($r['ok'], 'A manda uma frase');
ok(!chamar($A['jar'], 'amigos', 'chat', ['partida' => $pid, 'msg' => 1])['ok'], 'frase seguida rápido demais é recusada');
ok(!chamar($B['jar'], 'amigos', 'chat', ['partida' => $pid, 'msg' => 99])['ok'], 'frase inexistente é recusada');
ok(!chamar($C['jar'], 'amigos', 'chat', ['partida' => $pid, 'msg' => 0])['ok'], 'quem não joga a partida não manda frase');
$vb = chamar($B['jar'], 'partida', 'estado', null, ['id' => $pid])['partida'];
$m = end($vb['chat']['msgs']);
ok($m && $m['msg'] === 0 && $m['eu'] === false, 'B vê a frase de A');
chamar($B['jar'], 'amigos', 'chat', ['partida' => $pid, 'msg' => 9]);
$va = chamar($A['jar'], 'partida', 'estado', null, ['id' => $pid])['partida'];
ok(count($va['chat']['msgs']) === 2 && end($va['chat']['msgs'])['eu'] === false, 'A vê a resposta de B');
chamar($A['jar'], 'partida', 'desistir', ['id' => $pid]);
ok(!chamar($A['jar'], 'amigos', 'chat', ['partida' => $pid, 'msg' => 9])['ok'], 'sem chat depois que a partida acaba');

// Contra o computador não há chat
$r = chamar($C['jar'], 'partida', 'nova_ia', ['nivel' => 'facil']);
ok(!isset($r['partida']['chat']) && !chamar($C['jar'], 'amigos', 'chat', ['partida' => $r['partida']['id'], 'msg' => 0])['ok'], 'contra o computador não há chat');
chamar($C['jar'], 'partida', 'desistir', ['id' => $r['partida']['id']]);

// Rival automático do online às vezes responde (resposta sai com 2 a 4 s de atraso)
$st = db()->prepare("INSERT INTO partidas (modo, j1, status, estado) VALUES ('online', ?, 'andamento', ?)");
$st->execute([$C['id'], json_encode(['bot' => ['nome' => 'Rival', 'pontos' => 1000]])]);
$bid = (int)db()->lastInsertId();
$respostas = 0;
for ($i = 0; $i < 12; $i++) {
    db()->prepare('DELETE FROM chat WHERE partida_id = ? AND lado = 1')->execute([$bid]);
    chat_enviar($C['id'], $bid, 1);
}
$respostas = (int)db()->query("SELECT COUNT(*) FROM chat WHERE partida_id = $bid AND lado = 2")->fetchColumn();
ok($respostas >= 1 && $respostas <= 12, "o rival automático respondeu $respostas de 12 vezes");
ok(!array_filter(chat_lista($bid, 1), fn ($m) => !$m['eu']), 'as respostas só aparecem depois do atraso');
db()->prepare("UPDATE partidas SET status = 'fim' WHERE id = ?")->execute([$bid]);
db()->prepare('DELETE FROM chat WHERE partida_id = ?')->execute([$bid]);

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
