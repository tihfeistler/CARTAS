<?php
// Torneios de sábado e domingo: tela, inscrição, jogar a partida da chave e (admin) adiantar a fase.
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/torneio.php';

api(function (string $acao, array $in, string $metodo) {
    $uid = usuario_id();
    $qual = (string)($in['dia'] ?? $_GET['dia'] ?? ''); // 'sab' ou 'dom' (vazio = o atual)
    if ($acao !== 'tela' && $metodo !== 'POST') {
        falhar('Use POST.', 405);
    }
    switch ($acao) {
        case 'tela':
            return tn_tela($uid, $qual);
        case 'inscrever':
            tn_inscrever($uid, $qual);
            return tn_tela($uid, $qual ?: tn_qual_auto()) + ['usuario' => usuario($uid)];
        case 'sair':
            tn_sair($uid, $qual);
            return tn_tela($uid, $qual ?: tn_qual_auto()) + ['usuario' => usuario($uid)];
        case 'jogar': // contra pessoa: chamar de novo a cada poucos segundos enquanto espera o rival ficar pronto
            return tn_jogar($uid, $qual);
        case 'adiantar': // admin: fecha as inscrições ou encerra a fase atual agora (para testar sem esperar o fim de semana)
            if (!usuario($uid)['admin']) {
                falhar('Só o administrador.', 403);
            }
            $t = tn_atual($qual);
            tn_avancar($t['id'], true);
            return tn_tela($uid, $t['qual']); // o mesmo torneio, mesmo que o "atual" tenha virado o outro dia
    }
    falhar('Ação desconhecida.', 404);
}, ['tela']);
