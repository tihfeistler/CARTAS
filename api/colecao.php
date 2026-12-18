<?php
// Catálogo de cartas, coleção do jogador, deck e venda de repetidas.
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';
require __DIR__ . '/../lib/extras.php';
require_once __DIR__ . '/../lib/decks.php';

api(function (string $acao, array $in, string $metodo) {
    $uid = usuario_id();
    switch ($acao) {
        case 'catalogo':
            $d = regras_dados();
            return ['atributos' => atributos(), 'cartas' => array_values(catalogo()),
                'elementos' => array_values($d['elementos']), 'bonus_elemento' => $d['bonus_elemento'],
                'efeitos' => array_values($d['efeitos']), 'energia' => $d['energia'], 'tamanho_deck' => (int)config('tamanho_deck'), 'deck_max_divinas' => (int)config('deck_max_divinas'),
                'deck_pontos_max' => deck_pontos_max(), 'deck_custo' => (config('deck_pontos') ?? [])['custo'] ?? [],
                'venda_repetida' => config('venda_repetida'), 'sinergia' => config('sinergia'), 'sinergia_grupo' => config('sinergia_grupo'), 'sinergia_teto' => (int)config('sinergia_teto'), 'bonus_estrela' => $d['bonus_estrela'], 'golpe_max' => $d['golpe_max'],
                'custo_estrela' => config('custo_estrela'), 'custo_estrela_2em2' => config('custo_estrela_2em2'), 'fusao_2em2' => config('fusao_2em2'), 'premio_album_por_carta' => (int)config('premio_album_por_carta'), 'premio_album_grupo_por_carta' => (int)config('premio_album_grupo_por_carta'),
                'recompensas' => config('recompensas'), 'seg_por_jogada' => (int)config('seg_por_jogada'), 'max_rodadas' => (int)config('max_rodadas'), 'energia_cada' => (int)config('energia_cada'), 'energia_sequencia' => (int)config('energia_sequencia'),
                'premio_tutorial' => (int)((config('tutorial') ?? [])['premio'] ?? 200)];

        case 'minha':
            return ['colecao' => colecao($uid), 'estrelas' => (object)estrelas($uid), 'deck' => deck($uid)];

        case 'evoluir': // gasta repetidas para subir uma estrela
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            $n = evoluir_carta($uid, (string)($in['id'] ?? ''));
            missoes_registrar($uid, 'evoluir');
            return ['estrelas' => $n, 'colecao' => colecao($uid), 'todas_estrelas' => (object)estrelas($uid)];

        case 'albuns':
            return ['albuns' => albuns($uid)];

        case 'resgatar_album':
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            $m = album_resgatar($uid, (string)($in['anime'] ?? ''));
            missoes_registrar($uid, 'album');
            return ['moedas' => $m, 'usuario' => usuario($uid)];

        case 'salvar_deck': // cartas (e nome) de um espaço; sem slot = o deck ativo
            [, $ativo] = dk_info($uid);
            $ids = array_values(array_map('strval', (array)($in['cartas'] ?? [])));
            dk_salvar($uid, (int)($in['slot'] ?? $ativo), $ids, isset($in['nome']) ? (string)$in['nome'] : null);
            missoes_registrar($uid, 'deck'); // Passe de Iniciante: montar/editar um deck
            return ['deck' => $ids] + dk_resposta($uid);

        case 'decks': // todos os espaços de deck
            return dk_resposta($uid);

        case 'renomear_deck':
            dk_renomear($uid, (int)($in['slot'] ?? 0), (string)($in['nome'] ?? ''));
            return dk_resposta($uid);

        case 'visual_deck': // verso e arena próprios do deck ('' = o da Loja)
            dk_visual($uid, (int)($in['slot'] ?? 0), array_intersect_key($in, ['verso' => 1, 'arena' => 1]));
            return dk_resposta($uid);

        case 'ativar_deck': // qual deck vai para as partidas
            dk_ativar($uid, (int)($in['slot'] ?? 0));
            return dk_resposta($uid);

        case 'comprar_espaco':
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            $preco = dk_comprar_espaco($uid);
            return ['pago' => $preco, 'usuario' => usuario($uid)] + dk_resposta($uid);

        case 'deck_automatico':
            $ids = deck_automatico(colecao($uid));
            return ['deck' => $ids];

        case 'vender_repetidas':
            // Vende as cópias extras (deixa sempre 1 de cada carta). 'raridades' (lista) limita a venda a essas raridades.
            $rar = isset($in['raridades']) ? array_values(array_map('strval', (array)$in['raridades'])) : null;
            $r = vender_repetidas($uid, $rar);
            return $r + ['usuario' => usuario($uid), 'colecao' => colecao($uid), 'estrelas' => (object)estrelas($uid)];

        case 'vender_carta': // vende algumas cópias repetidas de uma carta só
            $r = vender_repetidas($uid, null, (string)($in['id'] ?? ''), (int)($in['qtd'] ?? 1));
            return $r + ['usuario' => usuario($uid), 'colecao' => colecao($uid), 'estrelas' => (object)estrelas($uid)];

        case 'fundir_tudo': // funde tudo o que dá (uma carta com 'id', ou todas das 'raridades' escolhidas)
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            $rar = isset($in['raridades']) ? array_values(array_map('strval', (array)$in['raridades'])) : null;
            $f = fundir_tudo($uid, (string)($in['id'] ?? ''), $rar);
            if ($f['fusoes']) {
                missoes_registrar($uid, 'evoluir', $f['fusoes']);
            }
            return $f + ['colecao' => colecao($uid), 'estrelas' => (object)estrelas($uid)];
    }
    falhar('Ação desconhecida.', 404);
}, ['catalogo', 'minha', 'albuns', 'decks', 'deck_automatico']);
