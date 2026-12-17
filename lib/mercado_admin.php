<?php
// Painel do admin, aba Mercado: resumo, anúncios abertos (cancelar com motivo: a carta volta ao vendedor),
// últimas vendas com sinais de suspeita (preço no teto ou no piso da faixa, mesma dupla repetindo) e trocas.
declare(strict_types=1);

require_once __DIR__ . '/mercado.php';

function ma_tela(string $q): array
{
    $cfg = mc_cfg();
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $busca = fn(string $quem) => $q === '' ? '' : ' AND (m.carta_id IN (SELECT id FROM cartas WHERE nome LIKE ' . db()->quote($like) . ' OR versao LIKE ' . db()->quote($like) . ')'
        . ' OR ' . $quem . ')';
    $abertos = db()->query("SELECT m.id, m.carta_id, m.preco, m.criado_em, v.id AS vid, v.nome AS vendedor FROM mercado m JOIN usuarios v ON v.id = m.vendedor_id
        WHERE m.status = 'aberto'" . $busca('v.nome LIKE ' . db()->quote($like)) . ' ORDER BY m.id DESC LIMIT 200')->fetchAll();
    $vendas = db()->query("SELECT m.id, m.carta_id, m.preco, m.fechado_em, v.id AS vid, v.nome AS vendedor, c.id AS cid, c.nome AS comprador FROM mercado m
        JOIN usuarios v ON v.id = m.vendedor_id LEFT JOIN usuarios c ON c.id = m.comprador_id
        WHERE m.status = 'vendido'" . $busca('v.nome LIKE ' . db()->quote($like) . ' OR c.nome LIKE ' . db()->quote($like)) . ' ORDER BY m.fechado_em DESC LIMIT 100')->fetchAll();
    // mesma dupla (vendedor -> comprador) nos últimos 7 dias
    $duplas = [];
    foreach (db()->query("SELECT vendedor_id, comprador_id, COUNT(*) n FROM mercado WHERE status = 'vendido' AND fechado_em > NOW() - INTERVAL 7 DAY GROUP BY vendedor_id, comprador_id HAVING n >= 3") as $d) {
        $duplas[$d['vendedor_id'] . '-' . $d['comprador_id']] = (int)$d['n'];
    }
    $vendas = array_map(function ($v) use ($duplas) {
        $f = mc_faixa($v['carta_id']);
        $alertas = [];
        if ((int)$v['preco'] >= $f['max']) {
            $alertas[] = 'preço no teto';
        }
        if ((int)$v['preco'] <= $f['min'] && in_array(catalogo_partida()[$v['carta_id']]['raridade'] ?? '', ['lendaria', 'mitica', 'divina'], true)) {
            $alertas[] = 'rara barata';
        }
        if ($n = $duplas[$v['vid'] . '-' . $v['cid']] ?? 0) {
            $alertas[] = "mesma dupla {$n}× em 7 dias";
        }
        return ['id' => (int)$v['id'], 'carta' => $v['carta_id'], 'nome' => mc_nome_carta($v['carta_id']), 'preco' => (int)$v['preco'], 'quando' => $v['fechado_em'],
            'vendedor' => $v['vendedor'], 'vid' => (int)$v['vid'], 'comprador' => $v['comprador'], 'cid' => (int)$v['cid'], 'faixa' => $f, 'alertas' => $alertas];
    }, $vendas);
    $trocas = db()->query("SELECT t.id, t.carta_dou, t.carta_quero, t.moedas, t.status, t.criado_em, t.fechado_em, a.nome AS de, b.nome AS para FROM trocas t
        JOIN usuarios a ON a.id = t.de_id JOIN usuarios b ON b.id = t.para_id ORDER BY t.status = 'pendente' DESC, t.id DESC LIMIT 60")->fetchAll();
    $n = fn($sql) => (int)db()->query($sql)->fetchColumn();
    $vol = $n("SELECT COALESCE(SUM(preco), 0) FROM mercado WHERE status = 'vendido' AND fechado_em > NOW() - INTERVAL 7 DAY");
    return ['config' => $cfg,
        'resumo' => ['abertos' => $n("SELECT COUNT(*) FROM mercado WHERE status = 'aberto'"), 'vendas_7d' => $n("SELECT COUNT(*) FROM mercado WHERE status = 'vendido' AND fechado_em > NOW() - INTERVAL 7 DAY"),
            'moedas_7d' => $vol, 'taxa_7d' => (int)floor($vol * (int)$cfg['taxa'] / 100), 'trocas_pendentes' => $n("SELECT COUNT(*) FROM trocas WHERE status = 'pendente'"),
            'trocas_7d' => $n("SELECT COUNT(*) FROM trocas WHERE status = 'aceita' AND fechado_em > NOW() - INTERVAL 7 DAY")],
        'abertos' => array_map(fn($a) => ['id' => (int)$a['id'], 'carta' => $a['carta_id'], 'nome' => mc_nome_carta($a['carta_id']), 'preco' => (int)$a['preco'],
            'desde' => $a['criado_em'], 'vendedor' => $a['vendedor'], 'vid' => (int)$a['vid'], 'faixa' => mc_faixa($a['carta_id'])], $abertos),
        'vendas' => $vendas,
        'trocas' => array_map(fn($t) => array_merge($t, ['nome_dou' => mc_nome_carta($t['carta_dou']), 'nome_quero' => mc_nome_carta($t['carta_quero']), 'id' => (int)$t['id'], 'moedas' => (int)$t['moedas']]), $trocas)];
}

/** Cancela um anúncio aberto (a carta volta ao vendedor) e avisa com o motivo. */
function ma_cancelar_anuncio(int $id, string $motivo): void
{
    $st = db()->prepare("SELECT vendedor_id, carta_id FROM mercado WHERE id = ? AND status = 'aberto'");
    $st->execute([$id]);
    $a = $st->fetch();
    if (!$a) {
        falhar('Anúncio não está mais aberto.');
    }
    mc_cancelar((int)$a['vendedor_id'], $id);
    presente_enviar((int)$a['vendedor_id'], null, 0, 0, mb_substr('O administrador cancelou seu anúncio de ' . mc_nome_carta($a['carta_id'])
        . ' no Mercado e a carta voltou para a coleção.' . (trim($motivo) !== '' ? ' Motivo: ' . trim($motivo) : ''), 0, 255));
}

/** Cancela uma troca pendente (carta e moedas voltam para quem propôs) e avisa os dois. */
function ma_cancelar_troca(int $id, string $motivo): void
{
    $st = db()->prepare("SELECT de_id, para_id FROM trocas WHERE id = ? AND status = 'pendente'");
    $st->execute([$id]);
    $t = $st->fetch();
    if (!$t) {
        falhar('A troca não está mais pendente.');
    }
    troca_resolver((int)$t['de_id'], $id, 'cancelar');
    $msg = 'O administrador cancelou uma proposta de troca' . (trim($motivo) !== '' ? '. Motivo: ' . trim($motivo) : '') . '.';
    presente_enviar((int)$t['de_id'], null, 0, 0, mb_substr($msg . ' Sua carta e moedas voltaram.', 0, 255));
    presente_enviar((int)$t['para_id'], null, 0, 0, mb_substr($msg, 0, 255));
}
