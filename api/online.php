<?php
// Multiplayer: fila por pontos (partida valendo prêmio) e salas com código (entre amigos).
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/partida.php';

const FILA_TIMEOUT = 12; // segundos sem sinal para sair da fila

api(function (string $acao, array $in, string $metodo) {
    $uid = usuario_id();
    switch ($acao) {
        case 'entrar_fila':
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
            if (partida_em_andamento($uid)) {
                falhar('Você já tem uma partida em andamento.', 409);
            }
            deck_para_jogar($uid);
            do {
                $codigo = '';
                for ($i = 0; $i < 6; $i++) {
                    $codigo .= 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'[random_int(0, 31)];
                }
                $st = db()->prepare('SELECT 1 FROM partidas WHERE codigo_sala = ?');
                $st->execute([$codigo]);
            } while ($st->fetchColumn());
            db()->prepare("INSERT INTO partidas (modo, j1, codigo_sala, status) VALUES ('sala', ?, ?, 'aguardando')")
                ->execute([$uid, $codigo]);
            return ['partida' => partida_visao(partida_carregar((int)db()->lastInsertId()), $uid)];

        case 'entrar_sala':
            $codigo = strtoupper(trim((string)($in['codigo'] ?? '')));
            if (partida_em_andamento($uid)) {
                falhar('Você já tem uma partida em andamento.', 409);
            }
            $meu = deck_para_jogar($uid);
            $id = transacao(function ($pdo) use ($codigo, $uid, $meu) {
                $st = $pdo->prepare("SELECT id, j1 FROM partidas WHERE codigo_sala = ? AND status = 'aguardando' FOR UPDATE");
                $st->execute([$codigo]);
                $s = $st->fetch();
                if (!$s) {
                    falhar('Sala não encontrada ou já começou.');
                }
                if ((int)$s['j1'] === $uid) {
                    falhar('Esta sala é sua. Passe o código para um amigo.');
                }
                $dono = deck_para_jogar((int)$s['j1']);
                $pdo->prepare("UPDATE partidas SET j2 = ?, status = 'andamento', estado = ? WHERE id = ?")
                    ->execute([$uid, json_encode(partida_estado_inicial('sala', $dono, $meu, (int)$s['j1'], $uid)), $s['id']]);
                return (int)$s['id'];
            });
            return ['partida' => partida_atualizar($id, $uid)];
    }
    falhar('Ação desconhecida.', 404);
});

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
        $st = $pdo->prepare('SELECT usuario_id FROM fila WHERE usuario_id <> ? AND tipo = ? AND ABS(pontos - ?) <= ?
                             ORDER BY ABS(pontos - ?), entrou_em LIMIT 1 FOR UPDATE');
        $st->execute([$uid, $eu['tipo'], $eu['pontos'], $faixa, $eu['pontos']]);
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
