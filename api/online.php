<?php
// Multiplayer: fila por pontos (partida valendo prêmio) e salas com código (entre amigos).
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/partida.php';

const FILA_TIMEOUT = 12; // segundos sem sinal para sair da fila

api(function (string $acao, array $in, string $metodo) {
    $uid = usuario_id();
    switch ($acao) {
        case 'entrar_fila':
            partida_trava_nova($uid);
            if (partida_em_andamento($uid)) {
                falhar('Você já tem uma partida em andamento.', 409);
            }
            deck_para_jogar($uid);
            $tipo = ($in['tipo'] ?? '') === 'casual' ? 'casual' : 'ranqueado'; // casual: só moedas e XP
            db()->prepare('REPLACE INTO fila (usuario_id, pontos, tipo) VALUES (?, ?, ?)')->execute([$uid, usuario($uid)['pontos'], $tipo]);
            return fila_status($uid);

        case 'status_fila':
            return fila_status($uid);

        case 'sair_fila':
            db()->prepare('DELETE FROM fila WHERE usuario_id = ?')->execute([$uid]);
            return [];

        case 'criar_sala':
            return ['partida' => partida_visao(partida_carregar(sala_criar($uid)), $uid)];

        case 'entrar_sala':
            return ['partida' => partida_atualizar(sala_entrar($uid, (string)($in['codigo'] ?? '')), $uid)];
    }
    falhar('Ação desconhecida.', 404);
}, ['status_fila']);

function fila_status(int $uid): array
{
    if ($pid = partida_em_andamento($uid)) {
        db()->prepare('DELETE FROM fila WHERE usuario_id = ?')->execute([$uid]);
        return ['na_fila' => false, 'partida' => $pid];
    }
    $st = db()->prepare('UPDATE fila SET visto_em = NOW() WHERE usuario_id = ?');
    $st->execute([$uid]);
    if ($st->rowCount() === 0) {
        $st = db()->prepare('SELECT 1 FROM fila WHERE usuario_id = ?');
        $st->execute([$uid]);
        if (!$st->fetchColumn()) {
            return ['na_fila' => false, 'partida' => null];
        }
    }
    // Um pareamento por vez (trava com nome no MySQL): dois jogadores procurando ao mesmo tempo travavam a linha
    // um do outro em ordem trocada e o banco derrubava um deles com erro (deadlock). Sem a trava agora, tenta no próximo sinal.
    if ((int)db()->query("SELECT GET_LOCK('cartas_fila', 3)")->fetchColumn() !== 1) {
        return ['na_fila' => true, 'partida' => null, 'espera' => 0];
    }
    try {
        $pid = fila_parear($uid);
    } finally {
        db()->query("SELECT RELEASE_LOCK('cartas_fila')");
    }
    $st = db()->prepare('SELECT TIMESTAMPDIFF(SECOND, entrou_em, NOW()) FROM fila WHERE usuario_id = ?');
    $st->execute([$uid]);
    return ['na_fila' => $pid === null, 'partida' => $pid, 'espera' => (int)$st->fetchColumn()];
}

/** Procura rival na fila (ou o jogador automático) e cria a partida. Chamar com a trava 'cartas_fila'. */
function fila_parear(int $uid): ?int
{
    return transacao(function ($pdo) use ($uid) {
        $pdo->prepare('DELETE FROM fila WHERE visto_em < NOW() - INTERVAL ' . FILA_TIMEOUT . ' SECOND')->execute();
        $st = $pdo->prepare('SELECT usuario_id, pontos, tipo, TIMESTAMPDIFF(SECOND, entrou_em, NOW()) AS espera FROM fila WHERE usuario_id = ? FOR UPDATE');
        $st->execute([$uid]);
        $eu = $st->fetch();
        if (!$eu) {
            return null;
        }
        // Faixa de pontos: até 15 s só nível parecido; de 15 a 30 s vai abrindo (lib/bot.php).
        $faixa = fila_faixa((int)$eu['espera']);
        // Contas que usaram a mesma conexão (provável mesmo dono) não se enfrentam: config antitrapaca.dias_ligadas.
        $dias = (int)(config('antitrapaca')['dias_ligadas'] ?? 30);
        $ligadas = $dias > 0 ? 'AND NOT EXISTS (SELECT 1 FROM usuario_ips x JOIN usuario_ips y ON y.ip = x.ip AND y.usuario_id = ?
            WHERE x.usuario_id = fila.usuario_id AND x.visto >= CURDATE() - INTERVAL ? DAY AND y.visto >= CURDATE() - INTERVAL ? DAY)' : '';
        // ...nem quem já entrou numa partida por outro caminho (outra aba) enquanto estava na fila.
        $ligadas .= " AND NOT EXISTS (SELECT 1 FROM partidas pa WHERE pa.status IN ('andamento','aguardando') AND (pa.j1 = fila.usuario_id OR pa.j2 = fila.usuario_id))";
        $st = $pdo->prepare("SELECT usuario_id FROM fila WHERE usuario_id <> ? AND tipo = ? AND ABS(pontos - ?) <= ? $ligadas
                             ORDER BY ABS(pontos - ?), entrou_em LIMIT 1 FOR UPDATE");
        $st->execute(array_merge([$uid, $eu['tipo'], $eu['pontos'], $faixa], $dias > 0 ? [$uid, $dias, $dias] : [], [$eu['pontos']]));
        $casual = $eu['tipo'] === 'casual' ? ['casual' => true] : [];
        $outro = $st->fetchColumn();
        if (!$outro) {
            // Ninguém depois de 30 s e jogador até o Ouro: enfrenta o "jogador" automático, com deck da mesma força.
            if (!bot_pode((int)$eu['pontos'], (int)$eu['espera'], (bool)$casual)) {
                return null;
            }
            $pdo->prepare('DELETE FROM fila WHERE usuario_id = ?')->execute([$uid]);
            $meu = deck_para_jogar($uid);
            $deck = bot_deck($meu);
            return partida_criar('online', $uid, null, $meu, $deck, null, $casual + ['bot' => bot_criar((int)$eu['pontos'])] + bot_estrelas($uid, $meu, $deck));
        }
        $outro = (int)$outro;
        $pdo->prepare('DELETE FROM fila WHERE usuario_id IN (?, ?)')->execute([$uid, $outro]);
        // Quem esperava mais é o jogador 1 (só muda quem aparece primeiro; a vez inicial é sorteada).
        return partida_criar('online', $outro, $uid, deck_para_jogar($outro), deck_para_jogar($uid), null, $casual);
    });
}
