<?php
// Regras da partida (puras, sem banco): quem escolhe o atributo, comparação,
// elementos, habilidades, energia, carta Mestre, empates e fim de jogo.
// Testadas em tests/regras_test.php.
//
// $d (dados das regras) = [
//   'elementos' => ['fogo' => ['vence' => 'vento', ...], ...],
//   'bonus_elemento' => 1.5,                  // % a mais para quem tem vantagem (pequena: regra do Tiago, 18/12)
//   'efeitos' => ['bonus' => ['quando' => 'jogada'], 'espiar' => ['quando' => 'antes'], ...],
// Cada carta tem o próprio golpe: 'habilidade' => ['nome' => 'Kamehameha', 'efeito' => 'bonus', 'valor' => 50, 'custo' => 4].
//   'energia' => ['inicial' => 1, 'por_rodada' => 1, 'maximo' => 5],
//   'bonus_estrela' => 3,                         // % por estrela (nível 1 = carta normal, 6 = 5★)
//   'energia_cada' => 2,       // +1 de energia para os dois a cada 2 rodadas (sem isso: 'por_rodada' toda rodada)
//   'energia_sequencia' => 2,  // perdeu 2 seguidas: +1 extra; 3ª seguida: +1; 4ª: +1... vencer zera
// ]
// Sinergia (cartas do mesmo anime no deck) e estrelas ficam no estado da partida: $e['sinergia'][lado][anime] = %,
// $e['estrelas'][lado][carta] = 1..5.
declare(strict_types=1);

const EFEITOS_ANTES = ['espiar', 'trocar'];
// Regra do Tiago (18/12): nenhum bônus em % (golpe, sinergia, estrelas, elemento, regras da História/chefes) passa de 3%.
// O mais forte de todos é 3%, e vale quebrado (2,4%). Cada um é limitado sozinho; a soma não tem teto (decisão do Tiago).
const REGRAS_BONUS_MAX = 3.0;

/** Bônus em %: uma casa decimal e nunca acima do teto. */
function regras_pct($v, float $max = REGRAS_BONUS_MAX): float
{
    return max(0.0, min($max, round((float)$v, 1)));
}

/** 2.4 -> "2,4" e 3.0 -> "3" (para os textos). */
function regras_pct_txt($v): string
{
    $v = (float)$v;
    $v = round($v, 1);
    return $v == floor($v) ? (string)(int)$v : str_replace('.', ',', (string)$v);
}

/** Completa o golpe da carta com 'quando' (antes/jogada) e uma descrição do efeito. */
function regras_hab_carta(?array $h, array $d = []): ?array
{
    if (!$h || empty($h['efeito'])) {
        return null;
    }
    $h['custo'] = (int)($h['custo'] ?? 1);
    $h['valor'] = regras_pct($h['valor'] ?? 0, min(REGRAS_BONUS_MAX, (float)($d['golpe_max'] ?? REGRAS_BONUS_MAX)));
    $h['quando'] = $d['efeitos'][$h['efeito']]['quando'] ?? (in_array($h['efeito'], EFEITOS_ANTES, true) ? 'antes' : 'jogada');
    $h['descricao'] = match ($h['efeito']) {
        'bonus' => '+' . regras_pct_txt($h['valor']) . '% no atributo escolhido.',
        'espiar' => 'Mostra a carta do rival antes de você escolher.',
        'trocar' => 'Manda esta carta para o fim do monte e puxa a próxima.',
        'foco' => 'Ignora a vantagem de elemento e o poder de Mestre do rival.',
        'escudo' => 'Se perder a rodada, esta carta volta para o seu monte.',
        default => '',
    };
    return $h;
}

/** Modificadores de comparação que um golpe "jogada" dá a quem o usa. */
function regras_mods_hab(?array $h): array
{
    if (!$h) {
        return [];
    }
    return match ($h['efeito']) {
        'bonus' => ['mult' => 1 + $h['valor'] / 100],
        'foco' => ['foco' => true],
        default => [],
    };
}

/** Bônus de sinergia de um deck: {anime: %} para animes com 2+ cartas. $tabela = [2 => 3, 3 => 6, ...]. */
function regras_sinergia(array $deck, array $cat, array $tabela): array
{
    $n = [];
    foreach ($deck as $id) {
        if (isset($cat[$id])) {
            $t = $cat[$id]['titulo'];
            $n[$t] = ($n[$t] ?? 0) + 1;
        }
    }
    ksort($tabela);
    $r = [];
    foreach ($n as $anime => $q) {
        $b = 0;
        foreach ($tabela as $min => $pct) {
            if ($q >= $min) {
                $b = (int)$pct;
            }
        }
        if ($b > 0) {
            $r[$anime] = $b;
        }
    }
    return $r;
}

/** Sinergia de grupo (Akatsuki, Kage...): {grupo: %} para grupos com cartas suficientes no deck. $tabela = [2 => 1, 3 => 2]. */
function regras_sinergia_grupos(array $deck, array $cat, array $tabela): array
{
    $n = [];
    foreach (array_unique($deck) as $id) {
        foreach ($cat[$id]['tags'] ?? [] as $t) {
            $n[$t] = ($n[$t] ?? 0) + 1;
        }
    }
    ksort($tabela);
    $r = [];
    foreach ($n as $g => $q) {
        $b = 0;
        foreach ($tabela as $min => $pct) {
            if ($q >= $min) {
                $b = (int)$pct;
            }
        }
        if ($b > 0) {
            $r[$g] = $b;
        }
    }
    return $r;
}

/**
 * Bônus extras (em %) da carta de um lado nesta rodada: sinergia do anime e estrelas da carta.
 * (A arena é só visual: não dá bônus.)
 */
function regras_extras(array $e, int $lado, string $cartaId, array $cat, string $atribId, int $escolheu, array $d): array
{
    $l = (string)$lado;
    $x = [];
    $s = (int)($e['sinergia'][$l][$cat[$cartaId]['titulo'] ?? ''] ?? 0);
    // grupos da carta (Akatsuki, Kage...) somam à sinergia do anime, até o teto
    $gs = (array)($e['sinergia_grupos'][$l] ?? []);
    foreach ($cat[$cartaId]['tags'] ?? [] as $t) {
        $s += (int)($gs[$t] ?? 0);
    }
    if ($gs) {
        $s = min($s, (int)($d['sinergia_teto'] ?? 5));
    }
    $s = min($s, (int)REGRAS_BONUS_MAX);
    if ($s > 0) {
        $x['sinergia'] = $s;
    }
    $st = (int)($e['estrelas'][$l][$cartaId] ?? 1);
    if ($st > 1) {
        $x['estrelas'] = regras_pct(($st - 1) * (float)($d['bonus_estrela'] ?? 0.6));
    }
    foreach (regras_hist($e) as $rg) { // modo História: regras do anime
        if ($lado === 2 && $rg['tipo'] === 'bonus' && $atribId !== '' && $rg['atributo'] === $atribId) {
            $x['regra'] = regras_pct(($x['regra'] ?? 0) + (float)$rg['valor']); // bônus do inimigo num atributo (soma com 'forte' até 3%)
        }
        if ($lado === 2 && $rg['tipo'] === 'forte') { // chefe de evento: bônus em todos os atributos
            $x['regra'] = regras_pct(($x['regra'] ?? 0) + (float)$rg['valor']);
        }
        // suas cartas do anime ganham força (no chefe de evento, a regra pode dizer qual anime)
        if ($lado === 1 && $rg['tipo'] === 'casa' && ($cat[$cartaId]['titulo'] ?? '') === (($rg['anime'] ?? '') ?: ($e['historia']['anime'] ?? ''))) {
            $x['casa'] = regras_pct($rg['valor']); // suas cartas do próprio anime ganham força
        }
    }
    return $x;
}

/** Regras do anime no modo História (lista; partidas antigas tinham uma só, em 'regra'). */
function regras_hist(array $e): array
{
    $h = $e['historia'] ?? null;
    if (!$h) {
        return [];
    }
    $l = $h['regras'] ?? (isset($h['regra']) ? [$h['regra']] : []);
    return array_values(array_filter($l, fn($r) => is_array($r) && isset($r['tipo'])));
}

function regras_hist_tem(array $e, string $tipo): ?array
{
    foreach (regras_hist($e) as $r) {
        if ($r['tipo'] === $tipo) {
            return $r;
        }
    }
    return null;
}

/** Atributo com as regras do anime aplicadas: "invertido" faz o menor valor vencer. */
function regras_atributo_hist(array $e, array $atrib): array
{
    foreach (regras_hist($e) as $r) {
        if ($r['tipo'] === 'invertido' && $r['atributo'] === $atrib['id']) {
            $atrib['maior_vence'] = !$atrib['maior_vence'];
            $atrib['invertido'] = true;
        }
    }
    return $atrib;
}

function regras_nova(array $deck1, array $deck2, int $maxRodadas, int $agora = 0, int $segJogada = 0, array $d = []): array
{
    shuffle($deck1);
    shuffle($deck2);
    $en = (int)($d['energia']['inicial'] ?? 1);
    return [
        'sinergia' => ['1' => [], '2' => []],
        'sinergia_grupos' => ['1' => [], '2' => []], // grupo => % (Akatsuki, Kage...)
        'estrelas' => ['1' => [], '2' => []],
        'stats' => ['1' => ['rodadas' => 0, 'golpes' => 0, 'sinergia' => 0], '2' => ['rodadas' => 0, 'golpes' => 0, 'sinergia' => 0]],
        'rodada' => 1,
        'max_rodadas' => $maxRodadas,
        'vez' => random_int(1, 2),
        'montes' => ['1' => array_values($deck1), '2' => array_values($deck2)],
        'empate' => [],
        'energia' => ['1' => $en, '2' => $en],
        'usadas' => ['1' => [], '2' => []],   // cartas que já usaram a habilidade
        'espiada' => null,                     // lado que espiou nesta rodada
        'acoes' => [],                         // habilidades "antes" usadas nesta rodada
        'ultima' => null,
        'historico' => [],
        'fim' => null,
        'seg_jogada' => $segJogada,
        'prazo' => $segJogada > 0 ? $agora + $segJogada : 0,
    ];
}

function regras_vence_elemento(?string $a, ?string $b, array $d): bool
{
    return $a !== null && $b !== null && ($d['elementos'][$a]['vence'] ?? null) === $b;
}

/**
 * Compara duas cartas no atributo escolhido.
 * $mods: ['1' => ['mult' => 1.3, 'foco' => true, 'extras' => ['sinergia' => 6, 'estrelas' => 4]], '2' => [...]]
 * (habilidades e bônus extras da rodada).
 * Devolve ['vencedor' => 0|1|2, 'motivo' => ..., 'valores' => [v1, v2], 'bonus' => ['1' => [...], '2' => [...]], 'extras' => [...]].
 * Carta Mestre vence qualquer carta, menos as do grupo A. Foco do rival anula a carta Mestre. Mestre x Mestre compara o atributo.
 */
function regras_comparar(array $c1, array $c2, array $atrib, array $d = [], array $mods = []): array
{
    $cs = ['1' => $c1, '2' => $c2];
    $bonus = ['1' => [], '2' => []];
    $mult = ['1' => 1.0, '2' => 1.0];
    foreach (['1', '2'] as $l) {
        $o = $l === '1' ? '2' : '1';
        if (!empty($mods[$l]['mult'])) {
            $mult[$l] *= $mods[$l]['mult'];
        }
        foreach ($mods[$l]['extras'] ?? [] as $pct) {
            $mult[$l] *= 1 + $pct / 100;
        }
        if (regras_vence_elemento($cs[$l]['elemento'] ?? null, $cs[$o]['elemento'] ?? null, $d)) {
            if (!empty($mods[$o]['foco'])) {
                $bonus[$l][] = 'elemento_anulado';
            } else {
                $mult[$l] *= 1 + regras_pct($d['bonus_elemento'] ?? 1.5) / 100;
                $bonus[$l][] = 'elemento';
            }
        }
    }
    $vals = [];
    foreach (['1', '2'] as $l) {
        $v = (float)$cs[$l]['valores'][$atrib['id']];
        $vals[$l] = round($atrib['maior_vence'] ? $v * $mult[$l] : $v / $mult[$l], 1);
    }
    $extras = ['1' => $mods['1']['extras'] ?? [], '2' => $mods['2']['extras'] ?? []];
    $res = fn($v, $m) => ['vencedor' => $v, 'motivo' => $m, 'valores' => [$vals['1'], $vals['2']], 'bonus' => $bonus, 'extras' => $extras];

    $m1 = $c1['mestra'] && empty($mods['2']['foco']);
    $m2 = $c2['mestra'] && empty($mods['1']['foco']);
    if ($m1 xor $m2) {
        [$outra, $quem] = $m1 ? [$c2, 1] : [$c1, 2];
        return $outra['grupo'] === 'A' ? $res(3 - $quem, 'grupo_a') : $res($quem, 'mestra');
    }
    if ($vals['1'] == $vals['2']) {
        return $res(0, 'empate');
    }
    $maior = $vals['1'] > $vals['2'] ? 1 : 2;
    return $res($atrib['maior_vence'] ? $maior : 3 - $maior, 'atributo');
}

/**
 * Para o equilíbrio: quais bônus estavam na rodada ('p') e quais decidiram o resultado ('d'): sem aquele bônus
 * (nos dois lados), a rodada teria outro resultado. Tipos: golpe, sinergia, estrelas, elemento, regra (História).
 * Devolve [] quando não havia bônus.
 */
function regras_bonus_decisivos(array $c1, array $c2, array $atrib, array $d, array $mods, array $r): array
{
    $tem = [];
    foreach (['1', '2'] as $l) {
        if (!empty($mods[$l]['mult']) || !empty($mods[$l]['foco'])) {
            $tem['golpe'] = true;
        }
        foreach (array_keys($mods[$l]['extras'] ?? []) as $k) {
            $tem[in_array($k, ['sinergia', 'estrelas'], true) ? $k : 'regra'] = true;
        }
        if (in_array('elemento', $r['bonus'][$l] ?? [], true)) {
            $tem['elemento'] = true;
        }
    }
    if (!$tem) {
        return [];
    }
    $decide = [];
    foreach (array_keys($tem) as $k) {
        $m = $mods;
        $dd = $d;
        foreach (['1', '2'] as $l) {
            if ($k === 'golpe') {
                unset($m[$l]['mult'], $m[$l]['foco']);
            } elseif ($k === 'elemento') {
                $dd['bonus_elemento'] = 0;
            } elseif ($k === 'regra') {
                unset($m[$l]['extras']['regra'], $m[$l]['extras']['casa']);
            } else {
                unset($m[$l]['extras'][$k]);
            }
        }
        if (regras_comparar($c1, $c2, $atrib, $dd, $m)['vencedor'] !== $r['vencedor']) {
            $decide[] = $k;
        }
    }
    return ['p' => array_keys($tem), 'd' => $decide];
}

/** A habilidade da carta do topo de um lado, se ainda puder ser usada agora. */
function regras_habilidade_disponivel(array $e, int $jogador, array $cat, array $d): ?array
{
    $topo = $e['montes'][(string)$jogador][0] ?? null;
    if ($topo === null || $e['fim'] || $e['vez'] !== $jogador || regras_hist_tem($e, 'sem_golpe')) {
        return null;
    }
    $h = $cat[$topo]['habilidade'] ?? null;
    if (is_array($h) && !isset($h['quando'])) {
        $h = regras_hab_carta($h, $d);
    }
    if (!$h || in_array($topo, $e['usadas'][(string)$jogador], true) || $e['energia'][(string)$jogador] < $h['custo']) {
        return null;
    }
    foreach (regras_hist($e) as $r) { // peculiaridade da fase na História: um tipo de golpe proibido
        if ($r['tipo'] === 'sem_efeito' && ($r['efeito'] ?? '') === $h['efeito']) {
            return null;
        }
    }
    return $h;
}

/** Habilidades usadas antes de escolher o atributo: espiar e trocar. */
/**
 * Mestre: o jogador da vez, com a carta Mestre no topo, declara Mestre sem escolher atributo.
 * Devolve null se a rodada pode ser decidida direto (a carta do rival não é Mestre: a carta Mestre vence,
 * ou perde para o grupo A). Se o rival também tem Mestre, a carta dele é revelada e o estado
 * guarda 'trunfo' = jogador: quem declarou escolhe o atributo (e não pode mais trocar a carta).
 */
function regras_trunfo(array $e, int $jogador, array $cat): ?array
{
    if ($e['fim'] || $e['vez'] !== $jogador) {
        throw new ErroJogo('Não é a sua vez.');
    }
    $minha = $cat[$e['montes'][(string)$jogador][0]];
    if (!$minha['mestra'] || regras_hist_tem($e, 'sem_capita')) {
        throw new ErroJogo('Só dá para declarar Mestre com a carta Mestre.');
    }
    if (!$cat[$e['montes'][(string)(3 - $jogador)][0]]['mestra']) {
        return null;
    }
    $e['trunfo'] = $jogador;
    $e['espiada'] = $jogador;
    return $e;
}

function regras_usar_antes(array $e, int $jogador, array $cat, array $d): array
{
    if ($e['fim'] || $e['vez'] !== $jogador) {
        throw new ErroJogo('Não é a sua vez.');
    }
    $h = regras_habilidade_disponivel($e, $jogador, $cat, $d);
    if (!$h) {
        throw new ErroJogo('Esta habilidade não pode ser usada agora (já usada ou sem energia).');
    }
    if ($h['quando'] !== 'antes') {
        throw new ErroJogo('Esta habilidade é usada junto com a escolha do atributo.');
    }
    $j = (string)$jogador;
    $topo = $e['montes'][$j][0];
    $e['energia'][$j] -= $h['custo'];
    $e['usadas'][$j][] = $topo;
    $e['acoes'][] = [$jogador, $h['nome'], $topo];
    $e['stats'][$j]['golpes'] = ($e['stats'][$j]['golpes'] ?? 0) + 1;
    if ($h['efeito'] === 'espiar') {
        $e['espiada'] = $jogador;
    } elseif ($h['efeito'] === 'trocar') {
        if (($e['trunfo'] ?? null) === $jogador) {
            throw new ErroJogo('Você declarou Mestre: a carta Mestre não pode ser trocada agora.');
        }
        if (count($e['montes'][$j]) < 2) {
            throw new ErroJogo('Você só tem esta carta.');
        }
        $e['montes'][$j][] = array_shift($e['montes'][$j]);
        // Se já tinha espiado, continua vendo: a carta do rival não mudou.
    }
    return $e;
}

/**
 * Aplica a escolha de atributo do jogador da vez. $usarHab = usar a habilidade
 * "jogada" da carta (fúria, poder máximo, foco, escudo). Lança ErroJogo se não puder.
 */
function regras_jogar(array $e, int $jogador, string $atribId, array $cat, array $atributos, int $agora = 0, array $d = [], bool $usarHab = false): array
{
    if ($e['fim']) {
        throw new ErroJogo('A partida já terminou.');
    }
    if ($e['vez'] !== $jogador) {
        throw new ErroJogo('Não é a sua vez de escolher.');
    }
    // Atributo vazio = declarou 👑 Mestre contra uma carta que não é Mestre: nenhum atributo é escolhido nem conta
    // (a carta Mestre vence, ou perde para o grupo A). O 1º atributo só preenche a conta, que a regra ignora.
    $declMestre = $atribId === '';
    if ($declMestre) {
        $minha = $cat[$e['montes'][(string)$jogador][0]];
        $outra = $cat[$e['montes'][(string)(3 - $jogador)][0]];
        if (!$minha['mestra'] || $outra['mestra'] || regras_hist_tem($e, 'sem_capita')) {
            throw new ErroJogo('Escolha um atributo.');
        }
        $atribId = $atributos[0]['id'];
    }
    $atrib = null;
    foreach ($atributos as $a) {
        if ($a['id'] === $atribId) {
            $atrib = $a;
        }
    }
    if (!$atrib) {
        throw new ErroJogo('Atributo inválido.');
    }
    foreach ($declMestre ? [] : regras_hist($e) as $rg) {
        if ($rg['tipo'] === 'bloqueio' && $rg['atributo'] === $atribId) {
            throw new ErroJogo('Regra desta fase (' . $rg['nome'] . '): ' . $atrib['nome'] . ' não pode ser escolhido.');
        }
    }
    $atrib = regras_atributo_hist($e, $atrib);
    if ($rgEl = regras_hist_tem($e, 'elemento')) {
        $d['bonus_elemento'] = regras_pct($rgEl['valor']); // vantagem de elemento mais forte neste anime (até 3%)
    }
    $j = (string)$jogador;
    $mods = ['1' => [], '2' => []];
    $hab = null;
    if ($usarHab) {
        $h = regras_habilidade_disponivel($e, $jogador, $cat, $d);
        if (!$h || $h['quando'] !== 'jogada') {
            throw new ErroJogo('Esta habilidade não pode ser usada agora.');
        }
        $hab = $h;
        $e['energia'][$j] -= $h['custo'];
        $e['usadas'][$j][] = $e['montes'][$j][0];
        $mods[$j] = regras_mods_hab($h);
        $e['stats'][$j]['golpes'] = ($e['stats'][$j]['golpes'] ?? 0) + 1;
    }
    $golpesRodada = array_map(fn($a) => [(int)$a[0], (string)($a[2] ?? ''), $a[1]], $e['acoes']);
    if ($hab) {
        $golpesRodada[] = [$jogador, $e['montes'][$j][0], $hab['nome']];
    }

    $id1 = array_shift($e['montes']['1']);
    $id2 = array_shift($e['montes']['2']);
    foreach (['1' => $id1, '2' => $id2] as $l => $cid) {
        $x = regras_extras($e, (int)$l, $cid, $cat, $atribId, $jogador, $d);
        if ($x) {
            $mods[$l]['extras'] = $x;
        }
    }
    [$c1, $c2] = [$cat[$id1], $cat[$id2]];
    if (regras_hist_tem($e, 'sem_capita')) { // a carta Mestre vira carta comum neste anime
        $c1['mestra'] = $c2['mestra'] = false;
    }
    $r = regras_comparar($c1, $c2, $atrib, $d, $mods);
    $venc = $r['vencedor'];
    // A carta Mestre decidiu (venceu ou caiu para o grupo A): o atributo não contou, então não fica registrado
    // como escolhido (nem na tela, nem nas estatísticas, nem no replay).
    $semAtributo = in_array($r['motivo'], ['mestra', 'grupo_a'], true);
    $atribReg = $semAtributo ? null : $atribId;
    if ($venc !== 0) {
        $v = (string)$venc;
        $e['stats'][$v]['rodadas'] = ($e['stats'][$v]['rodadas'] ?? 0) + 1;
        $cv = $venc === 1 ? $id1 : $id2; // carta que venceu a rodada (para o perfil: "carta que mais vence")
        $e['stats'][$v]['cartas'][$cv] = ($e['stats'][$v]['cartas'][$cv] ?? 0) + 1;
        foreach (['sinergia'] as $k) {
            if (isset($r['extras'][$v][$k])) {
                $e['stats'][$v][$k] = ($e['stats'][$v][$k] ?? 0) + 1;
            }
        }
    }

    $mesa = array_merge([$id1, $id2], $e['empate']);
    $salva = false;
    if ($venc === 0) {
        $e['empate'] = $mesa;          // cartas ficam na mesa; quem escolheu escolhe de novo
    } else {
        $perdedor = (string)(3 - $venc);
        $proprias = $venc === 1 ? [$id1, $id2] : [$id2, $id1];
        $resto = array_slice($mesa, 2);
        if ($hab && $hab['efeito'] === 'escudo' && $j === $perdedor) {
            // Escudo: a carta de quem perdeu volta para o fim do próprio monte.
            $e['montes'][$perdedor][] = $proprias[1];
            $proprias = [$proprias[0]];
            $salva = true;
        }
        $e['montes'][(string)$venc] = array_merge($e['montes'][(string)$venc], $proprias, $resto);
        $e['empate'] = [];
        $e['vez'] = $venc;
    }
    $e['ultima'] = [
        'rodada' => $e['rodada'],
        'escolheu' => $jogador,
        'atributo' => $atribReg,
        'carta1' => $id1,
        'carta2' => $id2,
        'vencedor' => $venc,
        'motivo' => $r['motivo'],
        'valores' => $r['valores'],
        'bonus' => $r['bonus'],
        'extras' => $r['extras'],
        'habilidades' => array_merge(array_map(fn($a) => [$a[0], $a[1]], $e['acoes']), $hab ? [[$jogador, $hab['nome']]] : []),
        'escudo' => $salva,
        'na_mesa' => count($mesa),
    ];
    // Registro de todas as rodadas para as estatísticas do painel (carta x carta, atributo, quem venceu, golpes usados)
    // Também guarda o necessário para o replay (lib/replay.php): valores com bônus, motivo, bônus, extras, escudo e montes depois da rodada.
    $e['log'][] = ['c' => [$id1, $id2], 'a' => (string)$atribReg, 'e' => $jogador, 'v' => $venc, 'g' => $golpesRodada,
        'x' => array_map(fn($x) => round((float)$x, 1), $r['valores']), 'm' => $r['motivo'],
        'b' => array_filter($r['bonus']) ?: null, 'ex' => array_filter($r['extras'] ?? []) ?: null, 's' => $salva ? 1 : 0,
        'n' => [count($e['montes']['1']), count($e['montes']['2']), count($e['empate'])]]
        + (($bd = regras_bonus_decisivos($c1, $c2, $atrib, $d, $mods, $r)) ? ['bd' => $bd] : []); // equilíbrio: bônus presentes e os que decidiram
    array_unshift($e['historico'], [$e['rodada'], $jogador, $atribReg, $id1, $id2, $venc]);
    $e['historico'] = array_slice($e['historico'], 0, 10);
    $e['rodada']++;
    $e['acoes'] = [];
    $e['espiada'] = null;
    $e['trunfo'] = null;
    $e = regras_ganhar_energia($e, $venc, $d);

    $n1 = count($e['montes']['1']);
    $n2 = count($e['montes']['2']);
    if ($n1 === 0 || $n2 === 0) {
        $e['fim'] = ['vencedor' => $n1 === $n2 ? 0 : ($n1 > $n2 ? 1 : 2), 'motivo' => 'cartas'];
    } elseif ($e['rodada'] > $e['max_rodadas']) {
        $e['fim'] = ['vencedor' => $n1 === $n2 ? 0 : ($n1 > $n2 ? 1 : 2), 'motivo' => 'rodadas'];
    }
    // + a pausa em que o resultado da rodada fica na tela (o relógio não corre enquanto o jogador lê)
    $e['prazo'] = $e['seg_jogada'] > 0 && !$e['fim'] ? $agora + $e['seg_jogada'] + (int)($d['seg_resultado'] ?? 0) : 0;
    return $e;
}

/** Energia ao fim da rodada: normal (a cada N rodadas) + extra para quem está perdendo seguidas. */
function regras_ganhar_energia(array $e, int $venc, array $d): array
{
    $max = (int)($d['energia']['maximo'] ?? 5);
    $cada = (int)($d['energia_cada'] ?? 0);
    $seqMin = (int)($d['energia_sequencia'] ?? 0);
    $jogadas = $e['rodada'] - 1; // rodadas já decididas (empates contam)
    $e['seq'] ??= ['1' => 0, '2' => 0];
    $e['energia_extra'] = ['1' => 0, '2' => 0];
    foreach (['1', '2'] as $l) {
        if ($venc !== 0) {
            $e['seq'][$l] = (string)$venc === $l ? 0 : $e['seq'][$l] + 1;
        }
        if ($cada > 0) {
            $ganho = $jogadas % $cada === 0 ? 1 : 0;
        } else {
            $ganho = (int)($d['energia']['por_rodada'] ?? 1);
        }
        if ($seqMin > 0 && $venc !== 0 && (string)$venc !== $l && $e['seq'][$l] >= $seqMin) {
            $ganho++;
            $e['energia_extra'][$l] = 1; // para a tela avisar
        }
        $e['energia'][$l] = min($max, $e['energia'][$l] + $ganho);
    }
    return $e;
}

function regras_desistir(array $e, int $jogador): array
{
    if (!$e['fim']) {
        $e['fim'] = ['vencedor' => 3 - $jogador, 'motivo' => 'desistencia'];
        $e['prazo'] = 0;
    }
    return $e;
}

/** O que um jogador pode ver: a carta do topo dele, contagens, energia e a última rodada revelada. */
function regras_visao(array $e, int $jogador, array $cat, array $d = []): array
{
    $j = (string)$jogador;
    $op = (string)(3 - $jogador);
    $ult = $e['ultima'];
    if ($ult) {
        $ult = [
            'rodada' => $ult['rodada'],
            'escolheu' => $ult['escolheu'] === $jogador ? 'eu' : 'oponente',
            'atributo' => $ult['atributo'],
            'minha' => $cat[$ult['carta' . $j]],
            'dele' => $cat[$ult['carta' . $op]],
            'resultado' => $ult['vencedor'] === 0 ? 'empate' : ($ult['vencedor'] === $jogador ? 'vitoria' : 'derrota'),
            'motivo' => $ult['motivo'],
            'valor_meu' => $ult['valores'][$jogador - 1] ?? null,
            'valor_dele' => $ult['valores'][2 - $jogador] ?? null,
            'bonus_meu' => $ult['bonus'][$j] ?? [],
            'bonus_dele' => $ult['bonus'][$op] ?? [],
            'extras_meu' => (object)($ult['extras'][$j] ?? []),
            'extras_dele' => (object)($ult['extras'][$op] ?? []),
            'hab_minhas' => array_values(array_map(fn($h) => $h[1], array_filter($ult['habilidades'] ?? [], fn($h) => $h[0] === $jogador))),
            'hab_dele' => array_values(array_map(fn($h) => $h[1], array_filter($ult['habilidades'] ?? [], fn($h) => $h[0] !== $jogador))),
            'escudo' => $ult['escudo'] ?? false,
            'na_mesa' => $ult['na_mesa'],
        ];
    }
    $topo = $e['montes'][$j][0] ?? null;
    $fim = null;
    if ($e['fim']) {
        $v = $e['fim']['vencedor'];
        $fim = ['resultado' => $v === 0 ? 'empate' : ($v === $jogador ? 'vitoria' : 'derrota'), 'motivo' => $e['fim']['motivo']];
    }
    $carta = $topo && !$e['fim'] ? $cat[$topo] : null;
    $hab = null;
    if ($carta && ($h = $carta['habilidade'] ?? null)) {
        $hab = (isset($h['quando']) ? $h : regras_hab_carta($h, $d)) + [
            'usada' => in_array($topo, $e['usadas'][$j] ?? [], true),
            'pode' => regras_habilidade_disponivel($e, $jogador, $cat, $d) !== null,
        ];
    }
    $espiada = null;
    if (($e['espiada'] ?? null) === $jogador && !$e['fim']) {
        $espiada = $cat[$e['montes'][$op][0]];
    }
    $meus = [];
    if ($topo && !$e['fim']) {
        $meus = regras_extras($e, $jogador, $topo, $cat, '', 0, $d); // sinergia e estrelas da minha carta
    }
    return [
        'rodada' => $e['rodada'],
        'max_rodadas' => $e['max_rodadas'],
        'extras_carta' => (object)$meus,
        'estrelas' => (int)($topo ? ($e['estrelas'][$j][$topo] ?? 1) : 1),
        'sinergia' => (object)($e['sinergia'][$j] ?? []),
        'minha_vez' => $e['vez'] === $jogador,
        'carta' => $carta,
        'habilidade' => $hab,
        'espiada' => $espiada,
        'trunfo' => ($e['trunfo'] ?? null) === $jogador && !$e['fim'],         // declarei o Mestre e o rival também tem Mestre: escolho o atributo
        'trunfo_dele' => ($e['trunfo'] ?? null) === (3 - $jogador) && !$e['fim'],
        'energia' => (int)($e['energia'][$j] ?? 0),
        'energia_dele' => (int)($e['energia'][$op] ?? 0),
        'energia_max' => (int)($d['energia']['maximo'] ?? 5),
        'energia_cada' => (int)($d['energia_cada'] ?? 0),
        'energia_em' => ($c = (int)($d['energia_cada'] ?? 0)) > 0 ? $c - (($e['rodada'] - 1) % $c) : 1,
        'seq_derrotas' => (int)($e['seq'][$j] ?? 0),
        'energia_sequencia' => (int)($d['energia_sequencia'] ?? 0),
        'energia_extra' => (bool)($e['energia_extra'][$j] ?? 0),
        'minhas' => count($e['montes'][$j]),
        'vencidas' => (int)($e['stats'][$j]['rodadas'] ?? 0),
        'vencidas_dele' => (int)($e['stats'][$op]['rodadas'] ?? 0),
        'total_cartas' => count($e['montes']['1']) + count($e['montes']['2']) + count($e['empate']),
        'dele' => count($e['montes'][$op]),
        'mesa' => count($e['empate']),
        'ultima' => $ult,
        'fim' => $fim,
        'prazo' => $e['prazo'],
    ];
}
