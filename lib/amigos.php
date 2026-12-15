<?php
// Amigos: pedidos de amizade, lista com quem está online, convite direto para a Sala e chat rápido na partida.
declare(strict_types=1);

require_once __DIR__ . '/partida.php';

function am_cfg(): array
{
    return (config('amigos') ?? []) + ['max' => 100, 'online_seg' => 120, 'convite_min' => 5, 'chat_intervalo' => 2];
}

function am_frases(): array
{
    return config('chat_rapido') ?? ['👋 Oi!', '🤝 Bom jogo!'];
}

/** A amizade (ou pedido) entre dois jogadores, em qualquer direção. */
function am_relacao(int $a, int $b): ?array
{
    $st = db()->prepare('SELECT de, para, status FROM amigos WHERE (de = ? AND para = ?) OR (de = ? AND para = ?) LIMIT 1');
    $st->execute([$a, $b, $b, $a]);
    $r = $st->fetch();
    return $r ? ['de' => (int)$r['de'], 'para' => (int)$r['para'], 'status' => $r['status']] : null;
}

function am_sao_amigos(int $a, int $b): bool
{
    $r = am_relacao($a, $b);
    return $r !== null && $r['status'] === 'aceito';
}

function am_total(int $uid): int
{
    $st = db()->prepare("SELECT COUNT(*) FROM amigos WHERE status = 'aceito' AND (de = ? OR para = ?)");
    $st->execute([$uid, $uid]);
    return (int)$st->fetchColumn();
}

/** Pede amizade pelo nome. Se o outro já tinha pedido, vira amizade na hora. */
function am_pedir(int $uid, string $nome): array
{
    $nome = trim($nome);
    $st = db()->prepare('SELECT id, nome FROM usuarios WHERE nome = ?');
    $st->execute([$nome]);
    $o = $st->fetch();
    if (!$o) {
        falhar('Não existe jogador com esse nome.');
    }
    $oid = (int)$o['id'];
    if ($oid === $uid) {
        falhar('Esse é você.');
    }
    $r = am_relacao($uid, $oid);
    if ($r && $r['status'] === 'aceito') {
        falhar($o['nome'] . ' já é seu amigo.');
    }
    if ($r && $r['de'] === $uid) {
        falhar('Você já mandou um pedido para ' . $o['nome'] . '.');
    }
    $max = (int)am_cfg()['max'];
    if (am_total($uid) >= $max) {
        falhar("Você chegou ao limite de $max amigos.");
    }
    if ($r) { // ele já tinha pedido: aceita
        if (am_total($oid) >= $max) {
            falhar($o['nome'] . ' chegou ao limite de amigos.');
        }
        db()->prepare("UPDATE amigos SET status = 'aceito' WHERE de = ? AND para = ?")->execute([$oid, $uid]);
        return ['amigo' => $o['nome'], 'aceito' => true];
    }
    db()->prepare("INSERT INTO amigos (de, para, status) VALUES (?, ?, 'pendente')")->execute([$uid, $oid]);
    return ['amigo' => $o['nome'], 'aceito' => false];
}

/** Aceita ou recusa o pedido que outro jogador mandou. */
function am_responder(int $uid, int $de, bool $aceitar): void
{
    $st = db()->prepare("SELECT 1 FROM amigos WHERE de = ? AND para = ? AND status = 'pendente'");
    $st->execute([$de, $uid]);
    if (!$st->fetchColumn()) {
        falhar('Pedido não encontrado.');
    }
    if (!$aceitar) {
        db()->prepare('DELETE FROM amigos WHERE de = ? AND para = ?')->execute([$de, $uid]);
        return;
    }
    $max = (int)am_cfg()['max'];
    if (am_total($uid) >= $max || am_total($de) >= $max) {
        falhar("Limite de $max amigos atingido.");
    }
    db()->prepare("UPDATE amigos SET status = 'aceito' WHERE de = ? AND para = ?")->execute([$de, $uid]);
}

/** Desfaz a amizade ou cancela um pedido enviado. */
function am_remover(int $uid, int $outro): void
{
    db()->prepare('DELETE FROM amigos WHERE (de = ? AND para = ?) OR (de = ? AND para = ?)')->execute([$uid, $outro, $outro, $uid]);
}

/** Situação de um jogador para os amigos: em partida, online ou offline. */
function am_situacao(?string $visto, bool $emPartida): string
{
    if ($emPartida) {
        return 'partida';
    }
    return $visto !== null && strtotime($visto) >= time() - (int)am_cfg()['online_seg'] ? 'online' : 'offline';
}

function am_lista(int $uid): array
{
    require_once __DIR__ . '/nivel.php';
    require_once __DIR__ . '/ranqueado.php';
    $sql = "SELECT u.id, u.nome, u.pontos, u.xp, u.visto_em, a.de, a.status,
              EXISTS(SELECT 1 FROM partidas p WHERE p.status = 'andamento' AND (p.j1 = u.id OR p.j2 = u.id)) AS em_partida
            FROM amigos a JOIN usuarios u ON u.id = IF(a.de = ?, a.para, a.de)
            WHERE a.de = ? OR a.para = ? ORDER BY u.nome";
    $st = db()->prepare($sql);
    $st->execute([$uid, $uid, $uid]);
    $amigos = $recebidos = $enviados = [];
    foreach ($st->fetchAll() as $r) {
        $base = ['id' => (int)$r['id'], 'nome' => $r['nome']];
        if ($r['status'] === 'pendente') {
            if ((int)$r['de'] === $uid) {
                $enviados[] = $base;
            } else {
                $recebidos[] = $base;
            }
            continue;
        }
        $sit = am_situacao($r['visto_em'], (bool)$r['em_partida']);
        $amigos[] = $base + ['situacao' => $sit, 'visto_em' => $r['visto_em'], 'pontos' => (int)$r['pontos'],
            'nivel' => xp_nivel((int)$r['xp'])['nivel'], 'divisao' => rq_divisao((int)$r['pontos'])];
    }
    require_once __DIR__ . '/visual.php';
    $avs = visual_avatares(array_column([...$amigos, ...$recebidos, ...$enviados], 'id'));
    foreach ([&$amigos, &$recebidos, &$enviados] as &$lista) {
        foreach ($lista as &$x) {
            $x['avatar'] = $avs[$x['id']] ?? ['tipo' => 'inicial'];
        }
        unset($x);
    }
    unset($lista);
    $ordem = ['online' => 0, 'partida' => 1, 'offline' => 2];
    usort($amigos, fn ($a, $b) => [$ordem[$a['situacao']], $a['nome']] <=> [$ordem[$b['situacao']], $b['nome']]);
    return ['amigos' => $amigos, 'recebidos' => $recebidos, 'enviados' => $enviados, 'max' => (int)am_cfg()['max'],
        'convites' => am_convites($uid)];
}

/** Convites para Sala que ainda valem (a sala espera e não passou do prazo). */
function am_convites(int $uid): array
{
    $st = db()->prepare("SELECT c.id, u.nome FROM convites c JOIN partidas p ON p.id = c.partida_id AND p.status = 'aguardando'
                         JOIN usuarios u ON u.id = c.de
                         WHERE c.para = ? AND c.recusado = 0 AND c.criado_em > NOW() - INTERVAL ? MINUTE ORDER BY c.id DESC");
    $st->execute([$uid, (int)am_cfg()['convite_min']]);
    return array_map(fn ($r) => ['id' => (int)$r['id'], 'de' => $r['nome']], $st->fetchAll());
}

/** Convida um amigo para uma Sala (cria a sala se ainda não houver). Devolve o id da partida. */
function am_convidar(int $uid, int $amigo): int
{
    if (!am_sao_amigos($uid, $amigo)) {
        falhar('Só dá para convidar amigos.');
    }
    $st = db()->prepare('SELECT nome, visto_em FROM usuarios WHERE id = ?');
    $st->execute([$amigo]);
    $o = $st->fetch();
    if (partida_em_andamento($amigo)) {
        falhar($o['nome'] . ' está numa partida agora.');
    }
    if (am_situacao($o['visto_em'], false) !== 'online') {
        falhar($o['nome'] . ' não está online.');
    }
    $st = db()->prepare("SELECT id FROM partidas WHERE j1 = ? AND modo = 'sala' AND status = 'aguardando' ORDER BY id DESC LIMIT 1");
    $st->execute([$uid]);
    $pid = (int)$st->fetchColumn();
    if (!$pid) {
        $pid = sala_criar($uid); // recusa se houver outra partida em andamento
    }
    db()->prepare('DELETE FROM convites WHERE criado_em < NOW() - INTERVAL 1 DAY')->execute();
    db()->prepare('DELETE FROM convites WHERE partida_id = ? AND para = ?')->execute([$pid, $amigo]);
    db()->prepare('INSERT INTO convites (de, para, partida_id) VALUES (?, ?, ?)')->execute([$uid, $amigo, $pid]);
    return $pid;
}

/** Aceita um convite: entra na sala do amigo. Devolve o id da partida. */
function am_aceitar_convite(int $uid, int $cid): int
{
    $st = db()->prepare("SELECT c.id, p.codigo_sala FROM convites c JOIN partidas p ON p.id = c.partida_id
                         WHERE c.id = ? AND c.para = ? AND c.recusado = 0 AND p.status = 'aguardando'");
    $st->execute([$cid, $uid]);
    $c = $st->fetch();
    if (!$c) {
        falhar('Esse convite não vale mais.');
    }
    $pid = sala_entrar($uid, (string)$c['codigo_sala']);
    db()->prepare('DELETE FROM convites WHERE partida_id = ?')->execute([$pid]);
    return $pid;
}

function am_recusar_convite(int $uid, int $cid): void
{
    db()->prepare('UPDATE convites SET recusado = 1 WHERE id = ? AND para = ?')->execute([$cid, $uid]);
}

/** Quem foi convidado para esta sala (para o dono ver enquanto espera). */
function am_convidados(int $pid): array
{
    $st = db()->prepare('SELECT u.nome, c.recusado FROM convites c JOIN usuarios u ON u.id = c.para WHERE c.partida_id = ? ORDER BY c.id');
    $st->execute([$pid]);
    return array_map(fn ($r) => ['nome' => $r['nome'], 'recusou' => (bool)$r['recusado']], $st->fetchAll());
}

/** Sinal leve que o jogo chama de tempos em tempos: convites, pedidos e amigos online. */
function am_pulso(int $uid): array
{
    $st = db()->prepare("SELECT COUNT(*) FROM amigos WHERE para = ? AND status = 'pendente'");
    $st->execute([$uid]);
    $pedidos = (int)$st->fetchColumn();
    $st = db()->prepare("SELECT COUNT(*) FROM amigos a JOIN usuarios u ON u.id = IF(a.de = ?, a.para, a.de)
                         WHERE a.status = 'aceito' AND (a.de = ? OR a.para = ?) AND u.visto_em >= NOW() - INTERVAL ? SECOND");
    $st->execute([$uid, $uid, $uid, (int)am_cfg()['online_seg']]);
    return ['convites' => am_convites($uid), 'pedidos' => $pedidos, 'online' => (int)$st->fetchColumn()];
}

// ---------- Chat rápido (só frases prontas) ----------

function chat_permitido(array $p): bool
{
    return in_array($p['modo'], ['online', 'sala'], true) && $p['status'] === 'andamento';
}

/** Manda uma frase pronta na partida. Contra o rival automático, às vezes ele responde. */
function chat_enviar(int $uid, int $pid, int $msg): void
{
    $p = partida_carregar($pid);
    $lado = partida_lado($p, $uid);
    if (!chat_permitido($p)) {
        falhar('O chat só funciona em partidas contra outros jogadores.');
    }
    $frases = am_frases();
    if ($msg < 0 || $msg >= count($frases)) {
        falhar('Mensagem inválida.');
    }
    $st = db()->prepare('SELECT 1 FROM chat WHERE partida_id = ? AND lado = ? AND criado_em > NOW() - INTERVAL ? SECOND');
    $st->execute([$pid, $lado, (int)am_cfg()['chat_intervalo']]);
    if ($st->fetchColumn()) {
        falhar('Calma! Espere um pouco para mandar outra.');
    }
    db()->prepare('DELETE FROM chat WHERE criado_em < NOW() - INTERVAL 1 DAY')->execute();
    db()->prepare('INSERT INTO chat (partida_id, lado, msg) VALUES (?, ?, ?)')->execute([$pid, $lado, $msg]);
    if (partida_bot($p) && random_int(1, 100) <= 40) {
        $n = count($frases);
        $resp = $msg === 0 ? 0 : ($msg === $n - 1 ? $n - 1 : [1, 2, 4, 5, 6][random_int(0, 4)] % $n);
        db()->prepare('INSERT INTO chat (partida_id, lado, msg, criado_em) VALUES (?, ?, ?, NOW() + INTERVAL ? SECOND)')
            ->execute([$pid, 3 - $lado, $resp, random_int(2, 4)]);
    }
}

/** Últimas mensagens da partida, do ponto de vista de quem vê. */
function chat_lista(int $pid, int $lado): array
{
    $st = db()->prepare('SELECT id, lado, msg FROM chat WHERE partida_id = ? AND criado_em <= NOW() ORDER BY id DESC LIMIT 12');
    $st->execute([$pid]);
    return array_reverse(array_map(fn ($r) => ['id' => (int)$r['id'], 'eu' => (int)$r['lado'] === $lado, 'msg' => (int)$r['msg']], $st->fetchAll()));
}
