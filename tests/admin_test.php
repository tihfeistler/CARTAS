<?php
// Teste do painel do administrador: cartas, envio, eventos, missões e campeonatos.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/admin_test.php http://127.0.0.1:8099
// Precisa rodar no computador do banco (promove a conta com "php instalar.php admin=NOME").
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }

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

$s = substr((string)(int)(microtime(true) * 10), -7);
$adm = tempnam(sys_get_temp_dir(), 'jar');
$jog = tempnam(sys_get_temp_dir(), 'jar');
$jog2 = tempnam(sys_get_temp_dir(), 'jar');
chamar($adm, 'conta', 'cadastro', ['nome' => "Adm$s", 'email' => "adm$s@teste.com", 'senha' => 'segredo1']);
chamar($jog, 'conta', 'cadastro', ['nome' => "Jog$s", 'email' => "jog$s@teste.com", 'senha' => 'segredo1']);
chamar($jog2, 'conta', 'cadastro', ['nome' => "Jogb$s", 'email' => "jogb$s@teste.com", 'senha' => 'segredo1']);

ok(!chamar($adm, 'admin', 'resumo')['ok'], 'conta comum não entra no painel');
exec('php ' . escapeshellarg(__DIR__ . '/../instalar.php') . ' ' . escapeshellarg("admin=Adm$s"), $saida);
ok(str_contains(implode("\n", $saida), 'administradora'), 'instalar.php admin=NOME promove a conta');
$eu = chamar($adm, 'conta', 'eu');
ok($eu['usuario']['admin'] === true, 'conta aparece como admin');
ok(chamar($adm, 'admin', 'resumo')['ok'], 'admin vê o resumo');

$nova = ['nome' => 'Goku', 'versao' => "Teste $s", 'titulo' => 'Dragon Ball', 'personagem' => 'goku', 'raridade' => 'lendaria', 'grupo' => 'A',
    'elemento' => 'fogo', 'valores' => ['forca' => 99, 'velocidade' => 98, 'poder' => 100, 'inteligencia' => 70, 'resistencia' => 97, 'espirito' => 90],
    'habilidade' => ['nome' => 'Kamehameha x100', 'efeito' => 'bonus', 'valor' => 60, 'custo' => 5], 'descricao' => 'Carta de teste'];
$r = chamar($adm, 'admin', 'criar_carta', $nova);
ok($r['ok'] && str_ends_with($r['codigo'], 'A'), 'cria carta nova no grupo A');
$id = $r['id'] ?? '';
$cat = chamar($jog, 'colecao', 'catalogo');
$c = array_column($cat['cartas'], null, 'id')[$id] ?? null;
ok($c && $c['habilidade']['valor'] === 10 && $c['personagem'] === 'goku', 'carta criada aparece no catálogo com golpe (60% vira o teto de 10%) e personagem');
ok(!chamar($jog, 'admin', 'criar_carta', $nova)['ok'], 'jogador comum não cria carta');
ok(!chamar($adm, 'admin', 'criar_carta', ['valores' => ['forca' => 500]] + $nova)['ok'], 'atributo fora de 1-100 é recusado');
$r = chamar($adm, 'admin', 'editar_carta', ['id' => $id, 'valores' => ['forca' => 50] + $nova['valores']] + $nova);
ok($r['ok'], 'edita a carta');
$r = chamar($adm, 'admin', 'editar_carta', ['id' => $id, 'mestra' => true] + $nova);
ok(!$r['ok'] && str_contains($r['erro'] ?? '', 'Mestre'), 'Dragon Ball já tem Capitã: não aceita outra (' . ($r['erro'] ?? '') . ')');
// Catálogo: no máximo uma Capitã por anime, e exatamente uma nos completos (partes novas podem estar sem)
$porAnime = [];
$qtd = [];
foreach ($cat['cartas'] as $k) {
    $porAnime[$k['titulo']] = ($porAnime[$k['titulo']] ?? 0) + ($k['mestra'] ? 1 : 0);
    $qtd[$k['titulo']] = ($qtd[$k['titulo']] ?? 0) + 1;
}
$completos = array_filter($porAnime, fn($t) => $qtd[$t] >= 12, ARRAY_FILTER_USE_KEY);
ok(max($porAnime) === 1 && min($completos) === 1, 'no máximo 1 Capitã por anime, e 1 em cada anime completo (' . array_sum($porAnime) . ' no total)');

$r = chamar($adm, 'admin', 'enviar', ['para' => "Jog$s", 'carta' => $id, 'quantidade' => 2, 'moedas' => 300, 'mensagem' => 'Bem-vindo']);
ok($r['ok'] && $r['enviados'] === 1, 'envia carta e moedas');
$nov = chamar($jog, 'extras', 'novidades');
ok(count($nov['presentes']) === 1 && $nov['presentes'][0]['quantidade'] === 2, 'jogador vê o presente');
$col = chamar($jog, 'colecao', 'minha');
ok(($col['colecao'][$id] ?? 0) === 2, 'carta enviada está na coleção');
ok(chamar($jog, 'conta', 'eu')['usuario']['moedas'] === 800, 'moedas enviadas chegaram');
chamar($jog, 'extras', 'presentes_vistos', []);
ok(count(chamar($jog, 'extras', 'novidades')['presentes']) === 0, 'presente visto some');

// Evento de desconto
$ini = date('Y-m-d\TH:i', time() - 60);
$fim = date('Y-m-d\TH:i', time() + 3600);
ok(chamar($adm, 'admin', 'salvar_evento', ['nome' => "Desconto $s", 'tipo' => 'desconto', 'valor' => 50, 'inicio' => $ini, 'fim' => $fim])['ok'], 'cria evento');
$pac = chamar($jog, 'loja', 'pacotes')['pacotes'][0];
ok($pac['preco'] === intdiv($pac['preco_normal'], 2), 'desconto do evento aparece na loja');

// Missão de abrir pacote
ok(chamar($adm, 'admin', 'salvar_missao', ['titulo' => "Abra 1 pacote $s", 'objetivo' => 'abrir_pacote', 'meta' => 1, 'premio_moedas' => 77, 'premio_carta' => 'goku'])['ok'], 'cria missão');
$mis = array_values(array_filter(chamar($jog, 'extras', 'missoes')['missoes'], fn($m) => $m['titulo'] === "Abra 1 pacote $s"))[0];
ok($mis['progresso'] === 0, 'missão começa zerada');
ok(!chamar($jog, 'extras', 'resgatar', ['id' => $mis['id']])['ok'], 'não resgata antes de completar');
$antes = chamar($jog, 'conta', 'eu')['usuario']['moedas'];
chamar($jog, 'loja', 'abrir', ['pacote' => $pac['id']]);
$mis = array_values(array_filter(chamar($jog, 'extras', 'missoes')['missoes'], fn($m) => $m['id'] === $mis['id']))[0];
ok($mis['progresso'] === 1, 'abrir pacote conta na missão');
$r = chamar($jog, 'extras', 'resgatar', ['id' => $mis['id']]);
ok($r['ok'] && $r['usuario']['moedas'] === $antes - $pac['preco'] + 77, 'resgata o prêmio da missão');
ok(!chamar($jog, 'extras', 'resgatar', ['id' => $mis['id']])['ok'], 'não resgata duas vezes');

require_once __DIR__ . '/../lib/base.php';
// O campeonato semanal desliga os campeonatos de pontos corridos: liga de novo só durante este teste (como faria o painel).
db()->exec("REPLACE INTO config_jogo (caminho, valor) VALUES ('semanal.substitui_campeonatos', '0')");
register_shutdown_function(fn() => db()->exec("DELETE FROM config_jogo WHERE caminho = 'semanal.substitui_campeonatos'"));
// Campeonato: dois inscritos jogam uma sala, vencedor ganha 3 pontos e o prêmio
$r = chamar($adm, 'admin', 'salvar_campeonato', ['nome' => "Copa $s", 'inicio' => $ini, 'fim' => $fim, 'premios' => [['moedas' => 1000, 'carta' => $id]]]);
ok($r['ok'], 'cria campeonato');
$camp = array_values(array_filter(chamar($jog, 'extras', 'campeonatos')['campeonatos'], fn($c) => $c['nome'] === "Copa $s"))[0];
ok(chamar($jog, 'extras', 'inscrever', ['id' => $camp['id']])['ok'] && chamar($jog2, 'extras', 'inscrever', ['id' => $camp['id']])['ok'], 'dois jogadores se inscrevem');
// Partida com amigo (Sala) não conta para o campeonato: os dois se enfrentam no Online casual.
require_once __DIR__ . '/../lib/base.php';
db()->exec('DELETE FROM fila');
chamar($jog, 'online', 'entrar_fila', ['tipo' => 'casual']);
chamar($jog2, 'online', 'entrar_fila', ['tipo' => 'casual']);
$pid = 0;
for ($i = 0; $i < 25 && !$pid; $i++) {
    $pid = (int)(chamar($jog, 'online', 'status_fila')['partida'] ?? 0) ?: (int)(chamar($jog2, 'online', 'status_fila')['partida'] ?? 0);
    usleep(200000);
}
ok($pid > 0, 'os dois inscritos jogam uma partida online');
chamar($jog2, 'partida', 'desistir', ['id' => $pid]);
$camp = array_values(array_filter(chamar($jog, 'extras', 'campeonatos')['campeonatos'], fn($c) => $c['id'] === $camp['id']))[0];
ok($camp['tabela'][0]['nome'] === "Jog$s" && $camp['tabela'][0]['pontos'] === 3, 'vitória vale 3 pontos na tabela');
$antes = chamar($jog, 'conta', 'eu')['usuario']['moedas'];
$r = chamar($adm, 'admin', 'encerrar_campeonato', ['id' => $camp['id']]);
ok($r['ok'] && $r['premiados'][0]['nome'] === "Jog$s", 'encerra e premia o 1º lugar');
ok(chamar($jog, 'conta', 'eu')['usuario']['moedas'] === $antes + 1000, 'prêmio em moedas chegou');
ok(!chamar($adm, 'admin', 'encerrar_campeonato', ['id' => $camp['id']])['ok'], 'não encerra duas vezes');

// ----- Arenas e versos no painel -----
$png = base64_encode((string)file_get_contents('data://image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
ok(!chamar($jog, 'admin', 'salvar_visual', ['tipo' => 'verso', 'nome' => 'X'])['ok'], 'jogador comum não cria verso');
$r = chamar($adm, 'admin', 'salvar_visual', ['tipo' => 'verso', 'nome' => "Verso $s", 'anime' => 'Naruto', 'icone' => '🦊', 'preco' => 250,
    'cor1' => '#ff8800', 'cor2' => '#111111', 'imagem' => ['dados' => $png, 'tipo' => 'image/png']]);
ok($r['ok'] && $r['id'] === "verso-$s", 'admin cria um verso com imagem');
$vid = $r['id'];
$lista = array_column(array_filter(chamar($adm, 'admin', 'visuais')['itens'], fn($i) => $i['tipo'] === 'verso'), null, 'id');
ok(isset($lista[$vid]) && $lista[$vid]['imagem'] && !$lista[$vid]['desenho'] && isset($lista['kame']) && $lista['kame']['desenho'], 'lista mostra imagem nova e desenho pronto dos antigos');
$loja = array_column(chamar($jog, 'loja', 'visuais')['versos'], null, 'id');
ok(isset($loja[$vid]) && $loja[$vid]['preco'] === 250 && !$loja[$vid]['tenho'] && $loja[$vid]['anime'] === 'Naruto', 'verso novo aparece na Loja para comprar');
$r = chamar($adm, 'admin', 'salvar_visual', ['tipo' => 'verso', 'id' => $vid, 'nome' => "Verso $s", 'preco' => 300, 'remover_imagem' => true]);
$loja = array_column(chamar($jog, 'loja', 'visuais')['versos'], null, 'id');
ok($r['ok'] && $loja[$vid]['preco'] === 300 && $loja[$vid]['imagem'] === null, 'editar muda preço e tira a imagem');
ok(!chamar($adm, 'admin', 'salvar_visual', ['tipo' => 'verso', 'nome' => 'Y', 'imagem' => ['dados' => base64_encode('nada'), 'tipo' => 'image/png']])['ok'], 'recusa arquivo que não é imagem');
$r = chamar($adm, 'admin', 'dar_visual', ['tipo' => 'verso', 'id' => $vid, 'para' => "Jog$s"]);
$loja = array_column(chamar($jog, 'loja', 'visuais')['versos'], null, 'id');
ok($r['ok'] && $r['enviados'] === 1 && $loja[$vid]['tenho'], 'dar verso para um jogador');
$nov = chamar($jog, 'extras', 'novidades');
ok(str_contains(json_encode($nov, JSON_UNESCAPED_UNICODE), "Verso $s"), 'jogador recebe o aviso do presente');
ok(chamar($jog, 'loja', 'usar_visual', ['tipo' => 'verso', 'id' => $vid])['ok'], 'jogador usa o verso que ganhou');
chamar($adm, 'admin', 'ativar_visual', ['tipo' => 'verso', 'id' => $vid, 'ativo' => false]);
$v = chamar($jog, 'loja', 'visuais');
ok(!in_array($vid, array_column($v['versos'], 'id'), true) && $v['escolha']['verso'] === 'kame', 'desativado some da Loja e o jogador volta ao padrão');
$r = chamar($adm, 'admin', 'salvar_visual', ['tipo' => 'arena', 'nome' => "Arena $s", 'icone' => '🌲', 'preco' => 0]);
$loja = array_column(chamar($jog2, 'loja', 'visuais')['arenas'], null, 'id');
ok($r['ok'] && $loja[$r['id']]['tenho'] && $loja[$r['id']]['desenho'] === false, 'arena grátis criada já é de todos (com desenho de reserva)');
chamar($adm, 'admin', 'ativar_visual', ['tipo' => 'arena', 'id' => $r['id'], 'ativo' => false]);

// limpa o evento de desconto para não atrapalhar outros testes
foreach (chamar($adm, 'admin', 'eventos')['eventos'] as $e) {
    if ($e['nome'] === "Desconto $s") {
        chamar($adm, 'admin', 'apagar_evento', ['id' => $e['id']]);
    }
}
echo $falhas ? "\n$falhas teste(s) falharam.\n" : "\nTodos os testes passaram.\n";
exit($falhas ? 1 : 0);
