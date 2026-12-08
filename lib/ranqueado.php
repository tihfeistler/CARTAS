<?php
// Ranqueado com temporadas: divisões pelos pontos, prêmios no fim da temporada (moedas + arenas/versos
// exclusivos) e reinício parcial dos pontos. A temporada vira sozinha quando a data de fim passa.
declare(strict_types=1);

require_once __DIR__ . '/visual.php';

/** Divisões em ordem crescente (config 'ranqueado'.divisoes). */
function rq_divisoes(): array
{
    return config('ranqueado')['divisoes'] ?? [];
}

/** Divisão de uma pontuação, com o progresso até a próxima. */
function rq_divisao(int $pontos): array
{
    $divs = rq_divisoes();
    $atual = $divs[0];
    $prox = null;
    foreach ($divs as $i => $d) {
        if ($pontos >= $d['min']) {
            $atual = $d;
            $prox = $divs[$i + 1] ?? null;
        }
    }
    $prog = $prox ? max(0, min(100, (int)round(100 * ($pontos - $atual['min']) / max(1, $prox['min'] - $atual['min'])))) : 100;
    return $atual + ['proxima' => $prox ? ['nome' => $prox['nome'], 'icone' => $prox['icone'], 'min' => $prox['min'], 'faltam' => $prox['min'] - $pontos] : null,
        'progresso' => $prog];
}

/** Temporada em andamento. Cria a primeira e vira a temporada quando o prazo acaba (encerrando e premiando). */
function rq_temporada(): array
{
    $t = db()->query('SELECT * FROM temporadas WHERE encerrada = 0 ORDER BY id DESC LIMIT 1')->fetch();
    if ($t && strtotime($t['fim']) <= time()) {
        rq_encerrar((int)$t['id']);
        $t = null;
    }
    if (!$t) {
        $n = (int)db()->query('SELECT COUNT(*) FROM temporadas')->fetchColumn() + 1;
        $dias = (int)(config('ranqueado')['dias'] ?? 30);
        db()->prepare('INSERT INTO temporadas (nome, inicio, fim) VALUES (?, NOW(), DATE_ADD(NOW(), INTERVAL ? DAY))')
            ->execute(["Temporada $n", $dias]);
        $t = db()->query('SELECT * FROM temporadas WHERE encerrada = 0 ORDER BY id DESC LIMIT 1')->fetch();
    }
    return ['id' => (int)$t['id'], 'nome' => $t['nome'], 'inicio' => $t['inicio'], 'fim' => $t['fim'],
        'segundos_restantes' => max(0, strtotime($t['fim']) - time())];
}

/**
 * Encerra a temporada: quem jogou ao menos 1 partida ranqueada ganha o prêmio da divisão em que terminou
 * (moedas e itens exclusivos, como presente), o resultado fica no histórico e os pontos voltam pela metade para 1000.
 */
function rq_encerrar(int $tid): array
{
    $cfg = config('ranqueado');
    $base = (int)($cfg['pontos_iniciais'] ?? 1000);
    return transacao(function ($pdo) use ($tid, $cfg, $base) {
        $st = $pdo->prepare('SELECT nome FROM temporadas WHERE id = ? AND encerrada = 0 FOR UPDATE');
        $st->execute([$tid]);
        $nome = $st->fetchColumn();
        if ($nome === false) {
            return [];
        }
        $jog = $pdo->query('SELECT id, nome, pontos FROM usuarios WHERE jogos_temporada > 0 ORDER BY pontos DESC, vitorias DESC')->fetchAll();
        $premiados = [];
        foreach ($jog as $i => $u) {
            $d = rq_divisao((int)$u['pontos']);
            $pr = $d['premio'] ?? [];
            $pdo->prepare('INSERT INTO temporada_resultados (temporada_id, usuario_id, pontos, divisao, posicao) VALUES (?, ?, ?, ?, ?)')
                ->execute([$tid, $u['id'], $u['pontos'], $d['id'], $i + 1]);
            $itens = [];
            foreach ($pr['itens'] ?? [] as [$tipo, $item]) {
                $pdo->prepare('INSERT IGNORE INTO visuais (usuario_id, tipo, item) VALUES (?, ?, ?)')->execute([$u['id'], $tipo, $item]);
                $itens[] = visual_itens($tipo, true)[$item]['nome'] ?? $item;
            }
            $moedas = (int)($pr['moedas'] ?? 0);
            $pos = $i + 1;
            $msg = "$nome encerrada! Você terminou em {$d['icone']} {$d['nome']} ({$u['pontos']} pontos, {$pos}º lugar)."
                . ($itens ? ' Prêmio exclusivo: ' . implode(', ', $itens) . '.' : '');
            if ($moedas) {
                $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$moedas, $u['id']]);
            }
            $pdo->prepare('INSERT INTO presentes (usuario_id, carta_id, quantidade, moedas, mensagem) VALUES (?, NULL, 0, ?, ?)')
                ->execute([$u['id'], $moedas, mb_substr($msg, 0, 255)]);
            $premiados[] = ['nome' => $u['nome'], 'divisao' => $d['nome'], 'moedas' => $moedas, 'itens' => $itens];
        }
        // Reinício parcial: os pontos voltam pela metade do caminho até o valor inicial.
        $fator = (float)($cfg['reinicio'] ?? 0.5);
        $pdo->prepare('UPDATE usuarios SET pontos = ? + ROUND((pontos - ?) * ?), jogos_temporada = 0')->execute([$base, $base, $fator]);
        $pdo->prepare('UPDATE temporadas SET encerrada = 1, fim = LEAST(fim, NOW()) WHERE id = ?')->execute([$tid]);
        return $premiados;
    });
}

/** Tudo para a tela do ranqueado. */
function rq_tela(int $uid): array
{
    $t = rq_temporada();
    $u = usuario($uid);
    $st = db()->prepare('SELECT jogos_temporada FROM usuarios WHERE id = ?');
    $st->execute([$uid]);
    $jogos = (int)$st->fetchColumn();
    $rank = db()->query('SELECT nome, pontos, vitorias, derrotas, jogos_temporada FROM usuarios WHERE jogos_temporada > 0 ORDER BY pontos DESC, vitorias DESC LIMIT 100')->fetchAll();
    $rank = array_map(fn($r) => ['nome' => $r['nome'], 'pontos' => (int)$r['pontos'], 'vitorias' => (int)$r['vitorias'], 'derrotas' => (int)$r['derrotas'],
        'divisao' => rq_divisao((int)$r['pontos'])['id']], $rank);
    $hist = db()->prepare('SELECT t.nome, r.pontos, r.divisao, r.posicao FROM temporada_resultados r JOIN temporadas t ON t.id = r.temporada_id
        WHERE r.usuario_id = ? ORDER BY r.temporada_id DESC LIMIT 10');
    $hist->execute([$uid]);
    $itens = [];
    foreach (['arena', 'verso'] as $tipo) {
        foreach (visual_itens($tipo, true) as $id => $i) {
            $itens["$tipo:$id"] = $i + ['tipo' => $tipo];
        }
    }
    $divs = array_map(function ($d) use ($itens) {
        $d['premio']['itens'] = array_values(array_filter(array_map(fn($x) => $itens[$x[0] . ':' . $x[1]] ?? null, $d['premio']['itens'] ?? [])));
        return $d;
    }, rq_divisoes());
    return ['temporada' => $t, 'eu' => ['pontos' => $u['pontos'], 'jogos' => $jogos, 'divisao' => rq_divisao($u['pontos'])],
        'divisoes' => $divs, 'ranking' => $rank, 'historico' => $hist->fetchAll(),
        'regras' => ['vitoria' => (int)(config('ranqueado')['pontos_vitoria'] ?? 25), 'derrota' => (int)(config('ranqueado')['pontos_derrota'] ?? 20),
            'reinicio' => (float)(config('ranqueado')['reinicio'] ?? 0.5), 'inicial' => (int)(config('ranqueado')['pontos_iniciais'] ?? 1000)]];
}
