<?php
// Grupos por versão (18/12): no data/grupos.json, "!id-da-versão" tira só aquela versão de um grupo.
// O Eren Titã Fundador fica só nos Titãs (a Tropa de Exploração luta contra ele); as outras versões do Eren seguem nos dois.
// Também confere que nenhuma carta ficou com a descrição genérica antiga.
// Uso: php tests/rodar.php grupos_versao
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
require __DIR__ . '/../lib/base.php';
require_once __DIR__ . '/../lib/cartas.php';
require_once __DIR__ . '/../lib/decks.php';
require_once __DIR__ . '/../lib/regras.php';
require_once __DIR__ . '/../lib/partida.php';

$falhas = 0;
function ok(bool $c, string $msg): void
{
    global $falhas;
    echo ($c ? '  ok  ' : 'FALHOU ') . $msg . "\n";
    $falhas += $c ? 0 : 1;
}

$tags = fn(string $id) => json_decode((string)db()->query('SELECT tags FROM cartas WHERE id = ' . db()->quote($id))->fetchColumn(), true) ?: [];
ok($tags('eren-yeager-tita-fundador') === ['Titãs'], 'Eren Titã Fundador: só Titãs (' . implode(', ', $tags('eren-yeager-tita-fundador')) . ')');
foreach (['eren-yeager', 'eren-yeager-tita-de-ataque', 'eren-yeager-marley'] as $id) {
    ok(in_array('Tropa de Exploração', $tags($id), true) && in_array('Titãs', $tags($id), true), "$id: Tropa de Exploração e Titãs");
}

// Sinergia no deck pronto do Treino de Attack on Titan: anime 3% + Titãs 2% = 5%, mas para no teto de 3% (regra do Tiago, 18/12).
$deck = treino_deck('Attack on Titan');
$cat = catalogo_partida();
$e = ['sinergia' => ['1' => regras_sinergia($deck, $cat, config('sinergia'))],
      'sinergia_grupos' => ['1' => regras_sinergia_grupos($deck, $cat, config('sinergia_grupo'))]];
if (in_array('eren-yeager-tita-fundador', $deck, true)) {
    $x = regras_extras($e, 1, 'eren-yeager-tita-fundador', $cat, '', 0, regras_dados());
    ok(($x['sinergia'] ?? 0) === 3, 'sinergia do Fundador no deck do Treino: ' . ($x['sinergia'] ?? 0) . '%');
}

$genericas = (int)db()->query("SELECT COUNT(*) FROM cartas WHERE criada_admin = 0 AND (descricao LIKE '% na fase %'
    OR descricao LIKE '%Aguenta qualquer pancada%' OR descricao LIKE '%Lutador de linha de frente%' OR descricao LIKE '%Rápido e difícil de acertar%'
    OR descricao LIKE '%Especialista em técnicas%' OR descricao LIKE '%Estrategista que vence pela cabeça%' OR descricao LIKE '%Equilibrado em tudo%')")->fetchColumn();
ok($genericas === 0, "nenhuma descrição genérica ($genericas)");

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
