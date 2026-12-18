<?php
// Partida: contra o computador, estado (polling), jogar e desistir.
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/partida.php';

api(function (string $acao, array $in, string $metodo) {
    $uid = usuario_id();
    $id = (int)($in['id'] ?? $_GET['id'] ?? 0);
    if (str_starts_with($acao, 'nova_')) {
        partida_trava_nova($uid); // dois cliques (ou duas abas) ao mesmo tempo não abrem duas partidas
    }
    switch ($acao) {
        case 'nova_ia':
            $nivel = (string)($in['nivel'] ?? 'normal');
            if (!in_array($nivel, ['facil', 'normal', 'dificil'], true)) {
                falhar('Nível inválido.');
            }
            if ($atual = partida_em_andamento($uid)) {
                falhar('Termine ou desista da partida em andamento primeiro.', 409);
            }
            $meu = deck_para_jogar($uid);
            $id = partida_criar('ia', $uid, null, $meu, deck_ia($nivel), $nivel);
            return ['partida' => partida_atualizar($id, $uid)];

        case 'nova_treino': // Treino: um deck seu contra o deck temático de um anime, sem nada em jogo
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            $nivel = (string)($in['nivel'] ?? 'normal');
            if (!in_array($nivel, ['facil', 'normal', 'dificil'], true)) {
                falhar('Nível inválido.');
            }
            if (partida_em_andamento($uid)) {
                falhar('Termine ou desista da partida em andamento primeiro.', 409);
            }
            [, $ativo] = dk_info($uid);
            $meu = dk_cartas_para_jogar($uid, (int)($in['slot'] ?? $ativo));
            $anime = (string)($in['anime'] ?? '');
            $id = partida_criar('ia', $uid, null, $meu, treino_deck($anime), $nivel, ['treino' => ['anime' => $anime]]);
            return ['partida' => partida_atualizar($id, $uid)];

        case 'historia': // tela do modo história
            return hist_tela($uid);

        case 'nova_historia':
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            if (partida_em_andamento($uid)) {
                falhar('Termine ou desista da partida em andamento primeiro.', 409);
            }
            $slot = (int)($in['slot'] ?? 0); // fase com regra de deck: o jogador escolhe um deck que cumpra
            $meu = $slot > 0 ? dk_cartas_para_jogar($uid, $slot) : deck_para_jogar($uid);
            $h = hist_preparar($uid, (string)($in['anime'] ?? ''), (int)($in['fase'] ?? 0), $meu);
            $id = partida_criar('ia', $uid, null, $meu, $h['deck'], $h['nivel'], ['historia' => $h['historia']] + (isset($h['energia']) ? ['energia' => $h['energia']] : []));
            return ['partida' => partida_atualizar($id, $uid)];

        case 'nova_chefe': // chefe de um evento (crossover): regras próprias e deck que cumpra a regra de entrada
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            if (partida_em_andamento($uid)) {
                falhar('Termine ou desista da partida em andamento primeiro.', 409);
            }
            [$meu, $dele, $nivel, $extra] = cx_preparar($uid, (int)($in['chefe'] ?? 0), (int)($in['slot'] ?? 0));
            $id = partida_criar('ia', $uid, null, $meu, $dele, $nivel, $extra);
            return ['partida' => partida_atualizar($id, $uid)];

        case 'nova_tutorial': // partida guiada (não precisa de deck pronto)
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            if (partida_em_andamento($uid)) {
                falhar('Termine ou desista da partida em andamento primeiro.', 409);
            }
            [$eu, $ele] = tut_decks();
            $id = partida_criar('ia', $uid, null, $eu, $ele, 'facil');
            transacao(function () use ($id) {
                $p = partida_carregar($id, true);
                $p['estado'] = tut_ajustar($p['estado']);
                partida_salvar($p);
            });
            return ['partida' => partida_atualizar($id, $uid)];

        case 'estado':
            return ['partida' => partida_atualizar($id, $uid)];

        case 'replay': // rever uma partida que acabou (as suas, ou as ranqueadas do topo)
            require_once __DIR__ . '/../lib/replay.php';
            return ['replay' => rp_replay($id, $uid)];

        case 'replays_topo': // partidas ranqueadas recentes do Grão-Mestre e dos primeiros do ranking
            require_once __DIR__ . '/../lib/replay.php';
            return rp_lista_topo();

        case 'jogar':
            $atrib = (string)($in['atributo'] ?? '');
            $usar = !empty($in['habilidade']);
            return ['partida' => partida_atualizar($id, $uid, function (array &$p, int $lado) use ($atrib, $usar) {
                if ($p['status'] !== 'andamento') {
                    falhar('A partida não está em andamento.');
                }
                partida_jogar($p, $lado, $atrib, false, $usar);
            })];

        case 'parimpar': // quem começa: par ou ímpar
            $escolha = isset($in['escolha']) ? (string)$in['escolha'] : null;
            $num = (int)($in['numero'] ?? -1);
            return ['partida' => partida_atualizar($id, $uid, function (array &$p, int $lado) use ($escolha, $num) {
                if ($p['status'] !== 'andamento') {
                    falhar('A partida não está em andamento.');
                }
                partida_parimpar($p, $lado, $escolha, $num);
            })];

        case 'trunfo': // Mestre: declara Mestre sem escolher atributo
            return ['partida' => partida_atualizar($id, $uid, function (array &$p, int $lado) {
                if ($p['status'] !== 'andamento') {
                    falhar('A partida não está em andamento.');
                }
                partida_trunfo($p, $lado);
            })];

        case 'habilidade':
            return ['partida' => partida_atualizar($id, $uid, function (array &$p, int $lado) {
                if ($p['status'] !== 'andamento') {
                    falhar('A partida não está em andamento.');
                }
                partida_usar_antes($p, $lado);
            })];

        case 'desistir':
            return ['partida' => partida_atualizar($id, $uid, function (array &$p, int $lado) {
                if ($p['status'] === 'aguardando') {
                    $p['status'] = 'fim';
                    $p['estado'] = ['fim' => ['vencedor' => 0, 'motivo' => 'cancelada']] + ($p['estado'] ?? []);
                    $p['recompensa_paga'] = 1;
                    return;
                }
                $p['estado'] = regras_desistir($p['estado'], $lado);
            })];
    }
    falhar('Ação desconhecida.', 404);
}, ['estado', 'historia', 'replay', 'replays_topo']);

/** Deck do computador: sorteado do catálogo, mais forte conforme o nível. */
function deck_ia(string $nivel): array
{
    $todas = array_values(array_filter(catalogo_sorteio(), fn($c) => !$c['mestra']));
    usort($todas, fn($a, $b) => poder_carta($a) <=> poder_carta($b));
    $n = count($todas);
    // fácil: metade mais fraca; normal: todas (Mestre às vezes); difícil: metade mais forte + uma carta Mestre.
    $faixa = match ($nivel) {
        'facil' => array_slice($todas, 0, max(12, intdiv($n, 2))),
        'dificil' => array_slice($todas, -max(12, intdiv($n, 2))),
        default => $todas,
    };
    shuffle($faixa);
    $deck = array_map(fn($c) => $c['id'], array_slice($faixa, 0, (int)config('tamanho_deck')));
    if ($nivel === 'dificil' || ($nivel === 'normal' && random_int(0, 1) === 1)) {
        $mestras = array_values(array_filter(catalogo_sorteio(), fn($c) => $c['mestra']));
        if ($mestras) {
            $deck[0] = $mestras[array_rand($mestras)]['id'];
        }
    }
    return $deck;
}
