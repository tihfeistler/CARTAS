<?php
// Painel do admin, aba História: intro, fala de derrota e as 2 regras de cada anime (data/historia.json), com ajustes
// guardados em historia_ajustes. Voltar ao padrão apaga o ajuste e volta ao arquivo. Lógica da partida: lib/historia.php.
declare(strict_types=1);

require_once __DIR__ . '/historia.php';
require_once __DIR__ . '/cartas.php';

const HA_TIPOS = ['bonus' => 'Bônus de atributo do inimigo (+%)', 'bloqueio' => 'Atributo bloqueado', 'energia' => 'Inimigo começa com golpe pronto',
    'invertido' => 'Atributo invertido (vence o menor)', 'casa' => 'Cartas do anime ganham (+%)', 'forte' => 'Chefe mais forte (+% em tudo)',
    'elemento' => 'Vantagem de elemento (+%)', 'sem_capita' => 'Mestre sem poder', 'sem_golpe' => 'Sem golpes'];

/** Anime (nome original) com intro, derrota, regras e se tem ajuste do painel. */
function ha_lista(): array
{
    $ajustados = db()->query('SELECT anime FROM historia_ajustes')->fetchAll(PDO::FETCH_COLUMN);
    $r = [];
    foreach (hist_dados(null, true) as $nome => $x) {
        $r[] = ['anime' => $nome, 'intro' => (string)($x['intro'] ?? ''), 'derrota' => (string)($x['derrota'] ?? ''),
            'regras' => array_map(fn($g) => ['tipo' => $g['tipo'], 'atributo' => $g['atributo'] ?? null, 'valor' => (int)($g['valor'] ?? 0),
                'nome' => (string)($g['nome'] ?? '')], $x['regras'] ?? []), 'mudado' => in_array($nome, $ajustados, true)];
    }
    return ['anime' => $r, 'tipos' => HA_TIPOS, 'atributos' => array_map(fn($a) => ['id' => $a['id'], 'nome' => $a['nome']], atributos())];
}

/** Valida e guarda os ajustes de um anime (intro, derrota e até 2 regras). */
function ha_salvar(string $anime, array $in, int $admin): void
{
    $base = hist_dados(null, true);
    if (!isset($base[$anime])) {
        falhar('Anime não encontrado na História.');
    }
    $intro = trim((string)($in['intro'] ?? ''));
    $derrota = trim((string)($in['derrota'] ?? ''));
    if (mb_strlen($intro) > 400 || mb_strlen($derrota) > 300) {
        falhar('A intro pode ter até 400 letras e a derrota até 300.');
    }
    $atributos = array_column(atributos(), 'id');
    $regras = [];
    foreach (array_slice((array)($in['regras'] ?? []), 0, 2) as $g) {
        $tipo = (string)($g['tipo'] ?? '');
        if (!isset(HA_TIPOS[$tipo])) {
            falhar('Tipo de regra inválido.');
        }
        $atr = ($g['atributo'] ?? '') ?: null;
        if (in_array($tipo, ['bonus', 'bloqueio', 'invertido'], true) && !in_array($atr, $atributos, true)) {
            falhar(HA_TIPOS[$tipo] . ': escolha um atributo.');
        }
        if (!in_array($tipo, ['bonus', 'bloqueio', 'invertido'], true)) {
            $atr = null;
        }
        $valor = (int)($g['valor'] ?? 0);
        if ($valor < 0 || $valor > 100) {
            falhar('O valor de uma regra vai de 0 a 100.');
        }
        $nome = trim((string)($g['nome'] ?? ''));
        if (mb_strlen($nome) < 2 || mb_strlen($nome) > 40) {
            falhar('Cada regra precisa de um nome de 2 a 40 letras.');
        }
        $regras[] = ['tipo' => $tipo, 'atributo' => $atr, 'valor' => $valor, 'nome' => $nome];
    }
    if (!$regras) {
        falhar('Um anime precisa de pelo menos uma regra.');
    }
    db()->prepare('INSERT INTO historia_ajustes (anime, dados, admin_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE dados = VALUES(dados), admin_id = VALUES(admin_id)')
        ->execute([$anime, json_encode(['intro' => $intro, 'derrota' => $derrota, 'regras' => $regras], JSON_UNESCAPED_UNICODE), $admin]);
    hist_dados(null, true);
}

/** Volta um anime ao que está no data/historia.json. */
function ha_padrao(string $anime): void
{
    db()->prepare('DELETE FROM historia_ajustes WHERE anime = ?')->execute([$anime]);
    hist_dados(null, true);
}
