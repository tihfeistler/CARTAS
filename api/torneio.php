<?php
// Torneio de fim de semana: tela, inscrição, jogar a partida da chave e (admin) adiantar a fase.
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/torneio.php';

api(function (string $acao, array $in, string $metodo) {
    $uid = usuario_id();
    if ($acao !== 'tela' && $metodo !== 'POST') {
        falhar('Use POST.', 405);
    }
    switch ($acao) {
        case 'tela':
            return tn_tela($uid);
        case 'inscrever':
            tn_inscrever($uid);
            return tn_tela($uid) + ['usuario' => usuario($uid)];
        case 'sair':
            tn_sair($uid);
            return tn_tela($uid) + ['usuario' => usuario($uid)];
        case 'jogar': // contra pessoa: chamar de novo a cada poucos segundos enquanto espera o rival ficar pronto
            return tn_jogar($uid);
        case 'adiantar': // admin: fecha as inscrições ou encerra a fase atual agora (para testar sem esperar o fim de semana)
            if (!usuario($uid)['admin']) {
                falhar('Só o administrador.', 403);
            }
            $t = tn_atual();
            tn_avancar($t['id'], true);
            return tn_tela($uid);
    }
    falhar('Ação desconhecida.', 404);
});
