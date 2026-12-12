<?php
// Prêmio de login diário: um resgate por dia (meia-noite de Brasília), em sequência de 7 dias com prêmio maior no 7º.
// Perdeu um dia, a sequência volta ao dia 1 (dá para recuperar pagando moedas se faltou só 1 dia). Depois do 7º, recomeça.
// Extras: a cada N semanas seguidas o 7º dia dá uma carta melhor, e marcos pelo total de dias dão prêmios grandes.
// Prêmios em config.php ('login_diario' e 'login_diario_extra').
declare(strict_types=1);

require_once __DIR__ . '/extras.php';
require_once __DIR__ . '/visual.php';

function ld_premios(): array
{
    return config('login_diario') ?? [];
}

function ld_extra(): array
{
    return (config('login_diario_extra') ?? []) + ['semana_especial' => 0, 'carta_especial' => null, 'recuperar' => 0, 'recuperar_dias' => 7, 'marcos' => []];
}

function ld_dia_mais(string $dia, int $n): string
{
    return (new DateTimeImmutable($dia))->modify(($n >= 0 ? '+' : '') . $n . ' day')->format('Y-m-d');
}

/** Situação do jogador: em que dia da sequência está, se já pegou hoje, os 7 prêmios, a semana e os marcos. */
function ld_estado(int $uid): array
{
    $st = db()->prepare('SELECT ultimo, dia, total, semanas, sequencia, recuperado FROM login_diario WHERE usuario_id = ?');
    $st->execute([$uid]);
    $r = $st->fetch();
    $x = ld_extra();
    $hoje = hoje();
    $ontem = ld_dia_mais($hoje, -1);
    $pegouHoje = $r && $r['ultimo'] === $hoje;
    $seqAntes = $r ? max((int)$r['sequencia'], (int)$r['dia']) : 0;
    if ($pegouHoje) {
        $dia = (int)$r['dia'];               // o de hoje (já pego)
        $seq = $seqAntes;                    // dias seguidos contando hoje
    } elseif ($r && $r['ultimo'] === $ontem) {
        $dia = (int)$r['dia'] % 7 + 1;       // continua a sequência
        $seq = $seqAntes + 1;                // o que vai ser com o resgate de hoje
    } else {
        $dia = 1;                            // primeira vez ou perdeu um dia
        $seq = 1;
    }
    $perdeu = $r && !$pegouHoje && $r['ultimo'] !== $ontem;
    // semana do ciclo (1..N): na última, o 7º dia dá a carta especial
    $n = (int)$x['semana_especial'];
    $semana = $n > 0 ? (intdiv($seq - 1, 7) % $n) + 1 : 1;
    $especial = $n > 0 && $semana === $n && !empty($x['carta_especial']);
    $premios = [];
    foreach (ld_premios() as $d => $p) {
        $carta = $p['carta'] ?? null;
        if ((int)$d === 7 && $carta && $especial) {
            $carta = $x['carta_especial'];
        }
        $premios[] = ['dia' => (int)$d, 'moedas' => (int)($p['moedas'] ?? 0), 'carta' => $carta, 'especial' => (int)$d === 7 && $especial];
    }
    // faltou exatamente 1 dia (último resgate anteontem): pode pagar para manter a sequência, se não usou há pouco
    $anteontem = ld_dia_mais($hoje, -2);
    $recDisp = $r && $r['recuperado'] ? ld_dia_mais((string)$r['recuperado'], (int)$x['recuperar_dias']) : null;
    $podeRec = (int)$x['recuperar'] > 0 && $r && !$pegouHoje && $r['ultimo'] === $anteontem && (!$recDisp || $recDisp <= $hoje);
    $total = (int)($r['total'] ?? 0);
    $marcos = [];
    $prox = null;
    foreach ($x['marcos'] as $dias => $m) {
        $item = ['dias' => (int)$dias, 'moedas' => (int)($m['moedas'] ?? 0), 'carta' => $m['carta'] ?? null, 'avatar' => $m['avatar'] ?? null,
            'feito' => $total >= (int)$dias];
        $marcos[] = $item;
        if (!$item['feito'] && !$prox) {
            $prox = $item;
        }
    }
    $fuso = new DateTimeZone((string)(config('fuso') ?? 'America/Sao_Paulo'));
    $agora = new DateTimeImmutable('now', $fuso);
    $meiaNoite = $agora->setTime(0, 0)->modify('+1 day');
    return ['hoje' => $hoje, 'dia' => $dia, 'pegou_hoje' => $pegouHoje, 'pode' => !$pegouHoje, 'perdeu' => $perdeu, 'total' => $total,
        'semanas' => (int)($r['semanas'] ?? 0), 'premios' => $premios,
        'sequencia' => $pegouHoje ? $seq : ($perdeu ? 0 : $seqAntes), 'semana' => $semana, 'semana_especial' => $n, 'carta_especial' => $x['carta_especial'],
        'recuperar' => ['pode' => $podeRec, 'custo' => (int)$x['recuperar'], 'sequencia' => $seqAntes, 'dia' => $r ? (int)$r['dia'] : 0,
            'proximo' => $recDisp && $recDisp > $hoje ? $recDisp : null],
        'marcos' => $marcos, 'proximo_marco' => $prox, 'segundos_amanha' => $meiaNoite->getTimestamp() - $agora->getTimestamp()];
}

/** Sorteia uma carta da raridade (prefere uma que o jogador ainda não tem; nunca carta Mestre). */
function ld_sortear_carta(int $uid, string $raridade): ?string
{
    $col = colecao($uid);
    $op = array_values(array_filter(catalogo_sorteio(), fn($c) => $c['raridade'] === $raridade && !$c['mestra']));
    $novas = array_values(array_filter($op, fn($c) => empty($col[$c['id']])));
    $lista = $novas ?: $op;
    if (!$lista) {
        return null;
    }
    $carta = $lista[random_int(0, count($lista) - 1)]['id'];
    dar_carta($uid, $carta);
    return $carta;
}

/** Pega o prêmio de hoje. Devolve o que ganhou (e o marco, se chegou em um). */
function ld_resgatar(int $uid): array
{
    return transacao(function ($pdo) use ($uid) {
        $st = $pdo->prepare('SELECT id FROM usuarios WHERE id = ? FOR UPDATE'); // trava o jogador (vale também no 1º resgate, sem linha ainda)
        $st->execute([$uid]);
        $e = ld_estado($uid);
        if (!$e['pode']) {
            falhar('Você já pegou o prêmio de hoje. Volte amanhã!');
        }
        $p = $e['premios'][$e['dia'] - 1] ?? ['moedas' => 0, 'carta' => null];
        $moedas = (int)($p['moedas'] ?? 0);
        $carta = !empty($p['carta']) ? ld_sortear_carta($uid, (string)$p['carta']) : null;
        $seq = $e['perdeu'] || !$e['total'] ? 1 : $e['recuperar']['sequencia'] + 1;
        $pdo->prepare('INSERT INTO login_diario (usuario_id, ultimo, dia, total, semanas, sequencia) VALUES (?, ?, ?, 1, ?, ?)
            ON DUPLICATE KEY UPDATE ultimo = VALUES(ultimo), dia = VALUES(dia), total = total + 1, semanas = semanas + VALUES(semanas), sequencia = VALUES(sequencia)')
            ->execute([$uid, hoje(), $e['dia'], $e['dia'] === 7 ? 1 : 0, $seq]);
        // marco pelo total de dias (o total novo é o de antes + 1)
        $marco = null;
        $novoTotal = $e['total'] + 1;
        $m = ld_extra()['marcos'][$novoTotal] ?? null;
        if ($m) {
            $marco = ['dias' => $novoTotal, 'moedas' => (int)($m['moedas'] ?? 0), 'carta' => null, 'avatar' => null];
            $moedas += $marco['moedas'];
            if (!empty($m['carta'])) {
                $marco['carta'] = ld_sortear_carta($uid, (string)$m['carta']);
            }
            if (!empty($m['avatar']) && visual_dar($uid, 'avatar', (string)$m['avatar'])) {
                $marco['avatar'] = (string)$m['avatar'];
            }
        }
        if ($moedas) {
            $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$moedas, $uid]);
        }
        return ['dia' => $e['dia'], 'moedas' => $moedas - ($marco['moedas'] ?? 0), 'carta' => $carta, 'especial' => !empty($p['especial']),
            'sequencia' => $seq, 'marco' => $marco];
    });
}

/** Faltou só 1 dia: paga moedas e a sequência continua (o resgate de hoje segue do dia seguinte ao último). */
function ld_recuperar(int $uid): array
{
    return transacao(function ($pdo) use ($uid) {
        $st = $pdo->prepare('SELECT moedas FROM usuarios WHERE id = ? FOR UPDATE');
        $st->execute([$uid]);
        $moedas = (int)$st->fetchColumn();
        $e = ld_estado($uid);
        if (!$e['recuperar']['pode']) {
            falhar($e['recuperar']['proximo'] ? 'Você já recuperou a sequência há pouco tempo. Tente de novo a partir de ' . date('d/m', strtotime($e['recuperar']['proximo'])) . '.'
                : 'Só dá para recuperar quando falta exatamente 1 dia na sequência.');
        }
        $custo = $e['recuperar']['custo'];
        if ($moedas < $custo) {
            falhar("Faltam moedas: recuperar custa $custo.");
        }
        $pdo->prepare('UPDATE usuarios SET moedas = moedas - ? WHERE id = ?')->execute([$custo, $uid]);
        $pdo->prepare('UPDATE login_diario SET ultimo = ?, recuperado = ? WHERE usuario_id = ?')->execute([ld_dia_mais(hoje(), -1), hoje(), $uid]);
        return ['pago' => $custo];
    });
}
