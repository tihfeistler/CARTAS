<?php
// Painel do admin, aba "Temporada e Passe": a temporada atual (nome, data de fim, tema do Passe e prêmios por divisão)
// e a PRÓXIMA temporada, preparada com antecedência (linha em temporadas com planejada = 1; começa sozinha quando a
// atual acabar, com a duração escolhida). Sem nada escolhido, vale o config.php (rodízio de temas e prêmios padrão).
declare(strict_types=1);

require_once __DIR__ . '/ranqueado.php';
require_once __DIR__ . '/passe.php';
require_once __DIR__ . '/visual.php';

/** Todos os itens visuais como "tipo:id" => dados (para escolher prêmios e itens do Passe). */
function ta_itens(): array
{
    $r = [];
    foreach (array_keys(VISUAL_TIPOS) as $tipo) {
        foreach (visual_itens($tipo, true) as $id => $i) {
            $r["$tipo:$id"] = ['ref' => "$tipo:$id", 'tipo' => $tipo, 'nome' => $i['nome'], 'icone' => $i['icone'], 'preco' => $i['preco'], 'ativo' => $i['ativo']];
        }
    }
    return $r;
}

/** Tema do Passe de uma temporada no formato do painel (itens como "tipo:id"). */
function ta_tema_painel(int $tid): array
{
    $t = ps_tema($tid);
    return ['nome' => $t['nome'], 'icone' => $t['icone'], 'cor1' => $t['cor1'], 'cor2' => $t['cor2'], 'animes' => $t['animes'],
        'itens' => array_map(fn($i) => $i ? $i[0] . ':' . $i[1] : '', array_pad(array_slice($t['itens'], 0, 4), 4, null)),
        'do_painel' => !empty($t['painel'])];
}

/** Prêmios por divisão no formato do painel. */
function ta_premios_painel(int $tid): array
{
    $r = [];
    foreach (rq_premios($tid) as $d) {
        $r[$d['id']] = ['moedas' => (int)($d['premio']['moedas'] ?? 0), 'itens' => array_map(fn($x) => $x[0] . ':' . $x[1], $d['premio']['itens'] ?? [])];
    }
    return $r;
}

function ta_formatar(array $t): array
{
    $tid = (int)$t['id'];
    $premiado = db()->prepare('SELECT COUNT(*) FROM passe WHERE premium = 1 AND temporada_id = ?');
    $premiado->execute([$tid]);
    return ['id' => $tid, 'nome' => $t['nome'], 'inicio' => $t['inicio'], 'fim' => $t['fim'], 'dias' => $t['dias'] !== null ? (int)$t['dias'] : null,
        'planejada' => (bool)$t['planejada'], 'tema' => ta_tema_painel($tid), 'tema_auto' => empty(json_decode((string)$t['tema'], true)),
        'premios' => ta_premios_painel($tid), 'premios_auto' => empty(json_decode((string)$t['premios'], true)), 'premium' => (int)$premiado->fetchColumn(),
        'trilhas' => ta_trilhas_painel($tid), 'trilhas_auto' => !ps_trilhas($tid)['painel'], 'itens_niveis' => ta_niveis_itens($tid)];
}

/** Prêmios por nível do Passe no formato do painel: [nível, grátis, premium] com "tipo:valor" ('' = moedas padrão). */
function ta_trilhas_painel(int $tid): array
{
    $t = ps_trilhas($tid);
    $niveis = array_unique(array_merge(array_keys($t['g']), array_keys($t['p'])));
    sort($niveis);
    $ref = fn($d) => $d ? $d[0] . ':' . $d[1] : '';
    return array_map(fn($n) => [(int)$n, $ref($t['g'][$n] ?? null), $ref($t['p'][$n] ?? null)], $niveis);
}

/** Valida os prêmios por nível vindos do painel. null = os do config.php. */
function ta_validar_trilhas($in): ?string
{
    if (!is_array($in) || !empty($in['auto'])) {
        return null;
    }
    $max = (int)ps_cfg()['niveis'];
    $raridades = ['comum', 'incomum', 'rara', 'epica', 'lendaria', 'mitica', 'divina'];
    $r = ['g' => [], 'p' => []];
    foreach (array_slice((array)($in['niveis'] ?? []), 0, 2 * $max) as $linha) {
        [$n, $g, $p] = array_pad(array_values((array)$linha), 3, '');
        $n = (int)$n;
        if ($n < 1 || $n > $max) {
            falhar("Nível do Passe inválido: use de 1 a $max.");
        }
        foreach (['g' => $g, 'p' => $p] as $tr => $v) {
            $v = trim((string)$v);
            if ($v === '') {
                continue;
            }
            [$tipo, $val] = array_pad(explode(':', $v, 2), 2, '');
            $nomeTr = $tr === 'g' ? 'grátis' : 'premium';
            if ($tipo === 'moedas' && ctype_digit($val) && (int)$val >= 1 && (int)$val <= 100000) {
                $r[$tr][$n] = ['moedas', (int)$val];
            } elseif ($tipo === 'carta' && in_array($val, $raridades, true)) {
                $r[$tr][$n] = ['carta', $val];
            } elseif ($tipo === 'item' && in_array($val, ['0', '1', '2', '3'], true)) {
                $r[$tr][$n] = ['item', (int)$val];
            } else {
                falhar("Nível $n ($nomeTr): prêmio inválido. Moedas de 1 a 100000, carta de uma raridade ou item 1 a 4 do tema.");
            }
        }
    }
    ksort($r['g']);
    ksort($r['p']);
    return json_encode(['g' => (object)$r['g'], 'p' => (object)$r['p']]);
}

/** Tudo para a aba do painel. */
function ta_tela(): array
{
    $atual = rq_temporada();
    $row = fn($id) => db()->query('SELECT * FROM temporadas WHERE id = ' . (int)$id)->fetch();
    $plan = db()->query('SELECT * FROM temporadas WHERE encerrada = 0 AND planejada = 1 ORDER BY id LIMIT 1')->fetch();
    $hist = db()->query('SELECT t.id, t.nome, t.inicio, t.fim, (SELECT COUNT(*) FROM temporada_resultados r WHERE r.temporada_id = t.id) AS jogadores
        FROM temporadas t WHERE t.encerrada = 1 ORDER BY t.id DESC LIMIT 8')->fetchAll();
    $temas = array_map(fn($t) => ['nome' => $t['nome'], 'icone' => $t['icone'], 'cor1' => $t['cor1'], 'cor2' => $t['cor2'], 'animes' => $t['animes'] ?? [],
        'itens' => array_map(fn($i) => $i[0] . ':' . $i[1], $t['itens'] ?? [])], ps_cfg()['temas']);
    return ['atual' => ta_formatar($row($atual['id'])) + ['segundos_restantes' => $atual['segundos_restantes'],
            'jogadores' => (int)db()->query('SELECT COUNT(*) FROM usuarios WHERE jogos_temporada > 0')->fetchColumn()],
        'proxima' => $plan ? ta_formatar($plan) : null,
        'dias_padrao' => (int)(config('ranqueado')['dias'] ?? 30),
        'divisoes' => array_map(fn($d) => ['id' => $d['id'], 'nome' => $d['nome'], 'icone' => $d['icone'], 'min' => (int)$d['min']], rq_divisoes()),
        'temas' => $temas, 'itens' => array_values(ta_itens()), 'historico' => array_map(fn($h) => $h + ['jogadores' => (int)$h['jogadores']], $hist),
        // posição dos 4 itens do tema nos prêmios do Passe (config passe.gratis/premium: ['item', N])
        'itens_niveis' => ta_niveis_itens()];
}

/** Em que nível e trilha cada item do tema (0-3) é entregue no Passe (da temporada, ou do config sem $tid). */
function ta_niveis_itens(?int $tid = null): array
{
    $c = ps_cfg();
    $t = $tid ? ps_trilhas($tid) : ['g' => $c['gratis'], 'p' => $c['premium']];
    $r = [[], [], [], []];
    foreach (['g' => 'grátis', 'p' => 'premium'] as $k => $nome) {
        foreach ($t[$k] as $nivel => $def) {
            if (($def[0] ?? '') === 'item' && isset($r[(int)$def[1]])) {
                $r[(int)$def[1]][] = "nível $nivel ($nome)";
            }
        }
    }
    return array_map(fn($x) => implode(', ', $x), $r);
}

/** Valida o tema vindo do painel. null = automático (rodízio do config). */
function ta_validar_tema($in): ?string
{
    if (!is_array($in) || !empty($in['auto'])) {
        return null;
    }
    $nome = trim((string)($in['nome'] ?? ''));
    if (mb_strlen($nome) < 2) {
        falhar('Dê um nome ao tema do Passe.');
    }
    $cor = fn($v, $p) => preg_match('/^#[0-9a-fA-F]{6}$/', (string)$v) ? strtolower((string)$v) : $p;
    $titulos = array_unique(array_column(catalogo(), 'titulo'));
    $animes = array_values(array_unique(array_filter(array_map(fn($a) => trim((string)$a), (array)($in['animes'] ?? [])))));
    if (count($animes) > 8) {
        falhar('No máximo 8 animes em destaque no Passe.');
    }
    foreach ($animes as $a) {
        if (!in_array($a, $titulos, true)) {
            falhar("Anime não encontrado: $a");
        }
    }
    $todos = ta_itens();
    $itens = [];
    foreach (array_pad(array_slice((array)($in['itens'] ?? []), 0, 4), 4, '') as $ref) {
        $ref = trim((string)$ref);
        if ($ref !== '' && !isset($todos[$ref])) {
            falhar("Item do Passe não encontrado: $ref");
        }
        $itens[] = $ref;
    }
    return json_encode(['nome' => mb_substr($nome, 0, 40), 'icone' => mb_substr(trim((string)($in['icone'] ?? '')), 0, 4) ?: '🎟️',
        'cor1' => $cor($in['cor1'] ?? '', '#a78bfa'), 'cor2' => $cor($in['cor2'] ?? '', '#140a1f'), 'animes' => $animes, 'itens' => $itens], JSON_UNESCAPED_UNICODE);
}

/** Valida os prêmios por divisão. null = os do config.php. */
function ta_validar_premios($in): ?string
{
    if (!is_array($in) || !empty($in['auto'])) {
        return null;
    }
    $todos = ta_itens();
    $r = [];
    foreach (rq_divisoes() as $d) {
        $p = (array)($in[$d['id']] ?? []);
        $itens = [];
        foreach (array_slice((array)($p['itens'] ?? []), 0, 12) as $ref) {
            $ref = trim((string)$ref);
            if ($ref === '') {
                continue;
            }
            if (!isset($todos[$ref])) {
                falhar("{$d['nome']}: item não encontrado ($ref).");
            }
            $itens[] = $ref;
        }
        $r[$d['id']] = ['moedas' => max(0, min(100000, (int)($p['moedas'] ?? 0))), 'itens' => array_values(array_unique($itens))];
    }
    return json_encode($r, JSON_UNESCAPED_UNICODE);
}

/** Salva a temporada atual ('atual') ou a próxima ('proxima', cria se não existe). */
function ta_salvar(array $in): array
{
    $alvo = ($in['alvo'] ?? '') === 'proxima' ? 'proxima' : 'atual';
    $nome = trim((string)($in['nome'] ?? ''));
    if (mb_strlen($nome) < 2 || mb_strlen($nome) > 60) {
        falhar('O nome da temporada precisa ter de 2 a 60 letras.');
    }
    $tema = ta_validar_tema($in['tema'] ?? null);
    $premios = ta_validar_premios($in['premios'] ?? null);
    $trilhas = ta_validar_trilhas($in['trilhas'] ?? null);
    if ($alvo === 'atual') {
        $t = rq_temporada();
        $fim = strtotime(str_replace('T', ' ', (string)($in['fim'] ?? '')));
        if ($fim === false) {
            falhar('Data de fim inválida.');
        }
        if ($fim < time() + 600) {
            falhar('O fim precisa ser pelo menos 10 minutos depois de agora. Para acabar já, use "Encerrar temporada agora".');
        }
        if ($fim > strtotime($t['inicio']) + 180 * 86400) {
            falhar('Uma temporada pode durar no máximo 180 dias.');
        }
        db()->prepare('UPDATE temporadas SET nome = ?, fim = ?, tema = ?, premios = ?, trilhas = ? WHERE id = ? AND encerrada = 0')
            ->execute([$nome, date('Y-m-d H:i:s', $fim), $tema, $premios, $trilhas, $t['id']]);
        return ['id' => $t['id']];
    }
    $dias = (int)($in['dias'] ?? 0);
    if ($dias < 1 || $dias > 180) {
        falhar('A próxima temporada precisa durar de 1 a 180 dias.');
    }
    $plan = db()->query('SELECT id FROM temporadas WHERE encerrada = 0 AND planejada = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($plan) {
        db()->prepare('UPDATE temporadas SET nome = ?, dias = ?, tema = ?, premios = ?, trilhas = ? WHERE id = ?')->execute([$nome, $dias, $tema, $premios, $trilhas, $plan]);
        return ['id' => (int)$plan];
    }
    rq_temporada(); // garante a atual antes (a próxima precisa ter id maior)
    db()->prepare('INSERT INTO temporadas (nome, inicio, fim, planejada, dias, tema, premios, trilhas) VALUES (?, NOW(), NOW(), 1, ?, ?, ?, ?)')
        ->execute([$nome, $dias, $tema, $premios, $trilhas]);
    return ['id' => (int)db()->lastInsertId()];
}

/** Desfaz a próxima temporada preparada (volta a ser automática). */
function ta_apagar_proxima(): void
{
    db()->exec('DELETE FROM temporadas WHERE encerrada = 0 AND planejada = 1');
}
