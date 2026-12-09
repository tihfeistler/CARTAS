<?php
// Prêmio de login diário: um resgate por dia (meia-noite de Brasília), em sequência de 7 dias com prêmio maior no 7º.
// Perdeu um dia, a sequência volta ao dia 1. Depois do 7º, recomeça. Prêmios em config.php ('login_diario').
declare(strict_types=1);

require_once __DIR__ . '/extras.php';

function ld_premios(): array
{
    return config('login_diario') ?? [];
}

/** Situação do jogador: em que dia da sequência está, se já pegou hoje e os 7 prêmios. */
function ld_estado(int $uid): array
{
    $st = db()->prepare('SELECT ultimo, dia, total, semanas FROM login_diario WHERE usuario_id = ?');
    $st->execute([$uid]);
    $r = $st->fetch();
    $hoje = hoje();
    $ontem = (new DateTimeImmutable($hoje))->modify('-1 day')->format('Y-m-d');
    $pegouHoje = $r && $r['ultimo'] === $hoje;
    if ($pegouHoje) {
        $dia = (int)$r['dia'];               // o de hoje (já pego)
    } elseif ($r && $r['ultimo'] === $ontem) {
        $dia = (int)$r['dia'] % 7 + 1;       // continua a sequência
    } else {
        $dia = 1;                            // primeira vez ou perdeu um dia
    }
    $perdeu = $r && !$pegouHoje && $r['ultimo'] !== $ontem && (int)$r['dia'] < 7;
    $premios = [];
    foreach (ld_premios() as $n => $p) {
        $premios[] = ['dia' => (int)$n, 'moedas' => (int)($p['moedas'] ?? 0), 'carta' => $p['carta'] ?? null];
    }
    return ['hoje' => $hoje, 'dia' => $dia, 'pegou_hoje' => $pegouHoje, 'pode' => !$pegouHoje, 'perdeu' => $perdeu, 'total' => (int)($r['total'] ?? 0),
        'semanas' => (int)($r['semanas'] ?? 0), 'premios' => $premios];
}

/** Pega o prêmio de hoje. Devolve o que ganhou. */
function ld_resgatar(int $uid): array
{
    return transacao(function ($pdo) use ($uid) {
        $st = $pdo->prepare('SELECT id FROM usuarios WHERE id = ? FOR UPDATE'); // trava o jogador (vale também no 1º resgate, sem linha ainda)
        $st->execute([$uid]);
        $e = ld_estado($uid);
        if (!$e['pode']) {
            falhar('Você já pegou o prêmio de hoje. Volte amanhã!');
        }
        $p = ld_premios()[$e['dia']] ?? ['moedas' => 0];
        $moedas = (int)($p['moedas'] ?? 0);
        $carta = null;
        if (!empty($p['carta'])) {
            $col = colecao($uid);
            $op = array_values(array_filter(catalogo(), fn($c) => $c['raridade'] === $p['carta'] && !$c['mestra']));
            $novas = array_values(array_filter($op, fn($c) => empty($col[$c['id']])));
            $lista = $novas ?: $op;
            if ($lista) {
                $carta = $lista[random_int(0, count($lista) - 1)]['id'];
                dar_carta($uid, $carta);
            }
        }
        $pdo->prepare('INSERT INTO login_diario (usuario_id, ultimo, dia, total, semanas) VALUES (?, ?, ?, 1, ?)
            ON DUPLICATE KEY UPDATE ultimo = VALUES(ultimo), dia = VALUES(dia), total = total + 1, semanas = semanas + VALUES(semanas)')
            ->execute([$uid, hoje(), $e['dia'], $e['dia'] === 7 ? 1 : 0]);
        if ($moedas) {
            $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$moedas, $uid]);
        }
        return ['dia' => $e['dia'], 'moedas' => $moedas, 'carta' => $carta];
    });
}
