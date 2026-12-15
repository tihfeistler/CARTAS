<?php
// Pacotes de cartas: lista e abertura.
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';
require __DIR__ . '/../lib/extras.php';
require_once __DIR__ . '/../lib/visual.php';
require __DIR__ . '/../lib/destaque.php';
require __DIR__ . '/../lib/eventos_tema.php';
require_once __DIR__ . '/../lib/moedas_pagas.php';

function pacotes(): array
{
    $r = [];
    $desc = min(90, evento_bonus('desconto')); // evento de desconto na loja
    $tema = dq_pacote(dq_atual()); // pacote do anime da semana vem primeiro
    $tema['chances'] = json_encode($tema['chances']);
    $evs = array_map(fn($p) => ['chances' => json_encode($p['chances'])] + $p, et_pacotes()); // pacotes dos eventos temáticos
    require_once __DIR__ . '/../lib/config_jogo.php';
    $cj = cj_valores(); // preço e cartas dos pacotes mudados no painel (aba ⚙️ Configurações)
    $loja = array_map(function ($p) use ($cj) {
        $p['preco'] = $cj["pacotes_loja.{$p['id']}.preco"] ?? $p['preco'];
        $p['qtd_cartas'] = $cj["pacotes_loja.{$p['id']}.qtd_cartas"] ?? $p['qtd_cartas'];
        return $p;
    }, db()->query('SELECT * FROM pacotes ORDER BY ordem')->fetchAll());
    foreach (array_merge($evs, [$tema], $loja) as $p) {
        $p['preco_normal'] = (int)$p['preco'];
        $p['preco'] = (int)round($p['preco'] * (100 - $desc) / 100);
        $p['desconto'] = $desc;
        $p['qtd_cartas'] = (int)$p['qtd_cartas'];
        $p['chances'] = json_decode($p['chances'], true);
        unset($p['ordem']);
        $r[$p['id']] = $p;
    }
    return $r;
}

api(function (string $acao, array $in, string $metodo) {
    $uid = usuario_id();
    switch ($acao) {
        case 'pacotes':
            return ['pacotes' => array_values(pacotes()), 'destaque' => dq_atual(), 'eventos_tema' => et_ativos(), 'animes' => array_keys(dq_animes()),
                'eventos_loja' => et_loja_evento($uid)]; // aba Evento: pacotes e visuais dos eventos ativos

        case 'comprar_visual_evento': // arena, verso ou avatar à venda no evento (moedas)
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            et_comprar_visual($uid, (int)($in['evento'] ?? 0), (string)($in['tipo'] ?? ''), (string)($in['id'] ?? ''));
            visual_escolher($uid, (string)$in['tipo'], (string)$in['id']); // já passa a usar
            return ['eventos_loja' => et_loja_evento($uid), 'usuario' => usuario($uid)];

        case 'definir_destaque': // admin troca o anime da semana
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            exigir_admin();
            return ['destaque' => dq_definir((string)($in['anime'] ?? ''))];

        case 'visuais':
            return visual_tudo($uid);

        case 'moedas': // pacotes de moedas em dinheiro; confere e credita os pagamentos que caíram
            return mp_tela($uid) + ['usuario' => usuario($uid)];

        case 'pagar_moedas':
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            return ['compra' => mp_pagar($uid, (string)($in['id'] ?? ''))];

        case 'comprar_visual':
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            visual_comprar($uid, (string)($in['tipo'] ?? ''), (string)($in['id'] ?? ''));
            visual_escolher($uid, (string)$in['tipo'], (string)$in['id']); // já passa a usar
            return visual_tudo($uid) + ['usuario' => usuario($uid)];

        case 'usar_visual':
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            visual_escolher($uid, (string)($in['tipo'] ?? ''), (string)($in['id'] ?? ''));
            return visual_tudo($uid) + ['usuario' => usuario($uid)];

        case 'abrir':
            $pac = pacotes()[(string)($in['pacote'] ?? '')] ?? null;
            if (!$pac) {
                falhar('Pacote não encontrado.');
            }
            $res = transacao(function ($pdo) use ($uid, $pac) {
                $st = $pdo->prepare('SELECT moedas FROM usuarios WHERE id = ? FOR UPDATE');
                $st->execute([$uid]);
                if ((int)$st->fetchColumn() < $pac['preco']) {
                    falhar('Moedas insuficientes para este pacote.');
                }
                $antes = colecao($uid);
                $ids = et_sortear_pacote($pac);
                $pdo->prepare('UPDATE usuarios SET moedas = moedas - ? WHERE id = ?')->execute([$pac['preco'], $uid]);
                $novas = [];
                foreach ($ids as $id) {
                    $novas[] = !isset($antes[$id]);
                    $antes[$id] = ($antes[$id] ?? 0) + 1;
                    dar_carta($uid, $id);
                }
                $pdo->prepare('INSERT INTO aberturas (usuario_id, pacote_id, cartas) VALUES (?, ?, ?)')
                    ->execute([$uid, $pac['id'], json_encode($ids)]);
                missoes_registrar($uid, 'abrir_pacote');
                return ['cartas' => $ids, 'novas' => $novas];
            });
            return $res + ['usuario' => usuario($uid)];
    }
    falhar('Ação desconhecida.', 404);
}, ['pacotes', 'visuais', 'moedas']);
