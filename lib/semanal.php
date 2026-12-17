<?php
// Campeonato semanal (pedido do Tiago, 17/12):
// - Segunda a sexta, das 19h às 22h (Brasília), toda partida do Online (casual ou ranqueado) vale pontos: vitória 3,
//   empate 1, derrota 0. O resto (moedas, XP, pontos do ranqueado) continua normal. Sala, IA e treino não contam.
// - Na sexta, depois das 22h (+ uma folga para as partidas que ainda estão rolando), os 'vagas' (128) melhores da
//   tabela vão para o mata-mata. Só pessoas, sem preencher com rivais automáticos. Se não fechar uma potência de 2
//   (ex.: 80), os de menor pontuação jogam uma Preliminar em duelo único e os melhores passam direto (80: 48 direto,
//   32 jogam, 16 passam = 64).
// - Sábado: fases em jogo único, com sorteio novo a cada fase, até sobrarem 8.
// - Domingo: quartas (sorteadas), depois chave fixa (vencedor do 1 x vencedor do 2, do 3 x do 4), final e disputa
//   do 3º lugar entre os perdedores das semifinais. Domingo é melhor de 3 (MD3).
// Horário marcado (pedido do Tiago, 17/12): cada fase tem hora de início (sábado 13h...). O lobby do campeonato abre
// 10 min antes e há 30 min de tolerância. Quando os dois estão no lobby (tela do campeonato aberta), o jogo marca a
// partida para 2 minutos depois (tempo de escolher o deck) e ela começa sozinha. Quem não aparecer até a tolerância
// perde por W.O. No domingo (MD3), depois de cada partida os dois têm 'serie_min' para voltar ao lobby.
// Tudo anda sozinho: cada vez que alguém abre o Início ou a tela, cs_atual() sorteia, aplica W.O. e abre a
// próxima fase. Horários em segundos Unix.
declare(strict_types=1);

require_once __DIR__ . '/partida.php';

function cs_cfg(): array
{
    return (config('semanal') ?? []) + ['ligado' => true, 'dias' => [1, 2, 3, 4, 5], 'hora_ini' => 19, 'hora_fim' => 22,
        'vagas' => 128, 'folga_min' => 30, 'sabado_horas' => [13, 15, 17, 19], 'domingo_horas' => [14, 16, 18],
        'lobby_min' => 10, 'tolerancia_min' => 30, 'preparo_seg' => 120, 'serie_min' => 10, 'presenca_seg' => 20,
        'premios' => ['campeao' => 5000, 'vice' => 2500, 'terceiro' => 1500, 'quarto' => 1000, 'quartas' => 500],
        'item_campeao' => null, 'avatar_campeao' => null];
}

function cs_fuso(): DateTimeZone
{
    return new DateTimeZone((string)(config('fuso') ?? 'America/Sao_Paulo'));
}

/** Segunda-feira da semana (Y-m-d) do momento dado. */
function cs_semana(?int $agora = null): string
{
    $d = (new DateTimeImmutable('@' . ($agora ?? time())))->setTimezone(cs_fuso());
    return $d->modify('monday this week')->format('Y-m-d');
}

/** Momento (Unix) de "segunda + dias" às tantas horas. */
function cs_hora(string $semana, int $dias, float $horas): int
{
    $d = (new DateTimeImmutable($semana . ' 00:00:00', cs_fuso()))->modify("+$dias day");
    return $d->getTimestamp() + (int)round($horas * 3600);
}

/** A partida começou dentro do horário que vale ponto? Devolve a semana (segunda) ou null. */
function cs_janela(int $quando): ?string
{
    $c = cs_cfg();
    if (empty($c['ligado'])) {
        return null;
    }
    $d = (new DateTimeImmutable('@' . $quando))->setTimezone(cs_fuso());
    if (!in_array((int)$d->format('N'), array_map('intval', $c['dias']), true)) {
        return null;
    }
    $h = (int)$d->format('G') + (int)$d->format('i') / 60;
    return $h >= (float)$c['hora_ini'] && $h < (float)$c['hora_fim'] ? cs_semana($quando) : null;
}

/** Quando a tabela fecha e o mata-mata é sorteado: último dia que vale, hora_fim + folga. */
function cs_sorteio_em(string $semana): int
{
    $c = cs_cfg();
    $ultimo = max(array_map('intval', $c['dias'])) - 1; // 0 = segunda
    return cs_hora($semana, $ultimo, (float)$c['hora_fim']) + 60 * (int)$c['folga_min'];
}

/** Próxima janela que vale ponto (início e fim, Unix), ou a atual se estiver valendo agora. */
function cs_proxima_janela(?int $agora = null): ?array
{
    $c = cs_cfg();
    $agora ??= time();
    $hoje = (new DateTimeImmutable('@' . $agora))->setTimezone(cs_fuso())->setTime(0, 0);
    for ($k = 0; $k < 8; $k++) {
        $d = $hoje->modify("+$k day");
        if (!in_array((int)$d->format('N'), array_map('intval', $c['dias']), true)) {
            continue;
        }
        $ini = $d->getTimestamp() + (int)round((float)$c['hora_ini'] * 3600);
        $fim = $d->getTimestamp() + (int)round((float)$c['hora_fim'] * 3600);
        if ($fim > $agora) {
            return ['inicio' => $ini, 'fim' => $fim, 'agora' => $agora >= $ini];
        }
    }
    return null;
}

/**
 * Fim de uma partida (partida_premiar): soma os pontos da semana. Vale só o Online (casual ou ranqueado) que
 * COMEÇOU dentro do horário; contra o rival automático conta só para a pessoa. $semPremio: lados que não contam
 * (ex.: mesma dupla jogando demais no dia).
 */
function cs_registrar(array $p, bool $semPremio = false): void
{
    $e = $p['estado'];
    if ($p['modo'] !== 'online' || $semPremio || isset($e['semanal']) || !empty($e['treino']) || !empty($e['tutorial'])) {
        return;
    }
    $fim = $e['fim'] ?? null;
    if (!$fim || ($fim['motivo'] ?? '') === 'cancelada') {
        return;
    }
    $semana = cs_janela((int)($e['criada_em'] ?? time()));
    if ($semana === null) {
        return;
    }
    $st = db()->prepare('SELECT status FROM semanal WHERE semana = ?');
    $st->execute([$semana]);
    $status = $st->fetchColumn();
    if ($status !== false && $status !== 'pontos') { // a tabela já fechou (o sorteio já saiu)
        return;
    }
    $lados = [1 => (int)$p['j1']];
    if ($p['j2'] !== null) {
        $lados[2] = (int)$p['j2'];
    }
    $up = db()->prepare('INSERT INTO semanal_pontos (semana, usuario_id, pontos, vitorias, empates, derrotas, jogos, ultimo)
        VALUES (?, ?, ?, ?, ?, ?, 1, ?) ON DUPLICATE KEY UPDATE pontos = pontos + VALUES(pontos), vitorias = vitorias + VALUES(vitorias),
        empates = empates + VALUES(empates), derrotas = derrotas + VALUES(derrotas), jogos = jogos + 1, ultimo = VALUES(ultimo)');
    $v = (int)$fim['vencedor'];
    foreach ($lados as $lado => $uid) {
        $vit = $v === $lado ? 1 : 0;
        $emp = $v === 0 ? 1 : 0;
        $up->execute([$semana, $uid, $vit * 3 + $emp, $vit, $emp, (int)($v !== 0 && !$vit), time()]);
    }
}

/** Tabela da semana (só quem jogou), na ordem de classificação. */
function cs_tabela(string $semana, int $limite = 0): array
{
    $sql = 'SELECT p.usuario_id, u.nome, p.pontos, p.vitorias, p.empates, p.derrotas, p.jogos FROM semanal_pontos p
        JOIN usuarios u ON u.id = p.usuario_id WHERE p.semana = ? AND p.jogos > 0
        ORDER BY p.pontos DESC, p.vitorias DESC, p.derrotas ASC, p.ultimo ASC, p.usuario_id ASC' . ($limite > 0 ? ' LIMIT ' . $limite : '');
    $st = db()->prepare($sql);
    $st->execute([$semana]);
    $r = [];
    foreach ($st->fetchAll() as $i => $l) {
        $r[] = ['pos' => $i + 1, 'id' => (int)$l['usuario_id'], 'nome' => $l['nome'], 'pontos' => (int)$l['pontos'], 'vitorias' => (int)$l['vitorias'],
            'empates' => (int)$l['empates'], 'derrotas' => (int)$l['derrotas'], 'jogos' => (int)$l['jogos']];
    }
    return $r;
}

/** Minha linha na tabela (posição e pontos), ou null se não joguei. */
function cs_minha_linha(string $semana, int $uid): ?array
{
    foreach (cs_tabela($semana) as $l) {
        if ($l['id'] === $uid) {
            return $l;
        }
    }
    return null;
}

function cs_nome_fase(int $jogadores, bool $preliminar = false): string
{
    if ($preliminar) {
        return 'Preliminar';
    }
    return [2 => 'Final', 4 => 'Semifinal', 8 => 'Quartas de final', 16 => 'Oitavas de final'][$jogadores] ?? "Fase de $jogadores";
}

/**
 * Plano do mata-mata para N classificados: lista de fases com nome, dia, prazo, vitórias necessárias e como a
 * fase é montada ('sorteio' ou 'chave' fixa a partir da fase anterior).
 */
function cs_plano(string $semana, int $n): array
{
    $c = cs_cfg();
    $p = 1;
    while ($p * 2 <= $n) {
        $p *= 2;
    }
    $fases = [];
    if ($n > $p) {
        $fases[] = ['nome' => cs_nome_fase($n, true), 'dia' => 'sab', 'jogadores' => $n];
    }
    for ($t = $p; $t > 8; $t = intdiv($t, 2)) {
        $fases[] = ['nome' => cs_nome_fase($t), 'dia' => 'sab', 'jogadores' => $t];
    }
    $primeiroDom = true;
    for ($t = min($p, 8); $t >= 2; $t = intdiv($t, 2)) {
        $fases[] = ['nome' => cs_nome_fase($t), 'dia' => 'dom', 'jogadores' => $t, 'chave' => !$primeiroDom];
        $primeiroDom = false;
    }
    // horários: as primeiras k horas da lista de cada dia (13h, 15h, 17h... no sábado)
    foreach (['sab' => [5, 'sabado'], 'dom' => [6, 'domingo']] as $dia => [$off, $nome]) {
        $idx = array_keys(array_filter($fases, fn($f) => $f['dia'] === $dia));
        $horas = array_values($c[$nome . '_horas']);
        foreach ($idx as $k => $i) {
            $h = (float)($horas[$k] ?? (end($horas) + 2 * ($k - count($horas) + 1))); // faltou horário: +2h depois do último
            $fases[$i]['horario'] = cs_hora($semana, $off, $h);
            $fases[$i]['abre'] = $fases[$i]['horario'] - 60 * (int)$c['lobby_min'];
            $fases[$i]['prazo'] = $fases[$i]['horario'] + 60 * (int)$c['tolerancia_min'];
            $fases[$i]['vitorias'] = $dia === 'dom' ? 2 : 1; // domingo: melhor de 3
        }
    }
    // a final que vem depois da semifinal tem também a disputa do 3º lugar
    $ult = count($fases) - 1;
    if ($ult >= 1 && $fases[$ult]['jogadores'] === 2 && $fases[$ult - 1]['jogadores'] === 4) {
        $fases[$ult]['nome'] = 'Final e 3º lugar';
        $fases[$ult]['terceiro'] = true;
    }
    return $fases;
}

function cs_carregar(string $semana): array
{
    $st = db()->prepare('SELECT * FROM semanal WHERE semana = ?');
    $st->execute([$semana]);
    $s = $st->fetch();
    if (!$s) {
        falhar('Campeonato não encontrado.', 404);
    }
    $s['fase'] = (int)$s['fase'];
    $s['plano'] = $s['plano'] ? json_decode($s['plano'], true) : [];
    return $s;
}

/** O campeonato desta semana já atualizado (cria na primeira vez). A semana anterior, se ficou para trás, termina antes. */
function cs_atual(?string $semana = null): array
{
    $semana ??= cs_semana();
    $ant = (new DateTimeImmutable($semana))->modify('-7 day')->format('Y-m-d');
    $st = db()->prepare("SELECT status FROM semanal WHERE semana = ?");
    $st->execute([$ant]);
    if (in_array($st->fetchColumn(), ['pontos', 'mata'], true)) {
        cs_avancar($ant);
    }
    db()->prepare('INSERT IGNORE INTO semanal (semana) VALUES (?)')->execute([$semana]);
    cs_avancar($semana);
    return cs_carregar($semana);
}

function cs_jogos(string $semana, int $fase): array
{
    $st = db()->prepare('SELECT * FROM semanal_jogos WHERE semana = ? AND fase = ? ORDER BY jogo');
    $st->execute([$semana, $fase]);
    $n = fn($x) => $x === null ? null : (int)$x;
    return array_map(fn($j) => ['fase' => (int)$j['fase'], 'jogo' => (int)$j['jogo'], 'a' => (int)$j['a'], 'b' => $n($j['b']),
        'vencedor' => $n($j['vencedor']), 'vit_a' => (int)$j['vit_a'], 'vit_b' => (int)$j['vit_b'], 'partida_id' => $n($j['partida_id']),
        'pronto_a' => $n($j['pronto_a']), 'pronto_b' => $n($j['pronto_b']), 'wo' => (bool)$j['wo'], 'terceiro' => (bool)$j['terceiro'],
        'horario' => (int)$j['horario'], 'inicio' => $n($j['inicio'])], $st->fetchAll());
}

/** Faz o campeonato andar: sorteio na sexta à noite, W.O. no prazo e próxima fase quando a atual acaba. */
function cs_avancar(string $semana, bool $forcar = false): void
{
    if ((int)db()->query("SELECT GET_LOCK('cartas_semanal', 5)")->fetchColumn() !== 1) {
        return;
    }
    try {
        for ($volta = 0; $volta < 20; $volta++) {
            $s = cs_carregar($semana);
            if ($s['status'] === 'pontos') {
                if (!$forcar && time() < cs_sorteio_em($semana)) {
                    return;
                }
                cs_sortear($semana);
                $forcar = false;
                continue;
            }
            if ($s['status'] !== 'mata') {
                return;
            }
            $f = $s['fase'];
            foreach (cs_jogos($semana, $f) as $j) {
                if ($j['vencedor'] !== null || $j['b'] === null) {
                    continue;
                }
                if ($j['inicio'] !== null) { // partida marcada: quando der a hora, ela começa (mesmo sem ninguém abrir o lobby)
                    if (time() >= $j['inicio']) {
                        cs_criar_partida($semana, $f, $j['jogo']);
                    }
                    continue;
                }
                if ($j['partida_id']) { // partida rolando: espera acabar
                    $st = db()->prepare('SELECT status FROM partidas WHERE id = ?');
                    $st->execute([$j['partida_id']]);
                    if ($st->fetchColumn() !== 'fim') {
                        continue;
                    }
                }
                if (!$forcar && time() < cs_limite($j)) {
                    continue;
                }
                // Tolerância vencida: passa quem apareceu no lobby e o outro não; os dois sumiram, quem venceu mais
                // partidas da série; empatado, sorteio.
                if ($j['pronto_a'] && !$j['pronto_b']) {
                    $v = $j['a'];
                } elseif ($j['pronto_b'] && !$j['pronto_a']) {
                    $v = $j['b'];
                } elseif ($j['vit_a'] !== $j['vit_b']) {
                    $v = $j['vit_a'] > $j['vit_b'] ? $j['a'] : $j['b'];
                } else {
                    $v = random_int(0, 1) ? $j['a'] : $j['b'];
                }
                db()->prepare('UPDATE semanal_jogos SET vencedor = ?, wo = 1 WHERE semana = ? AND fase = ? AND jogo = ? AND vencedor IS NULL')
                    ->execute([$v, $semana, $f, $j['jogo']]);
            }
            $forcar = false;
            $jogos = cs_jogos($semana, $f);
            if (array_filter($jogos, fn($j) => $j['vencedor'] === null)) {
                return;
            }
            if ($f >= count($s['plano'])) {
                cs_premiar($semana, $s['plano'], $jogos);
                return;
            }
            cs_montar($semana, $f + 1, $s['plano'][$f], $jogos);
            db()->prepare('UPDATE semanal SET fase = ? WHERE semana = ?')->execute([$f + 1, $semana]);
        }
    } finally {
        db()->query("SELECT RELEASE_LOCK('cartas_semanal')");
    }
}

/** Fecha a tabela: os melhores vão para o mata-mata e sai o sorteio da 1ª fase. Menos de 2: sem mata-mata. */
function cs_sortear(string $semana): void
{
    $class = cs_tabela($semana, (int)cs_cfg()['vagas']);
    transacao(function ($pdo) use ($semana, $class) {
        $ins = $pdo->prepare('INSERT IGNORE INTO semanal_classificados (semana, usuario_id, posicao, pontos) VALUES (?, ?, ?, ?)');
        foreach ($class as $l) {
            $ins->execute([$semana, $l['id'], $l['pos'], $l['pontos']]);
        }
        $n = count($class);
        if ($n < 2) {
            $pdo->prepare("UPDATE semanal SET status = 'cancelado' WHERE semana = ?")->execute([$semana]);
            return;
        }
        $plano = cs_plano($semana, $n);
        $uids = array_column($class, 'id');
        $jogos = [];
        if ($plano[0]['nome'] === 'Preliminar') {
            $p = $plano[1]['jogadores'] ?? 2;
            $diretos = array_slice($uids, 0, 2 * $p - $n); // os melhores passam direto
            $duelo = array_slice($uids, 2 * $p - $n);       // os de menor pontuação jogam
            shuffle($duelo);
            for ($k = 0; $k < count($duelo); $k += 2) {
                $jogos[] = [$duelo[$k], $duelo[$k + 1]];
            }
            foreach ($diretos as $u) {
                $jogos[] = [$u, null];
            }
        } else {
            shuffle($uids);
            for ($k = 0; $k < count($uids); $k += 2) {
                $jogos[] = [$uids[$k], $uids[$k + 1]];
            }
        }
        cs_gravar_jogos($pdo, $semana, 1, $jogos, (int)$plano[0]['horario']);
        $pdo->prepare("UPDATE semanal SET status = 'mata', fase = 1, plano = ? WHERE semana = ?")->execute([json_encode($plano), $semana]);
    });
}

/** Grava os jogos de uma fase. [a, null] = passa direto. [a, b, true] = disputa do 3º lugar. */
function cs_gravar_jogos(PDO $pdo, string $semana, int $fase, array $jogos, int $horario): void
{
    $horario = max($horario, time()); // fase anterior atrasou: a hora conta de agora
    $ins = $pdo->prepare('INSERT IGNORE INTO semanal_jogos (semana, fase, jogo, a, b, vencedor, terceiro, horario) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($jogos as $k => $j) {
        $ins->execute([$semana, $fase, $k + 1, $j[0], $j[1], $j[1] === null ? $j[0] : null, empty($j[2]) ? 0 : 1, $horario]);
    }
}

/** Até quando os dois podem chegar no lobby: hora + tolerância; na série (domingo), fim da partida anterior + 'serie_min'. */
function cs_limite(array $j): int
{
    $c = cs_cfg();
    return $j['horario'] + 60 * (int)($j['vit_a'] + $j['vit_b'] > 0 ? $c['serie_min'] : $c['tolerancia_min']);
}

/** Quando o lobby do confronto abre (10 min antes; na série, na hora). */
function cs_abre(array $j): int
{
    return $j['vit_a'] + $j['vit_b'] > 0 ? $j['horario'] : $j['horario'] - 60 * (int)cs_cfg()['lobby_min'];
}

/** Monta a fase seguinte com os vencedores: sábado e quartas por sorteio; depois, chave fixa (1x2, 3x4). */
function cs_montar(string $semana, int $fase, array $info, array $anteriores): void
{
    $venc = [];
    $perd = [];
    foreach ($anteriores as $j) {
        if (!empty($j['terceiro'])) {
            continue;
        }
        $venc[] = $j['vencedor'];
        if ($j['b'] !== null) {
            $perd[] = $j['vencedor'] === $j['a'] ? $j['b'] : $j['a'];
        }
    }
    if (empty($info['chave'])) {
        shuffle($venc);
    }
    $jogos = [];
    for ($k = 0; $k + 1 < count($venc); $k += 2) {
        $jogos[] = [$venc[$k], $venc[$k + 1]];
    }
    if (!empty($info['terceiro']) && count($perd) === 2) {
        $jogos[] = [$perd[0], $perd[1], true];
    }
    transacao(fn($pdo) => cs_gravar_jogos($pdo, $semana, $fase, $jogos, (int)$info['horario']));
}

/** Fim: campeão, vice, 3º, 4º e quem caiu nas quartas ganham moedas (e um aviso). */
function cs_premiar(string $semana, array $plano, array $final): void
{
    $pr = cs_cfg()['premios'];
    $pos = [];
    foreach ($final as $j) {
        if ($j['b'] === null) {
            continue;
        }
        $perdeu = $j['vencedor'] === $j['a'] ? $j['b'] : $j['a'];
        if ($j['terceiro']) {
            $pos[$j['vencedor']] = 'terceiro';
            $pos[$perdeu] = 'quarto';
        } else {
            $pos[$j['vencedor']] = 'campeao';
            $pos[$perdeu] = 'vice';
        }
    }
    foreach ($plano as $i => $f) { // quem perdeu nas quartas (e, sem disputa de 3º, nas semifinais)
        $rotulo = $f['jogadores'] === 8 ? 'quartas' : ($f['jogadores'] === 4 && empty($plano[$i + 1]['terceiro']) ? 'terceiro' : null);
        if (!$rotulo || $f['nome'] === 'Preliminar') {
            continue;
        }
        foreach (cs_jogos($semana, $i + 1) as $j) {
            if ($j['b'] !== null) {
                $pos[$j['vencedor'] === $j['a'] ? $j['b'] : $j['a']] ??= $rotulo;
            }
        }
    }
    $txt = ['campeao' => '🏆 Você é o CAMPEÃO', 'vice' => '🥈 Você foi vice-campeão', 'terceiro' => '🥉 Você ficou em 3º lugar',
        'quarto' => '🎖️ Você ficou em 4º lugar', 'quartas' => '⚔️ Você chegou às quartas de final'];
    $data = (new DateTimeImmutable($semana))->format('d/m');
    $cfg = cs_cfg();
    transacao(function ($pdo) use ($semana, $pos, $pr, $txt, $data, $cfg) {
        $st = $pdo->prepare("UPDATE semanal SET status = 'fim' WHERE semana = ? AND status = 'mata'");
        $st->execute([$semana]);
        if ($st->rowCount() === 0) {
            return;
        }
        $pdo->prepare('UPDATE semanal SET campeao = ? WHERE semana = ?')->execute([array_search('campeao', $pos, true) ?: null, $semana]);
        foreach ($pos as $uid => $r) {
            $moedas = (int)($pr[$r] ?? 0);
            if ($moedas) {
                $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$moedas, $uid]);
            }
            $msg = $txt[$r] . " no Campeonato da semana de $data!";
            foreach ($r === 'campeao' ? ['item_campeao' => 'verso', 'avatar_campeao' => 'avatar'] : [] as $k => $nomeTipo) {
                if ($it = $cfg[$k]) { // verso e avatar exclusivos do campeão
                    $pdo->prepare('INSERT IGNORE INTO visuais (usuario_id, tipo, item) VALUES (?, ?, ?)')->execute([$uid, $it[0], $it[1]]);
                    $msg .= " Ganhou o $nomeTipo {$it[2]}.";
                }
            }
            $pdo->prepare('INSERT INTO presentes (usuario_id, carta_id, quantidade, moedas, mensagem) VALUES (?, NULL, 0, ?, ?)')
                ->execute([$uid, $moedas, mb_substr($msg, 0, 255)]);
        }
    });
}

/** O meu jogo da fase atual ainda sem vencedor (ou null). */
function cs_meu_jogo(array $s, int $uid): ?array
{
    if ($s['status'] !== 'mata') {
        return null;
    }
    foreach (cs_jogos($s['semana'], $s['fase']) as $j) {
        if ($j['vencedor'] === null && ($j['a'] === $uid || $j['b'] === $uid)) {
            $lado = $j['a'] === $uid ? 'a' : 'b';
            return $j + ['meu' => $lado, 'rival' => $lado === 'a' ? $j['b'] : $j['a']];
        }
    }
    return null;
}

/**
 * Estar no lobby do campeonato: a tela chama a cada poucos segundos. Marca presença; com os dois presentes, marca a
 * partida para daqui a 'preparo_seg' (2 min para escolher o deck); na hora, a partida é criada.
 * Devolve ['partida' => id] quando já dá para entrar, senão a situação do lobby.
 */
function cs_lobby(int $uid): array
{
    $s = cs_atual();
    $j = cs_meu_jogo($s, $uid);
    if (!$j) {
        falhar('Você não tem partida para jogar agora no campeonato.');
    }
    $c = cs_cfg();
    if (time() < cs_abre($j)) {
        return ['lobby' => 'fechado', 'abre' => cs_abre($j), 'horario' => $j['horario']];
    }
    if ($j['partida_id']) {
        $st = db()->prepare('SELECT status FROM partidas WHERE id = ?');
        $st->execute([$j['partida_id']]);
        if ($st->fetchColumn() !== 'fim') {
            return ['partida' => $j['partida_id']];
        }
    }
    $r = transacao(function ($pdo) use ($s, $j, $c) {
        $st = $pdo->prepare('SELECT * FROM semanal_jogos WHERE semana = ? AND fase = ? AND jogo = ? FOR UPDATE');
        $st->execute([$s['semana'], $s['fase'], $j['jogo']]);
        $l = $st->fetch();
        if ($l['vencedor'] !== null) {
            return ['lobby' => 'fim'];
        }
        $eu = $j['meu'];
        $ele = $eu === 'a' ? 'b' : 'a';
        $pdo->prepare("UPDATE semanal_jogos SET pronto_$eu = ? WHERE semana = ? AND fase = ? AND jogo = ?")->execute([time(), $s['semana'], $s['fase'], $j['jogo']]);
        $rivalAqui = $l["pronto_$ele"] && (int)$l["pronto_$ele"] >= time() - (int)$c['presenca_seg'];
        $inicio = $l['inicio'] === null ? null : (int)$l['inicio'];
        $livre = !$l['partida_id'] || $pdo->query('SELECT status FROM partidas WHERE id = ' . (int)$l['partida_id'])->fetchColumn() === 'fim';
        if ($inicio === null && $rivalAqui && $livre) { // os dois no lobby: partida marcada para daqui a 2 minutos
            $inicio = time() + (int)$c['preparo_seg'];
            $pdo->prepare('UPDATE semanal_jogos SET inicio = ? WHERE semana = ? AND fase = ? AND jogo = ?')->execute([$inicio, $s['semana'], $s['fase'], $j['jogo']]);
        }
        return ['lobby' => 'aberto', 'rival_aqui' => $rivalAqui, 'inicio' => $inicio, 'limite' => cs_limite($j + ['horario' => (int)$l['horario']])];
    });
    if (($r['inicio'] ?? null) !== null && time() >= $r['inicio']) {
        $pid = cs_criar_partida($s['semana'], $s['fase'], $j['jogo']);
        if ($pid) {
            return ['partida' => $pid];
        }
    }
    return $r + ['agora' => time()];
}

/** Chegou a hora marcada: cria a partida com o deck ativo de cada um. Devolve o id (ou null se não deu). */
function cs_criar_partida(string $semana, int $fase, int $jogo): ?int
{
    return transacao(function ($pdo) use ($semana, $fase, $jogo) {
        $st = $pdo->prepare('SELECT * FROM semanal_jogos WHERE semana = ? AND fase = ? AND jogo = ? FOR UPDATE');
        $st->execute([$semana, $fase, $jogo]);
        $l = $st->fetch();
        if (!$l || $l['vencedor'] !== null || $l['inicio'] === null || time() < (int)$l['inicio']) {
            return $l && $l['partida_id'] && $l['inicio'] === null ? (int)$l['partida_id'] : null;
        }
        $plano = json_decode((string)$pdo->query('SELECT plano FROM semanal WHERE semana = ' . $pdo->quote($semana))->fetchColumn(), true);
        $info = $plano[$fase - 1];
        $a = (int)$l['a'];
        $b = (int)$l['b'];
        $serie = (int)$l['vit_a'] + (int)$l['vit_b'] + 1;
        $nome = $info['nome'] . (!empty($l['terceiro']) ? ' (3º lugar)' : '') . ((int)$info['vitorias'] > 1 ? " · jogo $serie" : '');
        // deck que não está pronto (ou partida presa em outro lugar): perde esta partida da série
        $deck = [];
        foreach (['a' => $a, 'b' => $b] as $lado => $uid) {
            try {
                $deck[$lado] = partida_em_andamento($uid) ? null : deck_para_jogar($uid);
            } catch (ErroJogo $e) {
                $deck[$lado] = null;
            }
        }
        if (!$deck['a'] || !$deck['b']) {
            $perde = !$deck['a'] ? 'a' : 'b';
            $ganha = $perde === 'a' ? 'b' : 'a';
            $pdo->prepare("UPDATE semanal_jogos SET vit_$ganha = vit_$ganha + 1, inicio = NULL, pronto_a = NULL, pronto_b = NULL, horario = ?
                WHERE semana = ? AND fase = ? AND jogo = ?")->execute([time(), $semana, $fase, $jogo]);
            $pdo->prepare("UPDATE semanal_jogos SET vencedor = IF(vit_a >= ?, a, b) WHERE semana = ? AND fase = ? AND jogo = ? AND (vit_a >= ? OR vit_b >= ?)")
                ->execute([(int)$info['vitorias'], $semana, $fase, $jogo, (int)$info['vitorias'], (int)$info['vitorias']]);
            return null;
        }
        $pid = partida_criar('online', $a, $b, $deck['a'], $deck['b'], null,
            ['casual' => true, 'semanal' => ['semana' => $semana, 'fase' => $fase, 'jogo' => $jogo, 'nome' => $nome,
                'vitorias' => (int)$info['vitorias'], 'lados' => ['1' => 'a', '2' => 'b']]]);
        $pdo->prepare('UPDATE semanal_jogos SET partida_id = ?, inicio = NULL WHERE semana = ? AND fase = ? AND jogo = ?')->execute([$pid, $semana, $fase, $jogo]);
        return $pid;
    });
}

/** Fim de uma partida da chave (partida_premiar): soma na série; quem chega às vitórias necessárias passa. Empate: mais rodadas (ou sorteio). */
function cs_resultado(array $estado, int $vencedorLado): void
{
    $sm = $estado['semanal'] ?? null;
    if (!$sm) {
        return;
    }
    if ($vencedorLado === 0) {
        $r1 = (int)($estado['stats']['1']['rodadas'] ?? 0);
        $r2 = (int)($estado['stats']['2']['rodadas'] ?? 0);
        $vencedorLado = $r1 === $r2 ? random_int(1, 2) : ($r1 > $r2 ? 1 : 2);
    }
    $lado = $sm['lados'][(string)$vencedorLado] === 'a' ? 'a' : 'b';
    $chave = [$sm['semana'], (int)$sm['fase'], (int)$sm['jogo']];
    // próxima partida da série: os dois voltam ao lobby (contando de agora, com 'serie_min' de tolerância)
    db()->prepare("UPDATE semanal_jogos SET vit_$lado = vit_$lado + 1, pronto_a = NULL, pronto_b = NULL, inicio = NULL, horario = ?
        WHERE semana = ? AND fase = ? AND jogo = ? AND vencedor IS NULL")->execute([time(), ...$chave]);
    db()->prepare("UPDATE semanal_jogos SET vencedor = IF(vit_a >= ?, a, b)
        WHERE semana = ? AND fase = ? AND jogo = ? AND vencedor IS NULL AND (vit_a >= ? OR vit_b >= ?)")
        ->execute([(int)$sm['vitorias'], ...$chave, (int)$sm['vitorias'], (int)$sm['vitorias']]);
}

/**
 * Quem pode entrar na tela do campeonato: na semana, quem já fez ponto (jogou no horário); no mata-mata, só quem
 * ainda está vivo na fase atual (o admin sempre entra); no fim, os classificados.
 */
function cs_participa(array $s, int $uid): bool
{
    if ($s['status'] === 'pontos') {
        $st = db()->prepare('SELECT 1 FROM semanal_pontos WHERE semana = ? AND usuario_id = ? AND jogos > 0');
        $st->execute([$s['semana'], $uid]);
        return (bool)$st->fetchColumn();
    }
    if ($s['status'] === 'mata') {
        $ultima = $s['fase'] >= count($s['plano']);
        foreach (cs_jogos($s['semana'], $s['fase']) as $j) {
            if (($j['a'] === $uid || $j['b'] === $uid) && ($ultima || $j['vencedor'] === null || $j['vencedor'] === $uid)) {
                return true;
            }
        }
        return false;
    }
    if ($s['status'] === 'fim') {
        $st = db()->prepare('SELECT 1 FROM semanal_classificados WHERE semana = ? AND usuario_id = ?');
        $st->execute([$s['semana'], $uid]);
        return (bool)$st->fetchColumn();
    }
    return false;
}

/** Nomes das contas (id => nome). */
function cs_nomes(array $ids): array
{
    $ids = array_values(array_unique(array_filter($ids)));
    if (!$ids) {
        return [];
    }
    $st = db()->prepare('SELECT id, nome FROM usuarios WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $st->execute($ids);
    return array_map('strval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
}

/** Jogos de uma fase prontos para mostrar (nomes, placar da série, quem venceu, jogando agora). */
function cs_jogos_vista(string $semana, int $fase, int $uid): array
{
    $jogos = cs_jogos($semana, $fase);
    $nomes = cs_nomes(array_merge(array_column($jogos, 'a'), array_column($jogos, 'b')));
    $vivas = [];
    $ids = array_filter(array_column($jogos, 'partida_id'));
    if ($ids) {
        $st = db()->query('SELECT id FROM partidas WHERE status <> \'fim\' AND id IN (' . implode(',', array_map('intval', $ids)) . ')');
        $vivas = array_flip(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
    }
    return array_map(fn($j) => ['jogo' => $j['jogo'], 'terceiro' => $j['terceiro'], 'direto' => $j['b'] === null,
        'a' => ['id' => $j['a'], 'nome' => $nomes[$j['a']] ?? '?', 'eu' => $j['a'] === $uid, 'vit' => $j['vit_a']],
        'b' => $j['b'] === null ? null : ['id' => $j['b'], 'nome' => $nomes[$j['b']] ?? '?', 'eu' => $j['b'] === $uid, 'vit' => $j['vit_b']],
        'vencedor' => $j['vencedor'], 'wo' => $j['wo'] && $j['b'] !== null,
        'jogando' => $j['partida_id'] && isset($vivas[$j['partida_id']])], $jogos);
}

/** Resumo para o Início (propaganda para todos): situação, tabela curta ou jogos da fase, campeão. */
function cs_vitrine(int $uid): ?array
{
    $c = cs_cfg();
    if (empty($c['ligado'])) {
        return null;
    }
    $s = cs_atual();
    $r = ['semana' => $s['semana'], 'status' => $s['status'], 'agora' => time(), 'participa' => cs_participa($s, $uid),
        'hora_ini' => (int)$c['hora_ini'], 'hora_fim' => (int)$c['hora_fim'], 'vagas' => (int)$c['vagas'], 'premios' => $c['premios']];
    if ($s['status'] === 'pontos') {
        $r['janela'] = cs_proxima_janela();
        $r['sorteio'] = cs_sorteio_em($s['semana']);
        $r['topo'] = cs_tabela($s['semana'], 5);
        $r['eu'] = cs_minha_linha($s['semana'], $uid);
        $st = db()->prepare('SELECT COUNT(*) FROM semanal_pontos WHERE semana = ? AND jogos > 0');
        $st->execute([$s['semana']]);
        $r['jogadores'] = (int)$st->fetchColumn();
    } elseif ($s['status'] === 'mata') {
        $info = $s['plano'][$s['fase'] - 1];
        $r['fase'] = ['nome' => $info['nome'], 'horario' => (int)$info['horario'], 'prazo' => (int)$info['prazo'], 'abre' => (int)$info['abre'], 'md3' => (int)$info['vitorias'] > 1];
        $jogos = array_values(array_filter(cs_jogos_vista($s['semana'], $s['fase'], $uid), fn($j) => !$j['direto']));
        $r['vivos'] = count(array_filter(cs_jogos($s['semana'], $s['fase']), fn($j) => $j['vencedor'] === null)) * 2;
        $r['jogos'] = array_slice($jogos, 0, 8);
        $r['total_jogos'] = count($jogos);
        $mj = cs_meu_jogo($s, $uid);
        $r['meu_jogo'] = $mj ? ['rival' => cs_nomes([$mj['rival']])[$mj['rival']] ?? '?', 'fase' => $info['nome'], 'abre' => cs_abre($mj),
            'horario' => $mj['horario'], 'limite' => cs_limite($mj)] : null;
    } elseif ($s['status'] === 'fim') {
        $r['podio'] = cs_podio($s);
    }
    // campeão da semana passada, para quem abriu na segunda
    $st = db()->prepare("SELECT s.campeao, u.nome FROM semanal s JOIN usuarios u ON u.id = s.campeao WHERE s.semana < ? AND s.status = 'fim' ORDER BY s.semana DESC LIMIT 1");
    $st->execute([$s['semana']]);
    $ant = $st->fetch();
    $r['ultimo_campeao'] = $ant ? $ant['nome'] : null;
    return $r;
}

/** Pódio do fim: campeão, vice, 3º e 4º. */
function cs_podio(array $s): array
{
    $final = cs_jogos($s['semana'], count($s['plano']));
    $ids = [];
    foreach ($final as $j) {
        if ($j['b'] === null) {
            continue;
        }
        $perdeu = $j['vencedor'] === $j['a'] ? $j['b'] : $j['a'];
        $ids += $j['terceiro'] ? [3 => $j['vencedor'], 4 => $perdeu] : [1 => $j['vencedor'], 2 => $perdeu];
    }
    ksort($ids);
    $nomes = cs_nomes(array_values($ids));
    return array_map(fn($id) => $nomes[$id] ?? '?', $ids);
}

/** Tela do campeonato: só para quem está participando (o resto vê a vitrine no Início). */
function cs_tela(int $uid): array
{
    $s = cs_atual();
    $u = usuario($uid);
    if (!cs_participa($s, $uid) && empty($u['admin'])) {
        falhar($s['status'] === 'mata' ? 'Só quem ainda está no mata-mata entra na tela do campeonato. A chave aparece no Início.'
            : 'Jogue uma partida do Online entre ' . cs_cfg()['hora_ini'] . 'h e ' . cs_cfg()['hora_fim'] . 'h (segunda a sexta) para entrar no campeonato.', 403);
    }
    $r = cs_vitrine($uid);
    $r['admin'] = !empty($u['admin']);
    if ($s['status'] === 'pontos') {
        $r['tabela'] = cs_tabela($s['semana'], (int)cs_cfg()['vagas'] + 32); // um pouco além do corte, para ver quem está perto
        return $r;
    }
    $r['fases'] = [];
    foreach ($s['plano'] as $i => $f) {
        $r['fases'][] = ['nome' => $f['nome'], 'dia' => $f['dia'], 'horario' => (int)$f['horario'], 'prazo' => (int)$f['prazo'], 'abre' => (int)$f['abre'], 'md3' => (int)$f['vitorias'] > 1,
            'atual' => $s['status'] === 'mata' && $s['fase'] === $i + 1, 'jogos' => $i + 1 <= $s['fase'] ? cs_jogos_vista($s['semana'], $i + 1, $uid) : []];
    }
    $mj = cs_meu_jogo($s, $uid);
    if ($mj) {
        $info = $s['plano'][$s['fase'] - 1];
        $jogando = false;
        if ($mj['partida_id']) {
            $st = db()->prepare('SELECT status FROM partidas WHERE id = ?');
            $st->execute([$mj['partida_id']]);
            $jogando = $st->fetchColumn() !== 'fim';
        }
        $r['meu_jogo'] += ['eu_vit' => $mj['vit_' . $mj['meu']], 'ele_vit' => $mj['vit_' . ($mj['meu'] === 'a' ? 'b' : 'a')],
            'md3' => (int)$info['vitorias'] > 1, 'jogando' => $jogando, 'terceiro' => $mj['terceiro'], 'pode' => time() >= cs_abre($mj), 'inicio' => $mj['inicio']];
    }
    return $r;
}
