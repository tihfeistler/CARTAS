<?php
// Teste de ponta a ponta da API com dois jogadores.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/api_test.php http://127.0.0.1:8099
// Para ir rápido, ponha 'pausa_ia' => 0 no config.local.php.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8099', '/');
$falhas = 0;
require_once __DIR__ . '/../lib/base.php';
function fila_limpar_teste(): void
{
    db()->exec('DELETE FROM fila');
}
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
    return $r;
}

$sufixo = substr((string)time(), -6);
$j = [];
foreach (['a', 'b'] as $k) {
    $jar = tempnam(sys_get_temp_dir(), 'jar');
    $r = chamar($jar, 'conta', 'cadastro', ['nome' => "Teste$k$sufixo", 'email' => "t$k$sufixo@teste.com", 'senha' => 'segredo1']);
    ok($r['ok'] && $r['usuario']['moedas'] === 500, "cadastro do jogador $k");
    $j[$k] = $jar;
}
ok(!chamar(tempnam('/tmp', 'x'), 'conta', 'cadastro', ['nome' => "Testea$sufixo", 'email' => "z$sufixo@t.com", 'senha' => 'segredo1'])['ok'], 'nome repetido é recusado');
$r = chamar($j['a'], 'conta', 'login', ['login' => "ta$sufixo@teste.com", 'senha' => 'errada']);
ok(!$r['ok'], 'senha errada é recusada');
$sem = chamar(tempnam('/tmp', 'x'), 'colecao', 'minha', null);
ok(!$sem['ok'], 'sem login não acessa a coleção');
$ch = curl_init("$base/api/colecao.php?acao=salvar_deck");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => '{}', CURLOPT_COOKIEFILE => $j['a']]);
ok(curl_getinfo($ch) && str_contains((string)curl_exec($ch), 'recusada'), 'POST sem cabeçalho X-Cartas é recusado');

$cat = chamar($j['a'], 'colecao', 'catalogo', null);
ok(count($cat['cartas']) >= 500 && count($cat['atributos']) === 6, 'catálogo com 500+ cartas e 6 atributos');
$porId = array_column($cat['cartas'], null, 'id');
ok(($porId['eren-yeager-tita-fundador']['versao'] ?? '') === 'Titã Fundador' && $porId['eren-yeager-tita-fundador']['personagem'] === 'eren-yeager'
    && array_sum($porId['eren-yeager-tita-fundador']['valores']) > array_sum($porId['eren-yeager']['valores']), 'versões: Eren Titã Fundador é mais forte que o Eren soldado');
$m = chamar($j['a'], 'colecao', 'minha', null);
ok(count($m['colecao']) === 15 && count($m['deck']) === 12, 'ganha 15 cartas e deck de 12 pronto');

// Deck inválido
$r = chamar($j['a'], 'colecao', 'salvar_deck', ['cartas' => array_slice($m['deck'], 0, 5)]);
ok(!$r['ok'], 'deck com poucas cartas é recusado');
$fora = array_values(array_diff(array_column($cat['cartas'], 'id'), array_keys($m['colecao'])));
$r = chamar($j['a'], 'colecao', 'salvar_deck', ['cartas' => array_merge(array_slice($m['deck'], 0, 11), [$fora[0]])]);
ok(!$r['ok'], 'deck com carta que não tem é recusado');
$r = chamar($j['a'], 'colecao', 'salvar_deck', ['cartas' => array_reverse($m['deck'])]);
ok($r['ok'], 'deck válido é salvo');

// Loja
$r = chamar($j['a'], 'loja', 'abrir', ['pacote' => 'avancado']);
$rars = array_map(fn($id) => array_values(array_filter($cat['cartas'], fn($c) => $c['id'] === $id))[0]['raridade'], $r['cartas'] ?? []);
ok($r['ok'] && count($r['cartas']) === 5 && $r['usuario']['moedas'] === 200, 'abre pacote avançado (5 cartas, -300 moedas)');
ok((bool)array_intersect($rars, ['rara', 'epica', 'lendaria', 'mitica', 'divina']), 'pacote avançado garante uma rara ou melhor');
ok(!chamar($j['a'], 'loja', 'abrir', ['pacote' => 'supremo'])['ok'], 'sem moedas não abre pacote');
chamar($j['a'], 'loja', 'abrir', ['pacote' => 'basico']);
chamar($j['a'], 'loja', 'abrir', ['pacote' => 'basico']);
$r = chamar($j['a'], 'colecao', 'vender_repetidas', []);
ok($r['ok'] && max($r['colecao']) === 1, 'vende repetidas e fica com 1 de cada');

// Contra o computador: joga até o fim
$r = chamar($j['a'], 'partida', 'nova_ia', ['nivel' => 'facil']);
$g = $r['partida']['jogo'] ?? [];
ok($r['ok'] && $g['minhas'] + $g['dele'] + $g['mesa'] === 24, 'começa partida contra o computador (12 x 12 cartas)');
ok(!chamar($j['a'], 'partida', 'nova_ia', ['nivel' => 'facil'])['ok'], 'não abre duas partidas ao mesmo tempo');
$id = $r['partida']['id'];
$p = $r['partida'];
ok(isset($p['jogo']['energia']) && $p['jogo']['energia_max'] === 5, 'partida mostra energia');
// Par ou ímpar decide quem começa
ok($p['jogo']['parimpar']['pendente'] && !$p['jogo']['minha_vez'], 'partida começa com par ou ímpar (ninguém joga antes)');
ok(!chamar($j['a'], 'partida', 'jogar', ['id' => $id, 'atributo' => 'forca'])['ok'], 'não joga antes do par ou ímpar');
ok(!chamar($j['a'], 'partida', 'parimpar', ['id' => $id, 'escolha' => 'par', 'numero' => 9])['ok'], 'número fora de 0-5 é recusado');
$r = chamar($j['a'], 'partida', 'parimpar', ['id' => $id, 'escolha' => 'par', 'numero' => 3]);
$pi = $r['partida']['jogo']['parimpar'] ?? [];
ok($r['ok'] && !$pi['pendente'] && $pi['meu_num'] === 3 && $pi['dele'] === 'impar' && $pi['dele_num'] >= 0 && $pi['dele_num'] <= 5,
    "par ou ímpar contra o computador: 3 + {$pi['dele_num']} = {$pi['soma']} ({$pi['deu']}), começa: {$pi['comeco']}");
ok(($pi['comeco'] === 'eu') === ($pi['deu'] === 'par') && ($pi['deu'] === 'par') === ($pi['soma'] % 2 === 0), 'quem acertou par/ímpar começa');
ok(!chamar($j['a'], 'partida', 'parimpar', ['id' => $id, 'escolha' => 'par', 'numero' => 1])['ok'], 'não joga o par ou ímpar duas vezes');
$p = chamar($j['a'], 'partida', 'estado', null, ['id' => $id])['partida'];
$usouAntes = [];
$viuEspiada = false;
$usouJogada = 0;
$podiaJogada = 0; // partidas curtas podem acabar sem nenhum golpe de jogada disponível
$habOk = true;
for ($i = 0; $i < 400 && !$p['jogo']['fim']; $i++) {
    if ($p['jogo']['minha_vez']) {
        $h = $p['jogo']['habilidade'];
        if ($h && $h['pode'] && $h['quando'] === 'antes') {
            $r = chamar($j['a'], 'partida', 'habilidade', ['id' => $id]);
            if ($r['ok']) {
                $usouAntes[$h['efeito']] = true;
                $p = $r['partida'];
                if ($h['efeito'] === 'espiar') {
                    $viuEspiada = $viuEspiada || !empty($p['jogo']['espiada']);
                }
                continue;
            }
        }
        $vals = $p['jogo']['carta']['valores'];
        arsort($vals);
        $usar = $h && $h['pode'] && $h['quando'] === 'jogada';
        $podiaJogada += (int)$usar;
        $r = chamar($j['a'], 'partida', 'jogar', ['id' => $id, 'atributo' => array_key_first($vals), 'habilidade' => $usar]);
        if (!$r['ok']) {
            ok(false, 'jogada recusada: ' . $r['erro']);
            break;
        }
        $p = $r['partida'];
        if ($usar) {
            $usouJogada++;
            $habOk = $habOk && in_array($h['nome'], $p['jogo']['ultima']['hab_minhas'], true);
        }
    } else {
        $p = chamar($j['a'], 'partida', 'estado', null, ['id' => $id])['partida'];
    }
}
ok((bool)$p['jogo']['fim'], 'partida contra o computador termina (' . ($p['jogo']['fim']['resultado'] ?? '?') . ', rodada ' . $p['jogo']['rodada'] . ')');
ok(isset($p['jogo']['fim']['premio']['moedas']), 'recebe prêmio no fim');
ok($usouJogada === $podiaJogada && $habOk, "usou habilidades de jogada ($usouJogada vezes) e elas aparecem na rodada");
ok(!isset($usouAntes['espiar']) || $viuEspiada, 'Espiar mostra a carta do rival' . (isset($usouAntes['espiar']) ? '' : ' (não saiu nesta partida)'));
ok(count(array_filter($cat['cartas'], fn($c) => $c['elemento'] && !empty($c['habilidade']['nome']) && $c['habilidade']['custo'] >= 1)) === count($cat['cartas']), 'todas as cartas têm elemento e golpe próprio');
$u1 = chamar($j['a'], 'conta', 'eu', null)['usuario'];
chamar($j['a'], 'partida', 'estado', null, ['id' => $id]);
$u2 = chamar($j['a'], 'conta', 'eu', null)['usuario'];
ok($u1['moedas'] === $u2['moedas'] && $u1['vitorias'] + $u1['derrotas'] + $u1['empates'] === 1, 'prêmio é pago uma vez só');
ok(!chamar($j['b'], 'partida', 'estado', null, ['id' => $id])['ok'], 'outro jogador não vê a partida');

// Online: os dois entram na fila e jogam (sem sobras de outros testes na fila, que podiam parear com outro jogador)
fila_limpar_teste();
chamar($j['a'], 'online', 'entrar_fila', []);
$r = chamar($j['b'], 'online', 'entrar_fila', []);
$ra = chamar($j['a'], 'online', 'status_fila', null);
ok($r['partida'] && $ra['partida'] === $r['partida'], 'fila junta os dois jogadores na mesma partida');
$id = $r['partida'];
$vez = 0;
$r1 = chamar($j['a'], 'partida', 'parimpar', ['id' => $id, 'escolha' => 'impar', 'numero' => 2]);
ok($r1['ok'] && $r1['partida']['jogo']['parimpar']['pendente'], 'online: espera o rival no par ou ímpar');
$r2 = chamar($j['b'], 'partida', 'parimpar', ['id' => $id, 'escolha' => 'impar', 'numero' => 2]);
$pib = $r2['partida']['jogo']['parimpar'];
ok($r2['ok'] && $pib['minha'] === 'par' && $pib['soma'] === 4 && $pib['comeco'] === 'eu' && $r2['partida']['jogo']['minha_vez'],
    'online: o 2º fica com o contrário (par); 2 + 2 = 4, par começa');
for ($i = 0; $i < 400; $i++) {
    $pa = chamar($j['a'], 'partida', 'estado', null, ['id' => $id])['partida'];
    if ($pa['jogo']['fim']) {
        break;
    }
    $quem = $pa['jogo']['minha_vez'] ? 'a' : 'b';
    $pv = $quem === 'a' ? $pa : chamar($j['b'], 'partida', 'estado', null, ['id' => $id])['partida'];
    $outro = $quem === 'a' ? 'b' : 'a';
    if ($i === 0) {
        ok(!chamar($j[$outro], 'partida', 'jogar', ['id' => $id, 'atributo' => 'forca'])['ok'], 'online: recusa jogada fora da vez');
        ok($pa['jogo']['carta']['id'] !== null && !isset($pa['jogo']['montes']), 'online: cada um só vê a própria carta');
    }
    $vals = $pv['jogo']['carta']['valores'];
    arsort($vals);
    chamar($j[$quem], 'partida', 'jogar', ['id' => $id, 'atributo' => array_key_first($vals)]);
}
$pa = chamar($j['a'], 'partida', 'estado', null, ['id' => $id])['partida'];
$pb = chamar($j['b'], 'partida', 'estado', null, ['id' => $id])['partida'];
ok($pa['jogo']['fim'] && $pb['jogo']['fim'], 'partida online termina para os dois');
$res = [$pa['jogo']['fim']['resultado'], $pb['jogo']['fim']['resultado']];
sort($res);
ok($res === ['derrota', 'vitoria'] || $res === ['empate', 'empate'], 'resultados opostos: ' . implode('/', $res));

// Sala com código
$s = chamar($j['a'], 'online', 'criar_sala', []);
ok($s['ok'] && strlen($s['partida']['codigo_sala']) === 6, 'cria sala com código');
ok(!chamar($j['a'], 'online', 'entrar_sala', ['codigo' => $s['partida']['codigo_sala']])['ok'], 'dono não entra na própria sala');
$e = chamar($j['b'], 'online', 'entrar_sala', ['codigo' => strtolower($s['partida']['codigo_sala'])]);
ok($e['ok'] && $e['partida']['jogo']['minhas'] === 12 && $e['partida']['jogo']['parimpar']['pendente'], 'amigo entra pela sala (par ou ímpar)');
$d = chamar($j['b'], 'partida', 'desistir', ['id' => $e['partida']['id']]);
ok($d['partida']['jogo']['fim']['resultado'] === 'derrota', 'desistir encerra com derrota');
$pa = chamar($j['a'], 'partida', 'estado', null, ['id' => $e['partida']['id']])['partida'];
ok($pa['jogo']['fim']['resultado'] === 'vitoria' && $pa['jogo']['fim']['premio']['moedas'] === 0, 'sala entre amigos não dá moedas');
$s = chamar($j['a'], 'online', 'criar_sala', []);
$d = chamar($j['a'], 'partida', 'desistir', ['id' => $s['partida']['id']]);
ok($d['ok'] && $d['partida']['status'] === 'fim', 'cancela sala que ninguém entrou');

echo $falhas ? "\n$falhas teste(s) falharam.\n" : "\nTodos os testes passaram.\n";
exit($falhas ? 1 : 0);
