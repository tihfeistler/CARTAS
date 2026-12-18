<?php
// Carta desativada no painel ("retirada do jogo"): os decks que tinham a carta trocam por outra da coleção do dono
// (a mais forte que cabe, respeitando o limite de Mestre e Divina), os anúncios do Mercado e as trocas pendentes com
// ela são cancelados (a carta volta) e cada jogador afetado recebe um aviso. Partidas em andamento terminam normalmente
// (lib/partida.php usa catalogo_partida(), que ainda conhece a carta).
declare(strict_types=1);

require_once __DIR__ . '/cartas.php';
require_once __DIR__ . '/extras.php';
require_once __DIR__ . '/mercado.php';

/** Quantos decks, jogadores, anúncios e trocas usam a carta (para o aviso antes de desativar). */
function cr_uso(string $id): array
{
    $j = json_encode($id);
    $q = fn($sql) => (int)db()->query($sql)->fetchColumn();
    return ['decks' => $q('SELECT COUNT(*) FROM decks_salvos WHERE JSON_CONTAINS(cartas, ' . db()->quote($j) . ')'),
        'donos' => $q('SELECT COUNT(*) FROM colecao WHERE quantidade > 0 AND carta_id = ' . db()->quote($id)),
        'anuncios' => $q("SELECT COUNT(*) FROM mercado WHERE status = 'aberto' AND carta_id = " . db()->quote($id)),
        'trocas' => $q("SELECT COUNT(*) FROM trocas WHERE status = 'pendente' AND (carta_dou = " . db()->quote($id) . ' OR carta_quero = ' . db()->quote($id) . ')')];
}

/** Melhor carta da coleção para entrar no lugar (null = nenhuma cabe). */
function cr_substituta(array $deck, array $colecao): ?string
{
    $cat = catalogo();
    $mestres = count(array_filter($deck, fn($x) => !empty($cat[$x]['mestra'])));
    $divinas = count(array_filter($deck, fn($x) => ($cat[$x]['raridade'] ?? '') === 'divina'));
    $teto = deck_pontos_max();
    $pts = deck_pontos($deck);
    $melhor = null;
    $forca = -1.0;
    foreach ($colecao as $id => $q) {
        $c = $cat[$id] ?? null;
        if ($q < 1 || !$c || in_array($id, $deck, true)) {
            continue;
        }
        if (($c['mestra'] && $mestres >= (int)config('max_mestras_deck')) || ($c['raridade'] === 'divina' && $divinas >= (int)(config('deck_max_divinas') ?? 1))) {
            continue;
        }
        if ($teto > 0 && $pts + carta_custo($c) > $teto) {
            continue; // a substituta precisa caber nos pontos do deck
        }
        $p = poder_carta($c);
        if ($p > $forca) {
            $forca = $p;
            $melhor = $id;
        }
    }
    return $melhor;
}

/** Depois de desativar: conserta decks, cancela Mercado/trocas e avisa. Devolve o resumo. */
function cr_retirar(string $id): array
{
    $st = db()->prepare('SELECT nome, versao FROM cartas WHERE id = ?');
    $st->execute([$id]);
    $c = $st->fetch();
    if (!$c) {
        return [];
    }
    $nome = $c['nome'] . ($c['versao'] ? " ({$c['versao']})" : '');
    $res = ['decks' => 0, 'sem_troca' => 0, 'anuncios' => 0, 'trocas' => 0, 'avisados' => 0];
    $avisos = [];
    $st = db()->prepare('SELECT usuario_id, slot, nome, cartas FROM decks_salvos WHERE JSON_CONTAINS(cartas, ?)');
    $st->execute([json_encode($id)]);
    foreach ($st->fetchAll() as $d) {
        $uid = (int)$d['usuario_id'];
        $deck = array_values(array_filter(json_decode((string)$d['cartas'], true) ?: [], fn($x) => $x !== $id));
        $sub = cr_substituta($deck, colecao($uid));
        if ($sub) {
            $deck[] = $sub;
            $avisos[$uid][] = "no deck \"{$d['nome']}\" entrou " . mc_nome_carta($sub);
            $res['decks']++;
        } else {
            $avisos[$uid][] = "o deck \"{$d['nome']}\" ficou com uma vaga: complete em Meu deck";
            $res['sem_troca']++;
        }
        db()->prepare('UPDATE decks_salvos SET cartas = ? WHERE usuario_id = ? AND slot = ?')->execute([json_encode($deck), $uid, $d['slot']]);
    }
    // deck ativo (cópia do slot escolhido)
    $st = db()->prepare('SELECT usuario_id, cartas FROM decks WHERE JSON_CONTAINS(cartas, ?)');
    $st->execute([json_encode($id)]);
    foreach ($st->fetchAll() as $d) {
        $uid = (int)$d['usuario_id'];
        $deck = array_values(array_filter(json_decode((string)$d['cartas'], true) ?: [], fn($x) => $x !== $id));
        if ($sub = cr_substituta($deck, colecao($uid))) {
            $deck[] = $sub;
        }
        db()->prepare('UPDATE decks SET cartas = ? WHERE usuario_id = ?')->execute([json_encode($deck), $uid]);
    }
    $st = db()->prepare("SELECT id, vendedor_id FROM mercado WHERE status = 'aberto' AND carta_id = ?");
    $st->execute([$id]);
    foreach ($st->fetchAll() as $a) {
        mc_cancelar((int)$a['vendedor_id'], (int)$a['id']);
        $avisos[(int)$a['vendedor_id']][] = 'seu anúncio no Mercado foi cancelado e a carta voltou para a coleção';
        $res['anuncios']++;
    }
    $st = db()->prepare("SELECT id, de_id, para_id FROM trocas WHERE status = 'pendente' AND (carta_dou = ? OR carta_quero = ?)");
    $st->execute([$id, $id]);
    foreach ($st->fetchAll() as $t) {
        troca_resolver((int)$t['de_id'], (int)$t['id'], 'cancelar');
        $avisos[(int)$t['de_id']][] = 'sua proposta de troca foi cancelada (a carta e as moedas voltaram)';
        $avisos[(int)$t['para_id']][] = 'uma proposta de troca para você foi cancelada';
        $res['trocas']++;
    }
    foreach ($avisos as $uid => $lista) {
        presente_enviar($uid, null, 0, 0, mb_substr("A carta $nome saiu do jogo: " . implode('; ', array_unique($lista)) . '.', 0, 255));
    }
    $res['avisados'] = count($avisos);
    return $res;
}
