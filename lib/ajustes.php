<?php
// Balanceamento pelo painel: muda atributos e o golpe de uma carta a partir das Estatísticas, guarda o histórico
// (antes/depois, motivo, quem) e mostra como a carta foi antes e depois de cada ajuste. Dá para desfazer.
// Os ajustes valem por cima do data/cartas.json: o instalar.php reaplica o último de cada carta e campo.
declare(strict_types=1);

require_once __DIR__ . '/cartas.php';

const AJ_GOLPE = ['golpe_valor' => 'Golpe: força (%)', 'golpe_custo' => 'Golpe: custo (energia)'];

/** Campos que dá para ajustar e o valor atual de cada um, direto do banco (inclusive carta desativada). */
function aj_atual(string $id): array
{
    $st = db()->prepare('SELECT valores, habilidade FROM cartas WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) {
        falhar('Carta não encontrada.', 404);
    }
    $v = array_map('intval', json_decode($r['valores'], true) ?: []);
    $h = $r['habilidade'] ? json_decode($r['habilidade'], true) : null;
    if ($h) {
        if ((int)($h['valor'] ?? 0) > 0) { // só golpes que somam % (espiar, trocar, foco... não têm força)
            $v['golpe_valor'] = aj_num('golpe_valor', $h['valor']);
        }
        $v['golpe_custo'] = (int)($h['custo'] ?? 0);
    }
    return $v;
}

/** Valor de um campo: o golpe é % com uma casa decimal (regra do Tiago, 18/12: até 3%, vale quebrado); o resto é inteiro. */
function aj_num(string $campo, $v): int|float
{
    return $campo === 'golpe_valor' ? round((float)$v, 1) : (int)$v;
}

/** Limites de cada campo. */
function aj_limites(string $campo): array
{
    if ($campo === 'golpe_valor') {
        return [0.1, regras_dados()['golpe_max']]; // golpe em %: uma casa decimal (vale 2,4), até 3
    }
    if ($campo === 'golpe_custo') {
        return [1, (int)(regras_dados()['energia']['maximo'] ?? 5)];
    }
    return [1, 99];
}

function aj_gravar(string $id, string $campo, int|float $valor): void
{
    if (isset(AJ_GOLPE[$campo])) {
        $st = db()->prepare('SELECT habilidade FROM cartas WHERE id = ?');
        $st->execute([$id]);
        $h = json_decode((string)$st->fetchColumn(), true);
        if (!$h) {
            return;
        }
        $h[$campo === 'golpe_valor' ? 'valor' : 'custo'] = $valor;
        db()->prepare('UPDATE cartas SET habilidade = ? WHERE id = ?')->execute([json_encode($h, JSON_UNESCAPED_UNICODE), $id]);
        return;
    }
    $st = db()->prepare('SELECT valores FROM cartas WHERE id = ?');
    $st->execute([$id]);
    $v = json_decode((string)$st->fetchColumn(), true) ?: [];
    $v[$campo] = $valor;
    db()->prepare('UPDATE cartas SET valores = ? WHERE id = ?')->execute([json_encode($v), $id]);
}

/** Salva os valores novos de uma carta (só os que mudaram). Devolve quantos campos mudaram. */
function aj_salvar(int $admin, string $id, array $novos, string $motivo): int
{
    $atual = aj_atual($id);
    $motivo = mb_substr(trim($motivo), 0, 200);
    return transacao(function () use ($admin, $id, $novos, $motivo, $atual) {
        $n = 0;
        $agora = date('Y-m-d H:i:s'); // mesmo relógio das estatísticas (antes/depois)
        foreach ($novos as $campo => $valor) {
            $campo = (string)$campo;
            if (!array_key_exists($campo, $atual)) {
                falhar("Campo desconhecido: $campo.");
            }
            $valor = aj_num($campo, $valor);
            [$min, $max] = aj_limites($campo);
            if ($valor < $min || $valor > $max) {
                falhar("Valor fora do limite em $campo ($min a $max).");
            }
            if ($valor === $atual[$campo]) {
                continue;
            }
            db()->prepare('INSERT INTO carta_ajustes (carta_id, campo, antes, depois, motivo, admin_id, criado) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$id, $campo, $atual[$campo], $valor, $motivo, $admin, $agora]);
            aj_gravar($id, $campo, $valor);
            $n++;
        }
        if ($n === 0) {
            falhar('Nada mudou.');
        }
        return $n;
    });
}

/** Desfaz um ajuste (só o mais novo daquela carta e campo, para não embaralhar a ordem). */
function aj_desfazer(int $ajuste): void
{
    transacao(function () use ($ajuste) {
        $st = db()->prepare('SELECT * FROM carta_ajustes WHERE id = ? AND desfeito = 0 FOR UPDATE');
        $st->execute([$ajuste]);
        $a = $st->fetch();
        if (!$a) {
            falhar('Ajuste não encontrado (ou já desfeito).');
        }
        $st = db()->prepare('SELECT MAX(id) FROM carta_ajustes WHERE carta_id = ? AND campo = ? AND desfeito = 0');
        $st->execute([$a['carta_id'], $a['campo']]);
        if ((int)$st->fetchColumn() !== (int)$a['id']) {
            falhar('Desfaça antes o ajuste mais novo desta carta neste atributo.');
        }
        aj_gravar($a['carta_id'], $a['campo'], aj_num($a['campo'], $a['antes']));
        db()->prepare('UPDATE carta_ajustes SET desfeito = 1 WHERE id = ?')->execute([$ajuste]);
    });
}

/** Reaplica os ajustes ativos (o instalar.php recarrega as cartas do cartas.json e chama isto depois). */
function aj_reaplicar(): int
{
    $n = 0;
    $st = db()->query('SELECT a.carta_id, a.campo, a.depois FROM carta_ajustes a
        JOIN (SELECT carta_id, campo, MAX(id) id FROM carta_ajustes WHERE desfeito = 0 GROUP BY carta_id, campo) u ON u.id = a.id');
    foreach ($st->fetchAll() as $a) {
        aj_gravar($a['carta_id'], $a['campo'], aj_num($a['campo'], $a['depois']));
        $n++;
    }
    return $n;
}

/** Desempenho da carta entre duas datas: rodadas e % de vitória (geral e no atributo, quando é um atributo). */
function aj_desempenho(string $id, string $de, string $ate, ?string $atributo): array
{
    $sql = 'SELECT COUNT(*) n, COALESCE(SUM(v), 0) v FROM (
        SELECT IF(vencedor = 1, 1, 0) v FROM stat_rodadas WHERE carta1 = ? AND criado >= ? AND criado < ? AND modo NOT IN (\'treino\',\'tutorial\',\'simulacao\') %s
        UNION ALL
        SELECT IF(vencedor = 2, 1, 0) v FROM stat_rodadas WHERE carta2 = ? AND humano2 = 1 AND criado >= ? AND criado < ? AND modo NOT IN (\'treino\',\'tutorial\',\'simulacao\') %s) x';
    $r = [];
    foreach (['geral' => null, 'atributo' => $atributo] as $k => $atr) {
        if ($k === 'atributo' && $atr === null) {
            continue;
        }
        $extra = $atr === null ? '' : ' AND atributo = ?';
        $args = [$id, $de, $ate];
        if ($atr !== null) {
            $args[] = $atr;
        }
        $args = array_merge($args, $args);
        $st = db()->prepare(sprintf($sql, $extra, $extra));
        $st->execute($args);
        $x = $st->fetch();
        $r[$k] = ['n' => (int)$x['n'], 'taxa' => (int)$x['n'] ? round(100 * (int)$x['v'] / (int)$x['n'], 1) : null];
    }
    return $r;
}

/** Histórico de ajustes (mais novos primeiro), com o desempenho da carta antes e depois de cada um. */
function aj_historico(?string $carta = null, int $dias = 14, int $limite = 100): array
{
    $sql = 'SELECT a.*, u.nome admin FROM carta_ajustes a LEFT JOIN usuarios u ON u.id = a.admin_id';
    $args = [];
    if ($carta !== null) {
        $sql .= ' WHERE a.carta_id = ?';
        $args[] = $carta;
    }
    $st = db()->prepare($sql . ' ORDER BY a.id DESC LIMIT ' . max(1, min(500, $limite)));
    $st->execute($args);
    $atrs = array_column(db()->query('SELECT id FROM atributos')->fetchAll(), 'id');
    $agora = date('Y-m-d H:i:s', time() + 1);
    $out = [];
    foreach ($st->fetchAll() as $a) {
        $t = strtotime($a['criado']);
        $atr = in_array($a['campo'], $atrs, true) ? $a['campo'] : null;
        $out[] = ['id' => (int)$a['id'], 'carta' => $a['carta_id'], 'campo' => $a['campo'], 'antes' => aj_num($a['campo'], $a['antes']), 'depois' => aj_num($a['campo'], $a['depois']),
            'motivo' => $a['motivo'], 'admin' => $a['admin'], 'criado' => $a['criado'], 'desfeito' => (bool)$a['desfeito'],
            'antes_stats' => aj_desempenho($a['carta_id'], date('Y-m-d H:i:s', $t - $dias * 86400), $a['criado'], $atr),
            'depois_stats' => aj_desempenho($a['carta_id'], $a['criado'], $agora, $atr)];
    }
    return $out;
}
