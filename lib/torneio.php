<?php
// Torneios automáticos de fim de semana: um no sábado e outro no domingo, cada um num dia só. Chave de 16 em mata-mata,
// inscrição com moedas; o prêmio sai das inscrições de pessoas de verdade (com um mínimo garantido).
// Tudo anda "sozinho": cada vez que alguém abre a tela (ou o Início), tn_atual() fecha inscrições, resolve prazos e
// cria a próxima fase. Vagas que sobram viram rivais automáticos (mesmo sistema do Online). Horários em segundos Unix.
// A coluna torneios.sabado guarda o DIA do torneio (sábado ou domingo).
declare(strict_types=1);

require_once __DIR__ . '/partida.php';

function tn_cfg(): array
{
    return (config('torneio') ?? []) + ['vagas' => 16, 'inscricao' => 200, 'inicio_hora' => 14, 'rodadas_ate' => [16, 18, 20, 22],
        'dias' => ['sab' => 'Sábado', 'dom' => 'Domingo'], 'premio_pct' => 90, 'garantia' => 400,
        'divisao' => [1 => 50, 2 => 25, 3 => 12.5], 'item_campeao' => null, 'avatar_campeao' => null, 'pronto_seg' => 25];
}

/** O torneio automático de sábado/domingo está ligado? (O campeonato semanal o substitui; os especiais do painel continuam.) */
function tn_automatico(): bool
{
    return empty((config('semanal') ?? [])['substitui_torneio']) || empty((config('semanal') ?? [])['ligado'] ?? true);
}

/** Primeiro torneio especial ainda não encerrado ('x<id>'), ou '' se não houver. */
function tn_especial_aberto(): string
{
    $id = db()->query("SELECT id FROM torneios WHERE especial = 1 AND status IN ('inscricoes', 'andamento') ORDER BY inicio LIMIT 1")->fetchColumn();
    return $id ? 'x' . $id : '';
}

function tn_fuso(): DateTimeZone
{
    return new DateTimeZone((string)(config('fuso') ?? 'America/Sao_Paulo'));
}

/** Sábado desta semana (segunda a domingo), no horário de Brasília. */
function tn_sabado(?int $agora = null): string
{
    $d = (new DateTimeImmutable('@' . ($agora ?? time())))->setTimezone(tn_fuso());
    return $d->modify('saturday this week')->format('Y-m-d');
}

/** Dia do torneio desta semana: 'sab' ou 'dom'. */
function tn_dia(string $qual, ?int $agora = null): string
{
    $sab = tn_sabado($agora);
    return $qual === 'dom' ? (new DateTimeImmutable($sab))->modify('+1 day')->format('Y-m-d') : $sab;
}

/** Qual torneio mostrar primeiro: o de sábado até ele acabar (ou até virar domingo); depois, o de domingo. */
function tn_qual_auto(): string
{
    $hoje = (new DateTimeImmutable('now', tn_fuso()))->format('Y-m-d');
    if ($hoje === tn_dia('dom')) {
        return 'dom';
    }
    $st = db()->prepare('SELECT status FROM torneios WHERE sabado = ?');
    $st->execute([tn_dia('sab')]);
    return in_array($st->fetchColumn(), ['fim', 'cancelado'], true) ? 'dom' : 'sab';
}

/** Momento (Unix) do dia do torneio 0h + horas. */
function tn_hora(string $dia, float $horas): int
{
    return (new DateTimeImmutable($dia . ' 00:00:00', tn_fuso()))->getTimestamp() + (int)round($horas * 3600);
}

/** Prêmios em moedas: % das inscrições de pessoas de verdade (os rivais automáticos não pagam), com mínimo garantido. */
function tn_premios(int $reais, ?int $inscricao = null): array
{
    $c = tn_cfg();
    $total = max((int)$c['garantia'], intdiv($reais * ($inscricao ?? (int)$c['inscricao']) * (int)$c['premio_pct'], 100));
    $r = [];
    foreach ($c['divisao'] as $pos => $pct) {
        $r[$pos] = (int)floor($total * (float)$pct / 100);
    }
    return ['total' => $total, 'pos' => $r];
}

function tn_rodadas(): int
{
    return (int)round(log((int)tn_cfg()['vagas'], 2));
}

function tn_nome_fase(int $r): string
{
    $faltam = tn_rodadas() - $r;
    return [0 => 'Final', 1 => 'Semifinal', 2 => 'Quartas de final', 3 => 'Oitavas de final'][$faltam] ?? "Fase $r";
}

/** Prazo (Unix) da fase r. */
function tn_prazo(array $t, int $r): int
{
    $ate = tn_cfg()['rodadas_ate'];
    return tn_hora($t['sabado'], (float)($ate[$r - 1] ?? end($ate)));
}

function tn_carregar(int $id): array
{
    $st = db()->prepare('SELECT * FROM torneios WHERE id = ?');
    $st->execute([$id]);
    $t = $st->fetch();
    if (!$t) {
        falhar('Torneio não encontrado.', 404);
    }
    $t['id'] = (int)$t['id'];
    $t['rodada'] = (int)$t['rodada'];
    $t['inicio'] = (int)$t['inicio'];
    return $t;
}

/** O torneio de sábado ou domingo desta semana (cria na primeira vez) já atualizado: inscrições, prazos e fases. */
function tn_atual(string $qual = ''): array
{
    if (preg_match('/^x(\d+)$/', $qual, $m)) { // torneio especial (criado no painel, data própria): a linha já existe
        $t = tn_carregar((int)$m[1]);
        if (!$t['especial']) {
            falhar('Torneio não encontrado.', 404);
        }
        tn_avancar($t['id']);
        return tn_carregar($t['id']) + ['qual' => $qual];
    }
    $qual = in_array($qual, ['sab', 'dom'], true) ? $qual : tn_qual_auto();
    $dia = tn_dia($qual);
    $inicio = tn_hora($dia, (float)tn_cfg()['inicio_hora']);
    db()->prepare('INSERT IGNORE INTO torneios (sabado, inicio) VALUES (?, ?)')->execute([$dia, $inicio]);
    // horário mudou no config: vale para quem ainda está nas inscrições
    db()->prepare("UPDATE torneios SET inicio = ? WHERE sabado = ? AND status = 'inscricoes'")->execute([$inicio, $dia]);
    $st = db()->prepare('SELECT id FROM torneios WHERE sabado = ?');
    $st->execute([$dia]);
    $id = (int)$st->fetchColumn();
    tn_avancar($id);
    return tn_carregar($id) + ['qual' => $qual];
}

/** Faz o torneio andar: começa na hora, resolve jogos entre rivais automáticos, aplica W.O. no prazo e abre a próxima fase. */
function tn_avancar(int $id, bool $forcar = false): void
{
    if ((int)db()->query("SELECT GET_LOCK('cartas_torneio', 5)")->fetchColumn() !== 1) {
        return;
    }
    try {
        for ($volta = 0; $volta < 10; $volta++) {
            $t = tn_carregar($id);
            if ($t['status'] === 'inscricoes') {
                if (!$forcar && time() < $t['inicio']) {
                    return;
                }
                tn_comecar($t);
                $forcar = false;
                continue;
            }
            if ($t['status'] !== 'andamento') {
                return;
            }
            $r = $t['rodada'];
            $jogos = tn_jogos($id, $r);
            $quem = tn_lugares($id);
            $noPrazo = $forcar || time() >= tn_prazo($t, $r);
            $mudou = false;
            foreach ($jogos as $j) {
                if ($j['vencedor'] !== null) {
                    continue;
                }
                $a = $quem[$j['a']];
                $b = $quem[$j['b']];
                if ($a['bot'] && $b['bot']) { // dois rivais automáticos: sorteio
                    tn_definir($id, $r, $j['jogo'], random_int(0, 1) ? $j['a'] : $j['b'], false);
                    $mudou = true;
                    continue;
                }
                if (!$noPrazo) {
                    continue;
                }
                if ($j['partida_id']) { // partida ainda rolando: espera acabar
                    $st = db()->prepare('SELECT status FROM partidas WHERE id = ?');
                    $st->execute([$j['partida_id']]);
                    if ($st->fetchColumn() !== 'fim') {
                        continue;
                    }
                }
                // W.O.: contra rival automático, quem não jogou perde; entre pessoas, passa quem ficou pronto.
                if ($a['bot'] || $b['bot']) {
                    $v = $a['bot'] ? $j['a'] : $j['b'];
                } elseif ($j['pronto_a'] && !$j['pronto_b']) {
                    $v = $j['a'];
                } elseif ($j['pronto_b'] && !$j['pronto_a']) {
                    $v = $j['b'];
                } else {
                    $v = random_int(0, 1) ? $j['a'] : $j['b'];
                }
                tn_definir($id, $r, $j['jogo'], $v, true);
                $mudou = true;
            }
            $forcar = false;
            $jogos = tn_jogos($id, $r);
            if (array_filter($jogos, fn($j) => $j['vencedor'] === null)) {
                if (!$mudou) {
                    return;
                }
                continue;
            }
            // fase completa: próxima fase ou fim
            if ($r >= tn_rodadas()) {
                tn_premiar($t, $jogos[0]);
                return;
            }
            $ins = db()->prepare('INSERT IGNORE INTO torneio_jogos (torneio_id, rodada, jogo, a, b) VALUES (?, ?, ?, ?, ?)');
            for ($k = 0; $k < count($jogos); $k += 2) {
                $ins->execute([$id, $r + 1, intdiv($k, 2) + 1, $jogos[$k]['vencedor'], $jogos[$k + 1]['vencedor']]);
            }
            db()->prepare('UPDATE torneios SET rodada = ? WHERE id = ?')->execute([$r + 1, $id]);
        }
    } finally {
        db()->query("SELECT RELEASE_LOCK('cartas_torneio')");
    }
}

/** Fecha as inscrições e monta a chave (completa com rivais automáticos). Sem inscritos, o torneio é cancelado. */
function tn_comecar(array $t): void
{
    $st = db()->prepare('SELECT i.usuario_id, u.pontos FROM torneio_inscritos i JOIN usuarios u ON u.id = i.usuario_id WHERE i.torneio_id = ?');
    $st->execute([$t['id']]);
    $insc = $st->fetchAll();
    if (!$insc) {
        db()->prepare("UPDATE torneios SET status = 'cancelado' WHERE id = ?")->execute([$t['id']]);
        return;
    }
    $vagas = (int)tn_cfg()['vagas'];
    $media = (int)round(array_sum(array_column($insc, 'pontos')) / count($insc));
    $lugares = array_map(fn($i) => ['u' => (int)$i['usuario_id'], 'bot' => null, 'p' => (int)$i['pontos']], $insc);
    $nomes = [];
    while (count($lugares) < $vagas) {
        do {
            $n = bot_nome();
        } while (isset($nomes[$n]));
        $nomes[$n] = true;
        $lugares[] = ['u' => null, 'bot' => $n, 'p' => max(0, $media + random_int(-120, 120))];
    }
    shuffle($lugares);
    transacao(function ($pdo) use ($t, $lugares) {
        $ins = $pdo->prepare('INSERT INTO torneio_jogadores (torneio_id, slot, usuario_id, bot_nome, bot_pontos) VALUES (?, ?, ?, ?, ?)');
        foreach ($lugares as $i => $l) {
            $ins->execute([$t['id'], $i + 1, $l['u'], $l['bot'], $l['p']]);
        }
        $jg = $pdo->prepare('INSERT INTO torneio_jogos (torneio_id, rodada, jogo, a, b) VALUES (?, 1, ?, ?, ?)');
        for ($k = 0; $k < count($lugares); $k += 2) {
            $jg->execute([$t['id'], intdiv($k, 2) + 1, $k + 1, $k + 2]);
        }
        $pdo->prepare("UPDATE torneios SET status = 'andamento', rodada = 1 WHERE id = ?")->execute([$t['id']]);
    });
}

function tn_jogos(int $id, int $r): array
{
    $st = db()->prepare('SELECT * FROM torneio_jogos WHERE torneio_id = ? AND rodada = ? ORDER BY jogo');
    $st->execute([$id, $r]);
    return array_map(fn($j) => ['rodada' => (int)$j['rodada'], 'jogo' => (int)$j['jogo'], 'a' => (int)$j['a'], 'b' => (int)$j['b'],
        'vencedor' => $j['vencedor'] === null ? null : (int)$j['vencedor'], 'partida_id' => $j['partida_id'] === null ? null : (int)$j['partida_id'],
        'pronto_a' => $j['pronto_a'] === null ? null : (int)$j['pronto_a'], 'pronto_b' => $j['pronto_b'] === null ? null : (int)$j['pronto_b'],
        'wo' => (bool)$j['wo']], $st->fetchAll());
}

/** Lugares da chave: slot => [nome, usuario_id, bot, pontos]. */
function tn_lugares(int $id): array
{
    $st = db()->prepare('SELECT j.slot, j.usuario_id, j.bot_nome, j.bot_pontos, u.nome, u.pontos FROM torneio_jogadores j
                         LEFT JOIN usuarios u ON u.id = j.usuario_id WHERE j.torneio_id = ?');
    $st->execute([$id]);
    $r = [];
    foreach ($st as $l) {
        $bot = $l['usuario_id'] === null;
        $r[(int)$l['slot']] = ['slot' => (int)$l['slot'], 'uid' => $bot ? null : (int)$l['usuario_id'], 'bot' => $bot,
            'nome' => $bot ? $l['bot_nome'] : $l['nome'], 'pontos' => (int)($bot ? $l['bot_pontos'] : $l['pontos'])];
    }
    return $r;
}

function tn_definir(int $id, int $r, int $jogo, int $vencedor, bool $wo): void
{
    db()->prepare('UPDATE torneio_jogos SET vencedor = ?, wo = ? WHERE torneio_id = ? AND rodada = ? AND jogo = ? AND vencedor IS NULL')
        ->execute([$vencedor, $wo ? 1 : 0, $id, $r, $jogo]);
}

function tn_reais(int $id): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM torneio_inscritos WHERE torneio_id = ?');
    $st->execute([$id]);
    return (int)$st->fetchColumn();
}

/** Fim do torneio: campeão, vice e semifinalistas (só contas, não os rivais automáticos) ganham moedas; o campeão, o verso exclusivo. */
function tn_premiar(array $t, array $final): void
{
    $cfg = tn_cfg();
    $cfg['premios'] = tn_premios(tn_reais($t['id']), $t['inscricao'] ?? null)['pos'];
    $quem = tn_lugares($t['id']);
    $pos = [$final['vencedor'] => 1, ($final['vencedor'] === $final['a'] ? $final['b'] : $final['a']) => 2];
    foreach (tn_jogos($t['id'], tn_rodadas() - 1) as $j) { // perdedores da semifinal
        $perd = $j['vencedor'] === $j['a'] ? $j['b'] : $j['a'];
        $pos[$perd] ??= 3;
    }
    transacao(function ($pdo) use ($t, $cfg, $quem, $pos) {
        $st = $pdo->prepare("UPDATE torneios SET status = 'fim' WHERE id = ? AND status = 'andamento'");
        $st->execute([$t['id']]);
        if ($st->rowCount() === 0) {
            return;
        }
        $dt = new DateTimeImmutable($t['sabado']);
        $data = ($dt->format('N') === '7' ? 'domingo ' : 'sábado ') . $dt->format('d/m');
        foreach ($pos as $slot => $p) {
            $l = $quem[$slot] ?? null;
            if (!$l || $l['bot']) {
                continue;
            }
            $moedas = (int)($cfg['premios'][$p] ?? 0);
            $txt = [1 => '🏆 Você é o CAMPEÃO', 2 => '🥈 Você foi vice-campeão', 3 => '🥉 Você chegou à semifinal'][$p] . " do Torneio de $data!";
            if ($p === 1 && ($it = $cfg['item_campeao'])) {
                $pdo->prepare('INSERT IGNORE INTO visuais (usuario_id, tipo, item) VALUES (?, ?, ?)')->execute([$l['uid'], $it[0], $it[1]]);
                $txt .= ' Prêmio exclusivo: verso ' . $it[2] . '.';
            }
            if ($p === 1 && ($it = $cfg['avatar_campeao'])) {
                $pdo->prepare('INSERT IGNORE INTO visuais (usuario_id, tipo, item) VALUES (?, ?, ?)')->execute([$l['uid'], $it[0], $it[1]]);
                $txt .= ' E o avatar ' . $it[2] . '.';
            }
            if ($moedas) {
                $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$moedas, $l['uid']]);
            }
            $pdo->prepare('INSERT INTO presentes (usuario_id, carta_id, quantidade, moedas, mensagem) VALUES (?, NULL, 0, ?, ?)')
                ->execute([$l['uid'], $moedas, mb_substr($txt, 0, 255)]);
        }
    });
}

function tn_inscrever(int $uid, string $qual = ''): void
{
    $t = tn_atual($qual);
    $cfg = tn_cfg();
    if ($t['status'] !== 'inscricoes') {
        falhar('As inscrições deste torneio já fecharam.');
    }
    deck_para_jogar($uid); // precisa de deck pronto
    $taxa = (int)($t['inscricao'] ?? $cfg['inscricao']);
    transacao(function ($pdo) use ($t, $uid, $cfg, $taxa) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM torneio_inscritos WHERE torneio_id = ? FOR UPDATE');
        $st->execute([$t['id']]);
        if ((int)$st->fetchColumn() >= (int)$cfg['vagas']) {
            falhar('O torneio está lotado.');
        }
        $st = $pdo->prepare('INSERT IGNORE INTO torneio_inscritos (torneio_id, usuario_id, pago) VALUES (?, ?, ?)');
        $st->execute([$t['id'], $uid, $taxa]);
        if ($st->rowCount() === 0) {
            falhar('Você já está inscrito.');
        }
        $st = $pdo->prepare('UPDATE usuarios SET moedas = moedas - ? WHERE id = ? AND moedas >= ?');
        $st->execute([$taxa, $uid, $taxa]);
        if ($st->rowCount() === 0) {
            falhar('Moedas insuficientes: a inscrição custa ' . $taxa . '.');
        }
    });
}

/** Desiste da inscrição antes de começar (as moedas voltam). */
function tn_sair(int $uid, string $qual = ''): void
{
    $t = tn_atual($qual);
    if ($t['status'] !== 'inscricoes') {
        falhar('O torneio já começou.');
    }
    transacao(function ($pdo) use ($t, $uid) {
        $st = $pdo->prepare('SELECT pago FROM torneio_inscritos WHERE torneio_id = ? AND usuario_id = ?');
        $st->execute([$t['id'], $uid]);
        $pago = $st->fetchColumn();
        $st = $pdo->prepare('DELETE FROM torneio_inscritos WHERE torneio_id = ? AND usuario_id = ?');
        $st->execute([$t['id'], $uid]);
        if ($st->rowCount()) {
            $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$pago !== false && $pago !== null ? (int)$pago : (int)($t['inscricao'] ?? tn_cfg()['inscricao']), $uid]);
        }
    });
}

/** O meu jogo da fase atual que ainda não tem vencedor (ou null). */
function tn_meu_jogo(array $t, int $uid): ?array
{
    if ($t['status'] !== 'andamento') {
        return null;
    }
    $quem = tn_lugares($t['id']);
    foreach (tn_jogos($t['id'], $t['rodada']) as $j) {
        if ($j['vencedor'] !== null) {
            continue;
        }
        foreach (['a', 'b'] as $lado) {
            if (($quem[$j[$lado]]['uid'] ?? null) === $uid) {
                return $j + ['meu' => $lado, 'eu' => $quem[$j[$lado]], 'rival' => $quem[$j[$lado === 'a' ? 'b' : 'a']]];
            }
        }
    }
    return null;
}

/**
 * Jogar a partida da chave. Contra rival automático começa na hora. Contra outra pessoa, marca "pronto" e
 * a partida começa quando os dois estiverem prontos ao mesmo tempo. Devolve ['partida' => id] ou ['esperando' => true].
 */
function tn_jogar(int $uid, string $qual = ''): array
{
    $t = tn_atual($qual);
    $j = tn_meu_jogo($t, $uid);
    if (!$j && $qual === '' && tn_automatico()) { // sem dizer qual: procura nos dois
        foreach (['sab', 'dom'] as $q) {
            $t = tn_atual($q);
            if ($j = tn_meu_jogo($t, $uid)) {
                break;
            }
        }
    }
    if (!$j) {
        falhar('Você não tem partida para jogar agora no torneio.');
    }
    if ($j['partida_id']) {
        $st = db()->prepare('SELECT status FROM partidas WHERE id = ?');
        $st->execute([$j['partida_id']]);
        if ($st->fetchColumn() !== 'fim') {
            return ['partida' => $j['partida_id']];
        }
    }
    if (($pid = partida_em_andamento($uid))) {
        falhar('Termine a partida que está em andamento antes.', 409);
    }
    $info = ['id' => $t['id'], 'rodada' => $t['rodada'], 'jogo' => $j['jogo'], 'fase' => tn_nome_fase($t['rodada'])];
    if ($j['rival']['bot']) {
        $meu = deck_para_jogar($uid);
        $deck = bot_deck($meu);
        $bot = bot_criar($j['rival']['pontos']);
        $bot['nome'] = $j['rival']['nome'];
        $bot['pontos'] = $j['rival']['pontos'];
        $pid = partida_criar('online', $uid, null, $meu, $deck, null,
            ['casual' => true, 'bot' => $bot, 'torneio' => $info + ['slots' => ['1' => $j['eu']['slot'], '2' => $j['rival']['slot']]]] + bot_estrelas($uid, $meu, $deck));
        db()->prepare('UPDATE torneio_jogos SET partida_id = ? WHERE torneio_id = ? AND rodada = ? AND jogo = ?')->execute([$pid, $t['id'], $t['rodada'], $j['jogo']]);
        return ['partida' => $pid];
    }
    // contra outra pessoa
    $seg = (int)tn_cfg()['pronto_seg'];
    return transacao(function ($pdo) use ($t, $j, $uid, $info, $seg) {
        $st = $pdo->prepare('SELECT * FROM torneio_jogos WHERE torneio_id = ? AND rodada = ? AND jogo = ? FOR UPDATE');
        $st->execute([$t['id'], $t['rodada'], $j['jogo']]);
        $l = $st->fetch();
        if ($l['partida_id']) {
            $st = $pdo->prepare('SELECT status FROM partidas WHERE id = ?');
            $st->execute([$l['partida_id']]);
            if ($st->fetchColumn() !== 'fim') {
                return ['partida' => (int)$l['partida_id']];
            }
        }
        $eu = $j['meu'];
        $ele = $eu === 'a' ? 'b' : 'a';
        $pdo->prepare("UPDATE torneio_jogos SET pronto_$eu = ? WHERE torneio_id = ? AND rodada = ? AND jogo = ?")->execute([time(), $t['id'], $t['rodada'], $j['jogo']]);
        $outro = $j['rival']['uid'];
        if ($l["pronto_$ele"] && (int)$l["pronto_$ele"] >= time() - $seg && !partida_em_andamento($outro)) {
            $pid = partida_criar('online', $uid, $outro, deck_para_jogar($uid), deck_para_jogar($outro), null,
                ['casual' => true, 'torneio' => $info + ['slots' => ['1' => $j['eu']['slot'], '2' => $j['rival']['slot']]]]);
            $pdo->prepare('UPDATE torneio_jogos SET partida_id = ? WHERE torneio_id = ? AND rodada = ? AND jogo = ?')->execute([$pid, $t['id'], $t['rodada'], $j['jogo']]);
            return ['partida' => $pid];
        }
        return ['esperando' => true];
    });
}

/** Chamado no fim da partida (partida_premiar): passa o vencedor para a chave. Empate: quem venceu mais rodadas (ou sorteio). */
function tn_resultado(array $estado, int $vencedorLado): void
{
    $tn = $estado['torneio'] ?? null;
    if (!$tn) {
        return;
    }
    if ($vencedorLado === 0) {
        $r1 = (int)($estado['stats']['1']['rodadas'] ?? 0);
        $r2 = (int)($estado['stats']['2']['rodadas'] ?? 0);
        $vencedorLado = $r1 === $r2 ? random_int(1, 2) : ($r1 > $r2 ? 1 : 2);
    }
    tn_definir((int)$tn['id'], (int)$tn['rodada'], (int)$tn['jogo'], (int)$tn['slots'][(string)$vencedorLado], false);
}

/** Tudo para a tela do torneio. */
function tn_tela(int $uid, string $qual = ''): array
{
    if (!tn_automatico() && !preg_match('/^x\d+$/', $qual)) { // só os especiais do painel
        $qual = tn_especial_aberto();
        if ($qual === '') {
            return ['nenhum' => true, 'dias' => []];
        }
    }
    $t = tn_atual($qual);
    $cfg = tn_cfg();
    $taxa = (int)($t['inscricao'] ?? $cfg['inscricao']);
    $inscritos = tn_reais($t['id']);
    $premios = tn_premios($inscritos, $taxa);
    $st = db()->prepare('SELECT 1 FROM torneio_inscritos WHERE torneio_id = ? AND usuario_id = ?');
    $st->execute([$t['id'], $uid]);
    $inscrito = (bool)$st->fetchColumn();
    $quem = $t['status'] === 'inscricoes' ? [] : tn_lugares($t['id']);
    $fases = [];
    for ($r = 1; $r <= tn_rodadas(); $r++) {
        $jogos = $t['status'] === 'inscricoes' ? [] : tn_jogos($t['id'], $r);
        $fases[] = ['rodada' => $r, 'nome' => tn_nome_fase($r), 'prazo' => tn_prazo($t, $r), 'jogos' => array_map(function ($j) use ($quem, $uid) {
            $p = fn($s) => ['nome' => $quem[$s]['nome'] ?? '?', 'eu' => ($quem[$s]['uid'] ?? null) === $uid, 'slot' => $s];
            $status = null;
            if ($j['partida_id'] && $j['vencedor'] === null) {
                $status = 'jogando';
            }
            return ['jogo' => $j['jogo'], 'a' => $p($j['a']), 'b' => $p($j['b']), 'vencedor' => $j['vencedor'], 'wo' => $j['wo'], 'status' => $status];
        }, $jogos)];
    }
    $meu = tn_meu_jogo($t, $uid);
    $campeao = null;
    if ($t['status'] === 'fim') {
        $final = tn_jogos($t['id'], tn_rodadas())[0] ?? null;
        $campeao = $final ? ($quem[$final['vencedor']]['nome'] ?? null) : null;
    }
    // situação de quem está inscrito: joga agora, já passou de fase (espera os outros) ou foi eliminado
    $situacao = null;
    if ($inscrito && $t['status'] === 'andamento') {
        $meuSlot = null;
        foreach ($quem as $l) {
            if ($l['uid'] === $uid) {
                $meuSlot = $l['slot'];
            }
        }
        $situacao = 'eliminado';
        foreach (tn_jogos($t['id'], $t['rodada']) as $j) {
            if ($j['a'] === $meuSlot || $j['b'] === $meuSlot) {
                $situacao = $j['vencedor'] === null ? 'jogar' : ($j['vencedor'] === $meuSlot ? 'classificado' : 'eliminado');
            }
        }
    }
    // os dois torneios do fim de semana, para as abas
    $dias = [];
    foreach (tn_automatico() ? $cfg['dias'] : [] as $q => $nome) {
        $st = db()->prepare('SELECT t.status, (SELECT COUNT(*) FROM torneio_inscritos i WHERE i.torneio_id = t.id AND i.usuario_id = ?) eu
            FROM torneios t WHERE t.sabado = ?');
        $st->execute([$uid, tn_dia($q)]);
        $x = $st->fetch() ?: ['status' => 'inscricoes', 'eu' => 0];
        $dias[] = ['qual' => $q, 'nome' => $nome, 'dia' => tn_dia($q), 'status' => $x['status'], 'inscrito' => (bool)$x['eu']];
    }
    // torneios especiais ainda não encerrados entram nas abas, depois do fim de semana
    $esp = db()->prepare("SELECT t.id, t.nome, t.sabado, t.status, (SELECT COUNT(*) FROM torneio_inscritos i WHERE i.torneio_id = t.id AND i.usuario_id = ?) eu
        FROM torneios t WHERE t.especial = 1 AND t.status IN ('inscricoes', 'andamento') ORDER BY t.inicio LIMIT 6");
    $esp->execute([$uid]);
    foreach ($esp->fetchAll() as $e) {
        $dias[] = ['qual' => 'x' . $e['id'], 'nome' => $e['nome'], 'dia' => $e['sabado'], 'status' => $e['status'], 'inscrito' => (bool)$e['eu']];
    }
    return ['dias' => $dias, 'torneio' => ['id' => $t['id'], 'qual' => $t['qual'], 'dia_nome' => $t['nome'] ?? ($cfg['dias'][$t['qual']] ?? ''), 'sabado' => $t['sabado'], 'status' => $t['status'], 'rodada' => $t['rodada'],
        'fase' => $t['rodada'] ? tn_nome_fase($t['rodada']) : null, 'inicio' => $t['inicio'], 'agora' => time(),
        'prazo' => $t['status'] === 'andamento' ? tn_prazo($t, $t['rodada']) : null, 'campeao' => $campeao],
        'vagas' => (int)$cfg['vagas'], 'inscritos' => $inscritos, 'inscrito' => $inscrito, 'inscricao' => $taxa,
        'premios' => $premios['pos'], 'premio_total' => $premios['total'], 'premio_pct' => (int)$cfg['premio_pct'], 'garantia' => (int)$cfg['garantia'],
        'item_campeao' => $cfg['item_campeao'] ? $cfg['item_campeao'][2] : null,
        'avatar_campeao' => $cfg['avatar_campeao'] ? $cfg['avatar_campeao'][2] : null,
        'fases' => $fases, 'meu_jogo' => $meu ? ['rival' => $meu['rival']['nome'], 'fase' => tn_nome_fase($t['rodada']),
            'jogando' => (bool)$meu['partida_id'], 'pronto' => (bool)$meu['pronto_' . $meu['meu']]] : null,
        'situacao' => $situacao];
}

/** Resumo curto para o Início: o torneio em que tenho jogo agora, senão o atual. */
function tn_resumo(int $uid): ?array
{
    if (!tn_automatico()) { // o campeonato semanal ocupa o fim de semana
        return null;
    }
    $tl = tn_tela($uid);
    if (!$tl['meu_jogo']) {
        $outro = tn_tela($uid, $tl['torneio']['qual'] === 'sab' ? 'dom' : 'sab');
        if ($outro['meu_jogo']) {
            $tl = $outro;
        }
    }
    return ['status' => $tl['torneio']['status'], 'inscrito' => $tl['inscrito'], 'inscritos' => $tl['inscritos'], 'vagas' => $tl['vagas'],
        'inicio' => $tl['torneio']['inicio'], 'agora' => time(), 'meu_jogo' => $tl['meu_jogo'], 'fase' => $tl['torneio']['fase'],
        'campeao' => $tl['torneio']['campeao'], 'inscricao' => $tl['inscricao'], 'situacao' => $tl['situacao'], 'dia_nome' => $tl['torneio']['dia_nome']];
}
