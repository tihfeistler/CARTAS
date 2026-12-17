<?php
// Animes e partes (arcos): criar parte no painel, lançamento com data, cartas da parte com o visual dela,
// renomear em todo lugar (e de novo no instalar.php), História só com parte completa.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/animes_test.php http://127.0.0.1:8099
// Precisa rodar no computador do banco. Cria e apaga uma série de teste; renomeia "Hunter x Hunter" e desfaz no fim.
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/animes.php';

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
    $r = json_decode((string)curl_exec($ch), true) ?? ['ok' => false, 'erro' => 'sem JSON'];
    unset($ch);
    return $r;
}
$s = substr((string)(int)(microtime(true) * 10), -6);
$adm = tempnam(sys_get_temp_dir(), 'adm');
$aid = (int)chamar($adm, 'conta', 'cadastro', ['nome' => "An$s", 'email' => "an$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];
db()->exec("UPDATE usuarios SET admin = 1 WHERE id = $aid");
$jar = tempnam(sys_get_temp_dir(), 'jar');
$uid = (int)chamar($jar, 'conta', 'cadastro', ['nome' => "Ao$s", 'email' => "ao$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];
$titulos = fn() => array_unique(array_column(chamar($jar, 'colecao', 'catalogo')['cartas'] ?? [], 'titulo'));
$parte = "Série $s Clássico";
$nova = fn($i, $mestra = false) => ['nome' => "Herói $s $i", 'titulo' => $parte, 'raridade' => 'rara', 'grupo' => $mestra ? 'C' : 'D', 'elemento' => 'fogo', 'mestra' => $mestra,
    'valores' => ['forca' => 60, 'velocidade' => 60, 'inteligencia' => 60, 'poder' => 60, 'resistencia' => 60, 'espirito' => 60],
    'habilidade' => ['nome' => 'Soco', 'efeito' => 'bonus', 'valor' => 5, 'custo' => 2]];

// Criar a parte com lançamento daqui a 2 dias
$futuro = date('Y-m-d\TH:i', time() + 2 * 86400);
ok(!chamar($jar, 'admin', 'salvar_anime', ['novo' => 1, 'nome' => $parte])['ok'], 'jogador comum não cria parte');
$r = chamar($adm, 'admin', 'salvar_anime', ['novo' => 1, 'serie' => "Série $s", 'parte' => 'Clássico', 'nome' => $parte, 'emblema' => '🌀', 'cor1' => '#112233', 'cor2' => '#445566',
    'sexto' => 'Chakra', 'lancamento' => $futuro]);
$a = array_values(array_filter($r['animes'] ?? [], fn($x) => $x['nome'] === $parte))[0] ?? null;
ok($r['ok'] && $a && !$a['lancado'] && $a['cartas'] === 0 && in_array('sem Mestre', $a['falta'], true), 'parte criada, ainda não lançada, sem cartas');
ok(!chamar($adm, 'admin', 'salvar_anime', ['novo' => 1, 'nome' => 'Dragon Ball'])['ok'], 'não cria parte com nome de anime que já existe');
$res = chamar($adm, 'admin', 'resumo');
ok(in_array($parte, $res['animes'] ?? [], true), 'a parte aparece na lista de animes do formulário de carta');

// Cartas da parte: 11 + Capitã
for ($i = 1; $i <= 12; $i++) {
    $c = chamar($adm, 'admin', 'criar_carta', $nova($i, $i === 12));
    if (!$c['ok']) { echo "   erro: {$c['erro']}\n"; }
}
$vis = json_decode((string)db()->query('SELECT visual FROM cartas WHERE titulo = ' . db()->quote($parte) . ' LIMIT 1')->fetchColumn(), true);
ok(($vis['emblema'] ?? '') === '🌀' && ($vis['sexto'] ?? '') === 'Chakra' && ($vis['cor1'] ?? '') === '#112233', 'cartas novas usam o visual e o 6º atributo da parte');
ok(!chamar($adm, 'admin', 'criar_carta', ['nome' => "Outra Capitã $s"] + $nova(13, true))['ok'], 'a parte só aceita uma Capitã');
ok(!in_array($parte, $titulos(), true), 'antes do lançamento as cartas ficam escondidas dos jogadores');
$a = array_values(array_filter(chamar($adm, 'admin', 'animes')['animes'], fn($x) => $x['nome'] === $parte))[0];
ok($a['cartas'] === 12 && $a['capitas'] === 1 && $a['pronto'] && !$a['falta'], 'parte completa: 12 cartas e Capitã');
$nov = chamar($jar, 'extras', 'novidades');
ok((bool)array_filter($nov['partes'] ?? [], fn($p) => $p['nome'] === $parte && !$p['lancado']), 'faixa Hoje anuncia a parte que vai chegar');

// Lançou
db()->exec('UPDATE animes SET lancamento = NOW() - INTERVAL 1 MINUTE WHERE nome = ' . db()->quote($parte));
ok(in_array($parte, $titulos(), true), 'depois do lançamento as cartas aparecem');
$h = chamar($jar, 'partida', 'historia');
ok((bool)array_filter($h['animes'] ?? [], fn($x) => $x['anime'] === $parte), 'parte completa entra na História como anime próprio');
$nov = chamar($jar, 'extras', 'novidades');
ok((bool)array_filter($nov['partes'] ?? [], fn($p) => $p['nome'] === $parte && $p['lancado']), 'faixa Hoje mostra "parte nova"');

// Parte incompleta não vai para a História
$p2 = "Série $s Shippuden";
chamar($adm, 'admin', 'salvar_anime', ['novo' => 1, 'serie' => "Série $s", 'parte' => 'Shippuden', 'nome' => $p2]);
chamar($adm, 'admin', 'criar_carta', ['titulo' => $p2, 'nome' => "Vilão $s"] + $nova(20));
$h = chamar($jar, 'partida', 'historia');
ok(in_array($p2, $titulos(), true) && !array_filter($h['animes'] ?? [], fn($x) => $x['anime'] === $p2), 'parte sem 12 cartas e Capitã: cartas no jogo, mas fora da História');
ok(!chamar($adm, 'admin', 'apagar_anime', ['nome' => $p2])['ok'], 'não apaga parte que tem cartas');

// Renomear um anime do cartas.json: progresso da História, álbum e eventos acompanham
$orig = 'Hunter x Hunter';
$novo = "Hunter x Hunter $s";
db()->prepare('INSERT INTO historia_progresso (usuario_id, anime, fase, estrelas) VALUES (?, ?, 1, 3)')->execute([$uid, $orig]);
db()->prepare('INSERT INTO albuns_resgatados (usuario_id, anime) VALUES (?, ?)')->execute([$uid, $orig]);
ok(!chamar($adm, 'admin', 'renomear_anime', ['antigo' => $orig, 'novo' => 'Dragon Ball'])['ok'], 'não renomeia para um nome que já existe');
$r = chamar($adm, 'admin', 'renomear_anime', ['antigo' => $orig, 'novo' => $novo]);
$t = $titulos();
ok($r['ok'] && in_array($novo, $t, true) && !in_array($orig, $t, true), "renomeado: $orig → $novo");
$hp = db()->query("SELECT anime FROM historia_progresso WHERE usuario_id = $uid")->fetchColumn();
$al = db()->query("SELECT anime FROM albuns_resgatados WHERE usuario_id = $uid")->fetchColumn();
ok($hp === $novo && $al === $novo, 'progresso da História e álbum do jogador acompanham o nome novo');
$h = chamar($jar, 'partida', 'historia');
$hx = array_values(array_filter($h['animes'] ?? [], fn($x) => $x['anime'] === $novo))[0] ?? null;
ok($hx && $hx['vencidas'] === 1 && count($hx['regras']) === 2, 'História do anime renomeado mantém fases vencidas e as regras especiais');

// O instalar.php recarrega o cartas.json com o nome antigo e reaplica o novo
$out = shell_exec('php ' . escapeshellarg(__DIR__ . '/../instalar.php') . ' 2>&1');
$n = (int)db()->query('SELECT COUNT(*) FROM cartas WHERE titulo = ' . db()->quote($orig))->fetchColumn();
ok($n === 0 && str_contains((string)$out, 'Nomes de anime trocados'), 'instalar.php mantém o nome novo');

// Desfaz (volta ao nome original) e limpa
$r = chamar($adm, 'admin', 'renomear_anime', ['antigo' => $novo, 'novo' => $orig]);
ok($r['ok'] && !(int)db()->query('SELECT COUNT(*) FROM anime_renomes WHERE antigo = ' . db()->quote($orig))->fetchColumn(), 'voltar ao nome original apaga o renome guardado');
db()->exec('DELETE FROM cartas WHERE titulo IN (' . db()->quote($parte) . ', ' . db()->quote($p2) . ')');
db()->exec("DELETE FROM animes WHERE serie = " . db()->quote("Série $s"));

echo $falhas ? "\n$falhas falha(s)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
