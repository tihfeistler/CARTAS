<?php
// Simulador de equilíbrio: o computador joga contra o computador, sem tela e sem banco de partidas,
// e as rodadas entram nas Estatísticas como modo "simulacao" (fora de "Tudo que vale").
// Serve para testar cartas, golpes e bônus antes de ter muitos jogadores, e para conferir um ajuste.
declare(strict_types=1);

require_once __DIR__ . '/cartas.php';
require_once __DIR__ . '/ia.php';
require_once __DIR__ . '/estatisticas.php';

/** Percentil com memória (a simulação pergunta o mesmo valor muitas vezes). */
function sim_percentil(): callable
{
    static $f = null;
    if ($f === null) {
        $memo = [];
        $f = function (string $a, float $v) use (&$memo): float {
            return $memo[$a . '|' . $v] ??= percentil($a, $v);
        };
    }
    return $f;
}

/**
 * Monta um deck válido (no máximo 1 Mestre e 1 Divina). $tipo: 'tema' (12 do mesmo anime), 'meio' (6 de um anime
 * e 6 livres) ou 'livre'. $anime força o anime do tema; $carta entra sempre no deck.
 */
function sim_deck(string $tipo, ?string $anime = null, ?string $carta = null): array
{
    $cat = catalogo();
    $tam = (int)(config('tamanho_deck') ?? 12);
    $maxM = (int)(config('max_mestras_deck') ?? 1);
    $maxD = (int)(config('deck_max_divinas') ?? 1);
    static $porAnime = null;
    if ($porAnime === null) {
        $porAnime = [];
        foreach ($cat as $id => $c) {
            $porAnime[$c['titulo']][] = $id;
        }
    }
    $deck = [];
    $m = $dv = $pts = 0;
    // pontos do deck: guarda 1 ponto por vaga que falta (a carta mais barata custa 1)
    $teto = deck_pontos_max() ?: PHP_INT_MAX;
    $pode = function (string $id) use (&$deck, &$m, &$dv, &$pts, $cat, $maxM, $maxD, $teto, $tam): bool {
        $c = $cat[$id];
        if (in_array($id, $deck, true) || ($c['mestra'] && $m >= $maxM) || ($c['raridade'] === 'divina' && $dv >= $maxD)
            || $pts + carta_custo($c) + ($tam - count($deck) - 1) > $teto) {
            return false;
        }
        return true;
    };
    $por = function (string $id) use (&$deck, &$m, &$dv, &$pts, $cat): void {
        $deck[] = $id;
        $m += $cat[$id]['mestra'] ? 1 : 0;
        $dv += $cat[$id]['raridade'] === 'divina' ? 1 : 0;
        $pts += carta_custo($cat[$id]);
    };
    if ($carta !== null && isset($cat[$carta])) {
        $por($carta);
    }
    if ($tipo !== 'livre') {
        if ($anime === null || empty($porAnime[$anime])) {
            $ok = array_keys(array_filter($porAnime, fn($l) => count($l) >= ($tipo === 'tema' ? $tam : 6)));
            $anime = $ok ? $ok[array_rand($ok)] : array_rand($porAnime);
        }
        $lista = $porAnime[$anime];
        shuffle($lista);
        $quer = $tipo === 'tema' ? $tam : (int)($tam / 2);
        foreach ($lista as $id) {
            if (count($deck) >= $quer) {
                break;
            }
            if ($pode($id)) {
                $por($id);
            }
        }
    }
    $ids = array_keys($cat);
    for ($i = 0; count($deck) < $tam && $i < 5000; $i++) {
        $id = $ids[random_int(0, count($ids) - 1)];
        if ($pode($id)) {
            $por($id);
        }
    }
    return $deck;
}

/** Uma partida inteira entre dois computadores. Devolve o estado final (com log e decks). */
function sim_partida(array $deck1, array $deck2, string $nivel = 'dificil', bool $estrelas = false): array
{
    $cat = catalogo();
    $d = regras_dados();
    $atrs = atributos();
    $pc = sim_percentil();
    $e = regras_nova($deck1, $deck2, (int)config('max_rodadas'), 0, 0, $d);
    foreach (['1' => $deck1, '2' => $deck2] as $l => $deck) {
        $e['sinergia'][$l] = regras_sinergia($deck, $cat, config('sinergia') ?? []);
        $e['sinergia_grupos'][$l] = regras_sinergia_grupos($deck, $cat, config('sinergia_grupo') ?? []);
        // estrelas sorteadas (nível 1 = sem estrela até 6 = 5★), para medir o peso da fusão
        $e['estrelas'][$l] = $estrelas ? array_filter(array_combine($deck, array_map(fn() => random_int(1, 6), $deck)), fn($n) => $n > 1) : [];
    }
    $e['decks'] = ['1' => array_values($deck1), '2' => array_values($deck2)];
    $e['simulacao'] = true;
    for ($guarda = 0; !$e['fim'] && $guarda < 400; $guarda++) {
        $lado = (int)$e['vez'];
        $l = (string)$lado;
        $o = (string)(3 - $lado);
        $h = regras_habilidade_disponivel($e, $lado, $cat, $d);
        if ($h && $h['quando'] === 'antes' && ia_quer_antes($h, $cat[$e['montes'][$l][0]], $atrs, $nivel, $pc)
            && !($h['efeito'] === 'trocar' && count($e['montes'][$l]) < 2)) {
            $e = regras_usar_antes($e, $lado, $cat, $d);
        }
        $minha = $cat[$e['montes'][$l][0]];
        $outra = $cat[$e['montes'][$o][0]];
        $dele = $e['espiada'] === $lado || ($minha['mestra'] && $outra['mestra']) ? $outra : null;
        $extras = fn(string $a) => ['1' => regras_extras($e, 1, $e['montes']['1'][0], $cat, $a, $lado, $d),
            '2' => regras_extras($e, 2, $e['montes']['2'][0], $cat, $a, $lado, $d)];
        [$atrib, $usar] = ia_decidir($minha, $dele, regras_habilidade_disponivel($e, $lado, $cat, $d), $atrs, $nivel, $pc, $d, $extras, $lado);
        $e = regras_jogar($e, $lado, $atrib, $cat, $atrs, 0, $d, $usar);
    }
    if (!$e['fim']) {
        $e['fim'] = ['vencedor' => 0, 'motivo' => 'rodadas'];
    }
    return $e;
}

/** Quantas partidas simuladas estão guardadas. */
function sim_total(): int
{
    return (int)db()->query("SELECT COUNT(*) FROM stat_partidas WHERE modo = 'simulacao'")->fetchColumn();
}

/**
 * Roda até $n partidas (ou até $maxSeg segundos) e grava nas Estatísticas.
 * $op: decks ('misto' | 'tema' | 'meio' | 'livre'), nivel ('normal' | 'dificil'), estrelas (bool), carta (id), anime.
 * Com carta ou anime, o lado 1 sempre leva a carta (ou um deck do anime) e o lado 2 é um deck qualquer.
 */
function sim_rodar(int $n, array $op, float $maxSeg = 8.0): array
{
    $max = (int)(config('balanceamento')['simulacao_max'] ?? 20000);
    $total = sim_total();
    if ($total >= $max) {
        falhar("Já há $total partidas simuladas (limite $max). Apague as simulações antigas para rodar mais.");
    }
    $n = max(1, min($n, $max - $total, 1000));
    $cat = catalogo();
    $carta = isset($op['carta']) && isset($cat[(string)$op['carta']]) ? (string)$op['carta'] : null;
    $anime = trim((string)($op['anime'] ?? '')) ?: null;
    $nivel = in_array($op['nivel'] ?? '', ['facil', 'normal', 'dificil'], true) ? $op['nivel'] : 'dificil';
    $tipos = ['misto' => ['tema', 'meio', 'livre'], 'tema' => ['tema'], 'meio' => ['meio'], 'livre' => ['livre']][$op['decks'] ?? 'misto'] ?? ['tema', 'meio', 'livre'];
    $id = (int)db()->query('SELECT LEAST(0, COALESCE(MIN(partida_id), 0)) FROM stat_partidas')->fetchColumn();
    $t0 = microtime(true);
    $feitas = 0;
    $vit = [0, 0, 0];
    db()->beginTransaction();
    try {
        while ($feitas < $n && microtime(true) - $t0 < $maxSeg) {
            $t1 = $anime !== null ? 'tema' : $tipos[array_rand($tipos)];
            $d1 = sim_deck($t1, $anime, $carta);
            $d2 = sim_deck($tipos[array_rand($tipos)]);
            $e = sim_partida($d1, $d2, $nivel, !empty($op['estrelas']));
            stat_registrar(['id' => --$id, 'modo' => 'ia', 'nivel_ia' => $nivel, 'j2' => null, 'estado' => $e]);
            $vit[(int)$e['fim']['vencedor']]++;
            $feitas++;
        }
        db()->commit();
    } catch (Throwable $ex) {
        db()->rollBack();
        throw $ex;
    }
    return ['feitas' => $feitas, 'segundos' => round(microtime(true) - $t0, 1), 'total' => $total + $feitas, 'limite' => $max,
        'vitorias_lado1' => $vit[1], 'vitorias_lado2' => $vit[2], 'empates' => $vit[0]];
}

/** Apaga todas as partidas simuladas. */
function sim_apagar(): int
{
    db()->exec("DELETE FROM stat_rodadas WHERE modo = 'simulacao'");
    return db()->exec("DELETE FROM stat_partidas WHERE modo = 'simulacao'");
}
