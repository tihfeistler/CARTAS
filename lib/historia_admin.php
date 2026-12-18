<?php
// Painel do admin, aba História: de cada anime, intro e fala de derrota do chefe, as 2 regras do anime, o enredo
// (capítulos, rival e falas de cada duelo, chefe e epílogo) e as peculiaridades de cada um dos 12 combates (regras da
// partida e regra do deck). Base: data/historia.json; ajustes guardados em historia_ajustes. Voltar ao padrão apaga o
// ajuste e volta ao arquivo. Lógica da partida: lib/historia.php.
declare(strict_types=1);

require_once __DIR__ . '/historia.php';
require_once __DIR__ . '/cartas.php';

const HA_TIPOS = ['bonus' => 'Bônus de atributo do inimigo (+%)', 'bloqueio' => 'Atributo bloqueado', 'energia' => 'Inimigo começa com golpe pronto',
    'invertido' => 'Atributo invertido (vence o menor)', 'casa' => 'Cartas do anime ganham (+%)', 'forte' => 'Chefe mais forte (+% em tudo)',
    'elemento' => 'Vantagem de elemento (+%)', 'sem_capita' => 'Mestre sem poder', 'sem_golpe' => 'Sem golpes',
    'sem_efeito' => 'Um tipo de golpe proibido'];
const HA_MAX_PECULIARIDADES = 4; // por combate

/** Anime (nome original) com intro, derrota, regras, enredo, peculiaridades por combate e se tem ajuste do painel. */
function ha_lista(): array
{
    $ajustados = db()->query('SELECT anime FROM historia_ajustes')->fetchAll(PDO::FETCH_COLUMN);
    $total = count(hist_cfg()['fases']);
    $r = [];
    foreach (hist_dados(null, true) as $nome => $x) {
        $fases = [];
        for ($i = 1; $i <= $total; $i++) {
            $f = (array)($x['fases'][$i] ?? []);
            $fases[] = ['fase' => $i, 'lider' => (string)($f['lider'] ?? ''), 'antes' => (string)($f['antes'] ?? ''), 'depois' => (string)($f['depois'] ?? ''),
                'regras' => array_values(array_map('ha_regra_limpa', (array)($f['regras'] ?? []))),
                'entrada' => (array)($f['entrada'] ?? []) + hist_entrada_vazia()];
        }
        $r[] = ['anime' => $nome, 'intro' => (string)($x['intro'] ?? ''), 'derrota' => (string)($x['derrota'] ?? ''),
            'regras' => array_map('ha_regra_limpa', $x['regras'] ?? []), 'mudado' => in_array($nome, $ajustados, true),
            'capitulos' => array_values((array)($x['capitulos'] ?? [])), 'fases' => $fases, 'chefe' => (string)($x['chefe'] ?? ''),
            'final' => (string)($x['final'] ?? ''), 'chefe_padrao' => hist_chefe_padrao($nome)];
    }
    $cfg = hist_cfg()['fases'];
    require_once __DIR__ . '/grupos.php';
    return ['anime' => $r, 'tipos' => HA_TIPOS, 'efeitos' => HIST_EFEITOS, 'classes' => array_keys(gr_lista()), 'max_peculiaridades' => HA_MAX_PECULIARIDADES,
        'fases_cfg' => array_map(fn($f) => ['nome' => $f['nome'], 'nivel' => $f['nivel']], $cfg),
        'atributos' => array_map(fn($a) => ['id' => $a['id'], 'nome' => $a['nome']], atributos())];
}

function ha_regra_limpa(array $g): array
{
    return ['tipo' => $g['tipo'], 'atributo' => $g['atributo'] ?? null, 'valor' => regras_pct($g['valor'] ?? 0), 'nome' => (string)($g['nome'] ?? ''),
        'efeito' => (string)($g['efeito'] ?? '')];
}

/** Valida uma regra (do anime ou peculiaridade de um combate). */
function ha_regra(array $g, string $onde): array
{
    $tipo = (string)($g['tipo'] ?? '');
    if (!isset(HA_TIPOS[$tipo])) {
        falhar("$onde: tipo de regra inválido.");
    }
    $atr = ($g['atributo'] ?? '') ?: null;
    if (in_array($tipo, ['bonus', 'bloqueio', 'invertido'], true) && !in_array($atr, array_column(atributos(), 'id'), true)) {
        falhar("$onde: " . HA_TIPOS[$tipo] . ': escolha um atributo.');
    }
    if (!in_array($tipo, ['bonus', 'bloqueio', 'invertido'], true)) {
        $atr = null;
    }
    $valor = round((float)($g['valor'] ?? 0) * 2) / 2;
    if ($valor < 0 || $valor > REGRAS_BONUS_MAX) {
        falhar("$onde: o valor de uma regra vai de 0 a 5% (vale quebrado, como 3,5).");
    }
    $nome = trim((string)($g['nome'] ?? ''));
    if (mb_strlen($nome) < 2 || mb_strlen($nome) > 40) {
        falhar("$onde: cada regra precisa de um nome de 2 a 40 letras.");
    }
    $r = ['tipo' => $tipo, 'atributo' => $atr, 'valor' => $valor, 'nome' => $nome];
    if ($tipo === 'sem_efeito') {
        $ef = (string)($g['efeito'] ?? '');
        if (!isset(HIST_EFEITOS[$ef])) {
            falhar("$onde: escolha o tipo de golpe proibido.");
        }
        $r['efeito'] = $ef;
    }
    return $r;
}

/** Valida a regra do deck de um combate (vazia = qualquer deck). */
function ha_entrada(array $e, string $onde): array
{
    $cat = catalogo();
    $titulos = array_unique(array_column($cat, 'titulo'));
    $ent = hist_entrada_vazia();
    foreach (['animes', 'classes', 'elementos', 'proibidas'] as $k) {
        $ent[$k] = array_values(array_unique(array_filter(array_map(fn($v) => trim((string)$v), (array)($e[$k] ?? [])))));
    }
    foreach ($ent['animes'] as $a) {
        if (!in_array($a, $titulos, true)) {
            falhar("$onde: anime da regra do deck não encontrado ($a).");
        }
    }
    foreach ($ent['elementos'] as $el) {
        if (!isset(regras_dados()['elementos'][$el])) {
            falhar("$onde: elemento inválido ($el).");
        }
    }
    foreach ($ent['proibidas'] as $id) {
        if (!isset($cat[$id])) {
            falhar("$onde: carta proibida não encontrada ($id).");
        }
    }
    $ent['raridade_max'] = (string)($e['raridade_max'] ?? '');
    if ($ent['raridade_max'] !== '' && !in_array($ent['raridade_max'], RARIDADES, true)) {
        falhar("$onde: raridade inválida.");
    }
    $ent['minimo'] = max(0, min((int)config('tamanho_deck'), (int)($e['minimo'] ?? 0)));
    if ($ent['animes'] || $ent['classes'] || $ent['elementos'] || $ent['raridade_max'] !== '') { // dá para montar um deck assim?
        require_once __DIR__ . '/crossover.php';
        $cabem = count(array_filter(catalogo_sorteio(), fn($c) => cx_carta_cabe($c, $ent) && !in_array($c['id'], $ent['proibidas'], true)));
        if ($cabem < cx_minimo($ent)) {
            falhar("$onde: só existem $cabem cartas que cumprem a regra do deck (precisa de " . cx_minimo($ent) . '). Diminua o mínimo ou abra mais a regra.');
        }
    }
    return $ent;
}

/** Chefe de sempre do anime (sem o enredo): a versão mais forte da carta Mestre. */
function hist_chefe_padrao(string $anime): string
{
    return (string)(hist_animes()[$anime]['chefe_padrao'] ?? '');
}

/**
 * Valida e guarda os ajustes de um anime. Sempre: intro, derrota e as regras do anime (até 2). Com 'fases' (12 combates:
 * rival, falas, peculiaridades e regra do deck), 'capitulos', 'chefe' e 'final', também o enredo.
 */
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
    $regras = [];
    foreach (array_slice((array)($in['regras'] ?? []), 0, 2) as $g) {
        $regras[] = ha_regra((array)$g, 'Regra do anime');
    }
    if (!$regras) {
        falhar('Um anime precisa de pelo menos uma regra.');
    }
    $dados = ['intro' => $intro, 'derrota' => $derrota, 'regras' => $regras];
    if (isset($in['fases'])) {
        $cat = catalogo();
        $total = count(hist_cfg()['fases']);
        $fases = [];
        foreach ((array)$in['fases'] as $f) {
            $n = (int)($f['fase'] ?? 0);
            if ($n < 1 || $n > $total) {
                falhar('Combate inválido.');
            }
            $onde = $n === $total ? 'Chefe' : "Duelo $n";
            $x = [];
            $lider = trim((string)($f['lider'] ?? ''));
            if ($lider !== '' && $n < $total) {
                if (!isset($cat[$lider])) {
                    falhar("$onde: carta do rival não encontrada.");
                }
                $x['lider'] = $lider;
            }
            foreach (['antes', 'depois'] as $k) {
                $t = trim((string)($f[$k] ?? ''));
                if (mb_strlen($t) > 300) {
                    falhar("$onde: cada fala pode ter até 300 letras.");
                }
                if ($t !== '' && $n < $total) {
                    $x[$k] = $t;
                }
            }
            $pec = (array)($f['regras'] ?? []);
            if (count($pec) > HA_MAX_PECULIARIDADES) {
                falhar("$onde: no máximo " . HA_MAX_PECULIARIDADES . ' peculiaridades por combate.');
            }
            foreach ($pec as $g) {
                $x['regras'][] = ha_regra((array)$g, $onde);
            }
            $ent = ha_entrada((array)($f['entrada'] ?? []), $onde);
            if ($ent !== hist_entrada_vazia()) {
                $x['entrada'] = $ent;
            }
            if ($x) {
                $fases[$n] = $x;
            }
        }
        $caps = [];
        foreach (array_slice((array)($in['capitulos'] ?? []), 0, $total - 1) as $c) {
            $tit = trim((string)($c['titulo'] ?? ''));
            $narr = trim((string)($c['narracao'] ?? ''));
            $de = (int)($c['de'] ?? 0);
            if (mb_strlen($tit) < 2 || mb_strlen($tit) > 60) {
                falhar('Cada capítulo precisa de um título de 2 a 60 letras.');
            }
            if (mb_strlen($narr) > 600) {
                falhar("Capítulo \"$tit\": a narração pode ter até 600 letras.");
            }
            if ($de < 1 || $de > $total - 1) {
                falhar("Capítulo \"$tit\": precisa começar num duelo de 1 a " . ($total - 1) . '.');
            }
            if (in_array($de, array_column($caps, 'de'), true)) {
                falhar("Dois capítulos começam no duelo $de.");
            }
            $caps[] = ['titulo' => $tit, 'narracao' => $narr, 'de' => $de];
        }
        usort($caps, fn($a, $b) => $a['de'] <=> $b['de']);
        if ($caps && $caps[0]['de'] !== 1) {
            falhar('O primeiro capítulo precisa começar no duelo 1.');
        }
        $chefe = trim((string)($in['chefe'] ?? ''));
        if ($chefe !== '' && !isset($cat[$chefe])) {
            falhar('Carta do chefe não encontrada.');
        }
        $final = trim((string)($in['final'] ?? ''));
        if (mb_strlen($final) > 600) {
            falhar('O epílogo pode ter até 600 letras.');
        }
        $dados += ['capitulos' => $caps, 'fases' => (object)$fases, 'chefe' => $chefe, 'final' => $final];
    }
    db()->prepare('INSERT INTO historia_ajustes (anime, dados, admin_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE dados = VALUES(dados), admin_id = VALUES(admin_id)')
        ->execute([$anime, json_encode($dados, JSON_UNESCAPED_UNICODE), $admin]);
    hist_dados(null, true);
    hist_animes(true); // o chefe pode ter mudado
}

/** Volta um anime ao que está no data/historia.json. */
function ha_padrao(string $anime): void
{
    db()->prepare('DELETE FROM historia_ajustes WHERE anime = ?')->execute([$anime]);
    hist_dados(null, true);
    hist_animes(true);
}
