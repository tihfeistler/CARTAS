<?php
// Torneio de evento (pontos corridos do painel, aba 🎪): o admin cria com prêmios, os jogadores se inscrevem, partidas
// Online entre inscritos somam 3/1/0, o admin encerra e os prêmios chegam como presente por colocação.
// Rode só num banco de teste (php tests/rodar.php torneio_evento).
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/partida.php';

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8099', '/');
$falhas = 0;
function ok(bool $c, string $msg): void
{
    global $falhas;
    echo ($c ? '  ok  ' : 'FALHOU ') . $msg . "\n";
    $falhas += $c ? 0 : 1;
}
function chamar(string $jar, string $arq, string $acao, ?array $dados = null): array
{
    global $base;
    $ch = curl_init("$base/api/$arq.php?acao=$acao");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar]);
    if ($dados !== null) {
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($dados),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Cartas: 1']]);
    }
    return json_decode((string)curl_exec($ch), true) ?? ['ok' => false, 'erro' => 'sem JSON'];
}
function terminar(int $id, int $vencedor): void
{
    transacao(function () use ($id, $vencedor) {
        $p = partida_carregar($id, true);
        $p['estado']['fim'] = ['vencedor' => $vencedor, 'motivo' => 'cartas'];
        partida_premiar($p);
        $p['status'] = 'fim';
        partida_salvar($p);
    });
}
function moedas(int $uid): int
{
    return (int)db()->query("SELECT moedas FROM usuarios WHERE id = $uid")->fetchColumn();
}

$s = substr((string)(int)(microtime(true) * 10), -7);
$c = [];
foreach (['Adm', 'A', 'B', 'C', 'D', 'E'] as $k) {
    $jar = tempnam(sys_get_temp_dir(), 'jar');
    $u = chamar($jar, 'conta', 'cadastro', ['nome' => "Te$k$s", 'email' => "te$k$s@teste.com", 'senha' => 'segredo1'])['usuario'];
    $c[$k] = ['jar' => $jar, 'id' => (int)$u['id'], 'nome' => "Te$k$s"];
}
[$A, $B, $C, $D, $E] = [$c['A'], $c['B'], $c['C'], $c['D'], $c['E']];
$adm = $c['Adm']['jar'];
db()->prepare('UPDATE usuarios SET admin = 1 WHERE id = ?')->execute([$c['Adm']['id']]);
$carta = (string)db()->query('SELECT id FROM cartas ORDER BY id LIMIT 1')->fetchColumn();
$ini = date('Y-m-d\TH:i', time() - 60);
$fim = date('Y-m-d\TH:i', time() + 3600);
$nome = "Evento $s";
$premios = [['moedas' => 1000, 'carta' => $carta], ['moedas' => 500, 'carta' => ''], ['moedas' => 200, 'carta' => '']];

// ---------- Criar pelo painel ----------
ok(!chamar($A['jar'], 'admin', 'salvar_campeonato', ['nome' => 'X', 'inicio' => $ini, 'fim' => $fim])['ok'], 'jogador comum não cria torneio');
ok(!chamar($adm, 'admin', 'salvar_campeonato', ['nome' => $nome, 'inicio' => $fim, 'fim' => $ini])['ok'], 'fim antes do início é recusado');
ok(!chamar($adm, 'admin', 'salvar_campeonato', ['nome' => $nome, 'inicio' => $ini, 'fim' => $fim, 'premios' => [['moedas' => 1, 'carta' => 'nao-existe-xyz']]])['ok'],
    'carta de prêmio inexistente é recusada');
ok(chamar($adm, 'admin', 'salvar_campeonato', ['nome' => "$nome rascunho", 'inicio' => $ini, 'fim' => $fim, 'premios' => $premios])['ok'], 'admin cria o torneio com 3 prêmios');
$lista = fn(string $jar) => chamar($jar, 'extras', 'campeonatos')['campeonatos'] ?? [];
$achar = fn(string $jar, string $n) => array_values(array_filter($lista($jar), fn($x) => $x['nome'] === $n))[0] ?? null;
$t = $achar($adm, "$nome rascunho");
ok($t && $t['status'] === 'aberto' && count($t['premios']) === 3 && $t['premios'][0]['carta'] === $carta, 'aparece aberto, com os prêmios');
ok(chamar($adm, 'admin', 'salvar_campeonato', ['id' => $t['id'], 'nome' => $nome, 'inicio' => $ini, 'fim' => $fim, 'premios' => $premios])['ok']
    && $achar($adm, $nome), 'admin edita o nome');
$cid = (int)$t['id'];
ok(in_array($nome, array_column(chamar($adm, 'admin', 'campeonatos')['campeonatos'] ?? [], 'nome'), true), 'aparece na aba do painel');

// ---------- Inscrição ----------
foreach ([$A, $B, $C, $D] as $j) {
    chamar($j['jar'], 'extras', 'inscrever', ['id' => $cid]);
}
$t = $achar($A['jar'], $nome);
ok($t['inscrito'] && count($t['tabela']) === 4, '4 jogadores inscritos');
ok(!$achar($E['jar'], $nome)['inscrito'], 'E não se inscreveu');
chamar($A['jar'], 'extras', 'inscrever', ['id' => $cid]);
ok(count($achar($A['jar'], $nome)['tabela']) === 4, 'inscrever de novo não duplica');

// ---------- Jogar e pontuar ----------
$deck = fn(array $j) => deck_para_jogar($j['id']);
$jogo = function (string $modo, array $x, ?array $y, int $venc, array $extra = []) use ($deck) {
    $pid = partida_criar($modo, $x['id'], $y['id'] ?? null, $deck($x), $y ? $deck($y) : bot_deck($deck($x)), $modo === 'ia' ? 'facil' : null, $extra);
    terminar($pid, $venc);
};
$jogo('online', $A, $B, 1);                         // ranqueado: A vence B
$jogo('online', $A, $C, 1, ['casual' => true]);     // casual: A vence C
$jogo('online', $B, $C, 0, ['casual' => true]);     // empate B x C
$jogo('online', $C, $D, 1);                         // C vence D
$jogo('online', $A, $E, 1, ['casual' => true]);     // contra quem não se inscreveu: não conta
$jogo('online', $D, null, 1, ['casual' => true, 'bot' => bot_criar(1000)]); // rival automático: não conta
$jogo('ia', $D, null, 1);                           // contra o computador: não conta
$tab = $achar($A['jar'], $nome)['tabela'];
$pts = array_column($tab, 'pontos', 'nome');
ok(array_column($tab, 'nome') === [$A['nome'], $C['nome'], $B['nome'], $D['nome']], 'ordem: A, C, B, D');
ok($pts[$A['nome']] === 6 && $pts[$C['nome']] === 4 && $pts[$B['nome']] === 1 && $pts[$D['nome']] === 0, 'pontos: vitória 3, empate 1, derrota 0 (6, 4, 1, 0)');
ok($tab[0]['vitorias'] === 2 && $tab[0]['derrotas'] === 0 && $tab[1]['empates'] === 1 && $tab[3]['derrotas'] === 1, 'vitórias, empates e derrotas certos');
ok($pts[$A['nome']] === 6, 'jogo contra quem não se inscreveu não soma');
ok($pts[$D['nome']] === 0, 'rival automático e computador não somam');

// Torneio que ainda não começou: não soma
ok(chamar($adm, 'admin', 'salvar_campeonato', ['nome' => "$nome futuro", 'inicio' => date('Y-m-d\TH:i', time() + 3600),
    'fim' => date('Y-m-d\TH:i', time() + 7200), 'premios' => []])['ok'], 'cria um torneio que começa daqui a 1 hora');
$fut = $achar($A['jar'], "$nome futuro");
chamar($A['jar'], 'extras', 'inscrever', ['id' => $fut['id']]);
chamar($B['jar'], 'extras', 'inscrever', ['id' => $fut['id']]);
ok(count($achar($A['jar'], "$nome futuro")['tabela']) === 2, 'dá para se inscrever antes de começar');
$jogo('online', $A, $B, 1);
ok($achar($A['jar'], "$nome futuro")['tabela'][0]['pontos'] === 0, 'antes do início, partida não soma');
ok($achar($A['jar'], $nome)['tabela'][0]['pontos'] === 9, 'a mesma partida soma no torneio que está valendo');

// ---------- Encerrar e pagar ----------
$antes = ['A' => moedas($A['id']), 'B' => moedas($B['id']), 'C' => moedas($C['id']), 'D' => moedas($D['id'])];
$qtdCarta = fn(int $uid) => (int)db()->query("SELECT COALESCE(SUM(quantidade), 0) FROM colecao WHERE usuario_id = $uid AND carta_id = " . db()->quote($carta))->fetchColumn();
$cartaAntes = $qtdCarta($A['id']);
ok(!chamar($A['jar'], 'admin', 'encerrar_campeonato', ['id' => $cid])['ok'], 'jogador comum não encerra');
$r = chamar($adm, 'admin', 'encerrar_campeonato', ['id' => $cid]);
ok($r['ok'] && array_column($r['premiados'], 'nome') === [$A['nome'], $C['nome'], $B['nome']], 'encerra e premia 1º A, 2º C, 3º B');
ok(moedas($A['id']) === $antes['A'] + 1000 && moedas($C['id']) === $antes['C'] + 500 && moedas($B['id']) === $antes['B'] + 200, 'moedas: 1000, 500 e 200');
ok(moedas($D['id']) === $antes['D'], '4º lugar sem prêmio');
ok($qtdCarta($A['id']) === $cartaAntes + 1, 'campeão recebeu a carta');
$aviso = array_values(array_filter(chamar($A['jar'], 'extras', 'novidades')['presentes'] ?? presentes_novos($A['id']),
    fn($p) => str_contains((string)$p['mensagem'], $nome)))[0] ?? null;
ok($aviso && str_contains($aviso['mensagem'], '1º lugar') && (int)$aviso['moedas'] === 1000, 'campeão recebe o aviso "1º lugar no campeonato"');
ok($achar($A['jar'], $nome)['status'] === 'encerrado', 'aparece como encerrado');
ok(!chamar($adm, 'admin', 'encerrar_campeonato', ['id' => $cid])['ok'], 'não encerra (nem paga) duas vezes');
ok(!chamar($E['jar'], 'extras', 'inscrever', ['id' => $cid])['ok'], 'encerrado não aceita inscrição');
$jogo('online', $A, $B, 1, ['casual' => true]);
ok($achar($A['jar'], $nome)['tabela'][0]['pontos'] === 9, 'depois de encerrado, partida não soma');
chamar($adm, 'admin', 'salvar_campeonato', ['id' => $cid, 'nome' => 'Mudado', 'inicio' => $ini, 'fim' => $fim, 'premios' => []]);
ok((bool)$achar($A['jar'], $nome), 'encerrado não pode ser editado');

// ---------- Apagar ----------
foreach ([$cid, (int)$fut['id']] as $id) {
    chamar($adm, 'admin', 'apagar_campeonato', ['id' => $id]);
}
ok(!$achar($A['jar'], $nome) && !$achar($A['jar'], "$nome futuro"), 'admin apaga os torneios');

echo $falhas ? "\n$falhas falha(s).\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
