<?php
// Partidas guardadas no banco: carregar, avançar (IA e tempo esgotado), salvar e premiar.
declare(strict_types=1);

require_once __DIR__ . '/cartas.php';
require_once __DIR__ . '/regras.php';
require_once __DIR__ . '/ia.php';
require_once __DIR__ . '/extras.php';
require_once __DIR__ . '/visual.php';
require_once __DIR__ . '/historia.php';
require_once __DIR__ . '/destaque.php';
require_once __DIR__ . '/eventos_tema.php';
require_once __DIR__ . '/perfil.php';
require_once __DIR__ . '/tutorial.php';
require_once __DIR__ . '/bot.php';
require_once __DIR__ . '/nivel.php';
require_once __DIR__ . '/decks.php';
require_once __DIR__ . '/estatisticas.php';
require_once __DIR__ . '/passe.php';
require_once __DIR__ . '/torneio.php';

const FALTAS_PARA_PERDER = 3; // jogadas perdidas por tempo seguidas no online

function partida_lado(array $p, int $uid): int
{
    if ((int)$p['j1'] === $uid) {
        return 1;
    }
    if ($p['j2'] !== null && (int)$p['j2'] === $uid) {
        return 2;
    }
    falhar('Esta partida não é sua.', 403);
}

function partida_carregar(int $id, bool $travar = false): array
{
    $st = db()->prepare('SELECT * FROM partidas WHERE id = ?' . ($travar ? ' FOR UPDATE' : ''));
    $st->execute([$id]);
    $p = $st->fetch();
    if (!$p) {
        falhar('Partida não encontrada.', 404);
    }
    $p['estado'] = $p['estado'] ? json_decode($p['estado'], true) : null;
    if ($p['estado'] && isset($p['estado']['montes'])) {
        // Partidas criadas antes das habilidades.
        $en = (int)(regras_dados()['energia']['inicial'] ?? 1);
        $p['estado'] += ['energia' => ['1' => $en, '2' => $en], 'usadas' => ['1' => [], '2' => []], 'espiada' => null, 'acoes' => []];
    }
    return $p;
}

function partida_salvar(array $p): void
{
    $fim = $p['estado']['fim'] ?? null;
    db()->prepare('UPDATE partidas SET estado = ?, status = ?, vencedor = ?, versao = versao + 1 WHERE id = ?')
        ->execute([
            json_encode($p['estado'], JSON_UNESCAPED_UNICODE),
            $fim ? 'fim' : $p['status'],
            $fim ? $fim['vencedor'] : null,
            $p['id'],
        ]);
}

/** Cria e começa uma partida com os decks dos dois lados. */
function partida_criar(string $modo, int $j1, ?int $j2, array $deck1, array $deck2, ?string $nivel = null, array $extra = []): int
{
    db()->prepare('INSERT INTO partidas (modo, nivel_ia, j1, j2, status, estado) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$modo, $nivel, $j1, $j2, 'andamento', json_encode($extra + partida_estado_inicial($modo, $deck1, $deck2, $j1, $j2, $nivel))]);
    return (int)db()->lastInsertId();
}

function partida_estado_inicial(string $modo, array $deck1, array $deck2, ?int $j1 = null, ?int $j2 = null, ?string $nivel = null): array
{
    $seg = $modo === 'ia' ? 0 : (int)config('seg_por_jogada');
    $e = regras_nova($deck1, $deck2, (int)config('max_rodadas'), time(), $seg, regras_dados());
    // Sinergia de anime de cada deck e estrelas das cartas (o computador tem estrelas pelo nível).
    $tab = config('sinergia') ?? [];
    foreach (['1' => [$deck1, $j1], '2' => [$deck2, $j2]] as $l => [$deck, $uid]) {
        $e['sinergia'][$l] = regras_sinergia($deck, catalogo_partida(), $tab);
        $e['sinergia_grupos'][$l] = regras_sinergia_grupos($deck, catalogo_partida(), config('sinergia_grupo') ?? []);
        if ($uid !== null) {
            $est = estrelas($uid);
            $e['estrelas'][$l] = array_filter(array_intersect_key($est, array_flip($deck)), fn($n) => $n > 1);
        } elseif ($modo === 'ia') {
            $n = (int)(config('estrelas_ia')[$nivel ?? 'normal'] ?? 1);
            $e['estrelas'][$l] = $n > 1 ? array_fill_keys($deck, $n) : [];
        }
    }
    $e['decks'] = ['1' => array_values($deck1), '2' => array_values($deck2)]; // para o perfil (cartas mais usadas)
    $e['lance_em'] = time();
    $e['faltas'] = ['1' => 0, '2' => 0];
    // Par ou ímpar decide quem começa: ninguém joga (vez 0) até os dois escolherem.
    $e['parimpar'] = ['escolha' => ['1' => null, '2' => null], 'num' => ['1' => null, '2' => null], 'resultado' => null];
    $e['vez'] = 0;
    $e['prazo'] = $seg > 0 ? time() + (int)(config('seg_parimpar') ?? 15) : 0;
    return $e;
}

/**
 * Par ou ímpar: o lado escolhe "par" ou "impar" (quem escolhe primeiro fica com o que quiser; o outro fica
 * com o contrário) e um número de 0 a 5. Contra o computador, ele joga na hora. Com os dois números, a soma
 * decide quem escolhe o atributo na 1ª rodada.
 */
function partida_parimpar(array &$p, int $lado, ?string $escolha, int $num): void
{
    $e = $p['estado'];
    $pi = $e['parimpar'] ?? null;
    if (!$pi || $pi['resultado']) {
        falhar('O par ou ímpar já foi decidido.');
    }
    if ($num < 0 || $num > 5) {
        falhar('Escolha um número de 0 a 5.');
    }
    $l = (string)$lado;
    $o = (string)(3 - $lado);
    if ($pi['num'][$l] !== null) {
        falhar('Você já jogou. Esperando o rival.');
    }
    if ($pi['escolha'][$l] === null) {
        if ($pi['escolha'][$o] !== null) {
            $pi['escolha'][$l] = $pi['escolha'][$o] === 'par' ? 'impar' : 'par';
        } elseif (in_array($escolha, ['par', 'impar'], true)) {
            $pi['escolha'][$l] = $escolha;
            $pi['escolha'][$o] = $escolha === 'par' ? 'impar' : 'par';
        } else {
            falhar('Escolha par ou ímpar.');
        }
    }
    $pi['num'][$l] = $num;
    if ($p['modo'] === 'ia') {
        $pi['num']['2'] = !empty($e['tutorial']) ? tut_numero_ia((string)$pi['escolha']['1'], (int)$pi['num']['1']) : random_int(0, 5);
    }
    $e['parimpar'] = $pi;
    $p['estado'] = $e;
    partida_parimpar_decidir($p);
}

/** Com os dois números, decide quem começa e libera a 1ª rodada. */
function partida_parimpar_decidir(array &$p): void
{
    $e = $p['estado'];
    $pi = $e['parimpar'];
    if ($pi['num']['1'] === null || $pi['num']['2'] === null) {
        return;
    }
    $soma = $pi['num']['1'] + $pi['num']['2'];
    $deu = $soma % 2 === 0 ? 'par' : 'impar';
    $venc = $pi['escolha']['1'] === $deu ? 1 : 2;
    $pi['resultado'] = ['soma' => $soma, 'deu' => $deu, 'vencedor' => $venc];
    $e['parimpar'] = $pi;
    $e['vez'] = $venc;
    $e['lance_em'] = time();
    $e['prazo'] = (int)($e['seg_jogada'] ?? 0) > 0 ? time() + (int)$e['seg_jogada'] : 0;
    $p['estado'] = $e;
}

/** Partida online contra o "jogador" automático (fila sem rival depois de 30 s). */
function partida_bot(array $p): bool
{
    return $p['modo'] === 'online' && !empty($p['estado']['bot']);
}

/** Atributos que podem ser escolhidos nesta partida (a regra de um anime do modo História pode bloquear um). */
function partida_atributos(array $p): array
{
    $fora = [];
    foreach (regras_hist($p['estado']) as $r) {
        if ($r['tipo'] === 'bloqueio') {
            $fora[] = $r['atributo'];
        }
    }
    return array_values(array_map(fn($a) => regras_atributo_hist($p['estado'], $a),
        array_filter(atributos(), fn($a) => !in_array($a['id'], $fora, true))));
}

/** Faz a jogada de um lado e marca a hora do lance. */
function partida_jogar(array &$p, int $lado, string $atrib, bool $porTempo = false, bool $usarHab = false): void
{
    $e = regras_jogar($p['estado'], $lado, $atrib, catalogo_partida(), atributos(), time(), regras_dados(), $usarHab);
    $e['lance_em'] = time();
    $e['faltas'] = $p['estado']['faltas'] ?? ['1' => 0, '2' => 0];
    $e['faltas'][(string)$lado] = $porTempo ? $e['faltas'][(string)$lado] + 1 : 0;
    if ($porTempo && $e['faltas'][(string)$lado] >= FALTAS_PARA_PERDER && !$e['fim']) {
        $e['fim'] = ['vencedor' => 3 - $lado, 'motivo' => 'abandono'];
        $e['prazo'] = 0;
    }
    $p['estado'] = $e;
}

/**
 * Avança o que não depende de quem está olhando: a IA joga quando é a vez dela
 * e, no online, o tempo esgotado escolhe um atributo pelo jogador ausente.
 * Devolve true se mudou algo.
 */
function partida_avancar(array &$p): bool
{
    $e = $p['estado'];
    if (!$e || $e['fim'] || $p['status'] !== 'andamento') {
        return false;
    }
    if (isset($e['parimpar']) && !$e['parimpar']['resultado']) {
        // "jogador" automático do online: escolhe depois de alguns segundos, como uma pessoa
        if (partida_bot($p) && $e['parimpar']['num']['2'] === null && time() - (int)$e['lance_em'] >= bot_pausa((int)$p['id'], 0) - 1) {
            if ($e['parimpar']['escolha']['2'] === null) {
                $e['parimpar']['escolha']['2'] = random_int(0, 1) ? 'par' : 'impar';
                $e['parimpar']['escolha']['1'] = $e['parimpar']['escolha']['2'] === 'par' ? 'impar' : 'par';
            }
            $e['parimpar']['num']['2'] = random_int(0, 5);
            $p['estado'] = $e;
            partida_parimpar_decidir($p);
            return true;
        }
        // online: quem não jogou o par ou ímpar no tempo joga um número qualquer
        if ($p['modo'] !== 'ia' && $e['prazo'] > 0 && time() > $e['prazo']) {
            foreach (['1', '2'] as $l) {
                if ($e['parimpar']['escolha'][$l] === null) {
                    $e['parimpar']['escolha'][$l] = $l === '1' ? 'par' : 'impar';
                }
                $e['parimpar']['num'][$l] ??= random_int(0, 5);
            }
            $p['estado'] = $e;
            partida_parimpar_decidir($p);
            return true;
        }
        return false;
    }
    $bot = partida_bot($p);
    if (($p['modo'] === 'ia' || $bot) && $e['vez'] === 2) {
        $pausa = $bot ? bot_pausa((int)$p['id'], (int)($e['rodada'] ?? 0)) : (int)config('pausa_ia');
        if (time() - (int)$e['lance_em'] < $pausa) {
            return false;
        }
        partida_turno_ia($p);
        return true;
    }
    if ($p['modo'] !== 'ia' && $e['prazo'] > 0 && time() > $e['prazo']) {
        $lado = $e['vez'];
        $carta = catalogo_partida()[$e['montes'][(string)$lado][0]];
        partida_jogar($p, $lado, ia_escolher($carta, partida_atributos($p), 'facil', 'percentil'), true);
        return true;
    }
    return false;
}

/** Vez do computador: talvez use Espiar/Trocar, depois escolhe o atributo (e talvez a habilidade). */
function partida_turno_ia(array &$p): void
{
    $nivel = $p['estado']['bot']['nivel'] ?? $p['nivel_ia'] ?? 'normal';
    $cat = catalogo_partida();
    $d = regras_dados();
    $e = $p['estado'];
    $h = regras_habilidade_disponivel($e, 2, $cat, $d);
    if ($h && $h['quando'] === 'antes' && ia_quer_antes($h, $cat[$e['montes']['2'][0]], atributos(), $nivel, 'percentil')
        && !($h['efeito'] === 'trocar' && count($e['montes']['2']) < 2)) {
        $e = regras_usar_antes($e, 2, $cat, $d);
    }
    $p['estado'] = $e;
    $minha = $cat[$e['montes']['2'][0]];
    $outra = $cat[$e['montes']['1'][0]];
    $trunfo = $minha['mestra'] && $outra['mestra'] && !regras_hist_tem($e, 'sem_capita'); // Mestre contra Mestre: escolhe vendo a carta
    $dele = $e['espiada'] === 2 || $trunfo ? $outra : null;
    // Bônus extras dos dois lados para um atributo (usado quando a IA espiou).
    $extras = function (string $a) use ($e, $cat, $d) {
        return ['1' => regras_extras($e, 1, $e['montes']['1'][0], $cat, $a, 2, $d), '2' => regras_extras($e, 2, $e['montes']['2'][0], $cat, $a, 2, $d)];
    };
    [$atrib, $usar] = ia_decidir($minha, $dele, regras_habilidade_disponivel($e, 2, $cat, $d), partida_atributos($p), $nivel, 'percentil', $d, $extras);
    partida_jogar($p, 2, $atrib, false, $usar);
}

/**
 * Mestre (Mestre): se a carta do rival não é Mestre, a rodada se decide na hora (o atributo não conta:
 * a carta Mestre vence ou perde para o grupo A). Se for Mestre, revela a carta e espera o atributo.
 */
function partida_trunfo(array &$p, int $lado): void
{
    $e = regras_trunfo($p['estado'], $lado, catalogo_partida());
    if ($e !== null) {
        $p['estado'] = $e;
        return;
    }
    $carta = catalogo_partida()[$p['estado']['montes'][(string)$lado][0]];
    $ops = array_filter(partida_atributos($p), fn($a) => empty($a['invertido']));
    usort($ops, fn($a, $b) => $carta['valores'][$b['id']] <=> $carta['valores'][$a['id']]);
    partida_jogar($p, $lado, ($ops[0] ?? atributos()[0])['id']);
}

/** Habilidade usada antes de escolher (Espiar, Trocar). */
function partida_usar_antes(array &$p, int $lado): void
{
    $p['estado'] = regras_usar_antes($p['estado'], $lado, catalogo_partida(), regras_dados());
}

/** Paga moedas e conta vitórias/derrotas uma única vez, quando a partida termina. */
function partida_premiar(array &$p): void
{
    $fim = $p['estado']['fim'] ?? null;
    if (!$fim || (int)$p['recompensa_paga'] === 1) {
        return;
    }
    stat_registrar($p); // estatísticas de balanceamento do painel (todas as partidas, inclusive treino)
    if (!empty($p['estado']['treino'])) { // treino: não vale nada (nem moedas, XP, missões ou estatísticas)
        $p['estado']['premios'] = ['1' => ['moedas' => 0, 'pontos' => 0, 'treino' => true]];
        db()->prepare('UPDATE partidas SET recompensa_paga = 1 WHERE id = ?')->execute([$p['id']]);
        $p['recompensa_paga'] = 1;
        return;
    }
    $casual = !empty($p['estado']['casual']);
    $chave = $p['modo'] === 'ia' ? 'ia_' . ($p['nivel_ia'] ?? 'normal') : ($casual ? 'casual' : $p['modo']);
    [$premioV, $premioD] = config('recompensas')[$chave] ?? [0, 0];
    $lados = [1 => (int)$p['j1']];
    if ($p['j2'] !== null) {
        $lados[2] = (int)$p['j2'];
    }
    $p['estado']['premios'] = [];
    $pontosAntes = array_map(fn($u) => usuario($u)['pontos'], $lados); // os dois antes de mudar (ranqueado proporcional)
    $pontosAntes[2] ??= (int)($p['estado']['bot']['pontos'] ?? $pontosAntes[1]); // contra o "jogador" automático: os pontos dele
    $anti = config('antitrapaca') ?? [];
    $repetida = partida_rival_repetido($p); // Online contra a mesma pessoa muitas vezes no dia: não vale prêmio
    if ($repetida) {
        $p['estado']['sem_premio'] = 'mesmo_rival';
    }
    // Vitória "relâmpago": o rival desistiu ou abandonou antes de 'rodadas_min_vitoria' rodadas. O resultado vale
    // (torneio, ranqueado), mas a vitória não conta para missões, conquistas, eventos nem campeonato: senão uma
    // conta reserva que desiste na hora vira fábrica de vitórias.
    $relampago = in_array($fim['motivo'], ['desistencia', 'abandono'], true)
        && max(0, (int)($p['estado']['rodada'] ?? 1) - 1) < (int)($anti['rodadas_min_vitoria'] ?? 10);
    // Sala (amistoso com código) não vale prêmio: também não conta missões nem eventos. Entre contas da mesma
    // conexão (provável mesmo dono) a Sala continua liberada, mas nada conta (nem conquistas nem campeonato).
    $sala = $p['modo'] === 'sala';
    $salaLigadas = $sala && $p['j2'] !== null && partida_contas_ligadas((int)$p['j1'], (int)$p['j2']);
    foreach ($lados as $lado => $uid) {
        $v = $fim['vencedor'];
        $res = $v === 0 ? 'empates' : ($v === $lado ? 'vitorias' : 'derrotas');
        $moedas = $res === 'vitorias' ? $premioV : ($res === 'derrotas' ? $premioD : intdiv($premioV + $premioD, 2));
        // Quem desistiu ou abandonou não ganha nada (nem conta missão): "começa e desiste" não junta moedas.
        $saiu = $res === 'derrotas' && ($fim['motivo'] === 'abandono' || ($fim['motivo'] === 'desistencia' && empty($anti['desistencia_paga'])));
        if ($saiu || $repetida) {
            $moedas = 0;
        }
        $dq = $res === 'vitorias' ? dq_bonus_partida($p['estado'], $lado) : 0; // anime da semana no deck
        $ev = $res === 'vitorias' && $p['modo'] !== 'sala' && empty($p['estado']['treino']) ? et_bonus_partida($p['estado'], $lado) : 0; // evento temático
        $bonus = evento_bonus('moedas') + $dq + $ev; // evento de moedas extras
        if ($bonus > 0 && $moedas > 0) {
            $moedas = (int)round($moedas * (1 + $bonus / 100));
        }
        $stats = $p['estado']['stats'][(string)$lado] ?? [];
        // A partida conta para missões e eventos? Não para quem saiu, nem com mesmo rival, nem na Sala, nem na vitória relâmpago.
        $conta = !$saiu && !$repetida && !$sala && !$relampago;
        // A vitória entra na contagem (conquistas, perfil)? Não se foi relâmpago ou Sala entre contas da mesma conexão.
        $contaVitoria = !$salaLigadas && !($relampago && $res === 'vitorias');
        if ($conta) {
            missoes_registrar($uid, 'jogar');
            missoes_registrar($uid, 'rodadas', (int)($stats['rodadas'] ?? 0));
            missoes_registrar($uid, 'usar_golpe', (int)($stats['golpes'] ?? 0));
            missoes_registrar($uid, 'sinergia', (int)($stats['sinergia'] ?? 0));
        }
        if (empty($p['estado']['tutorial']) && empty($p['estado']['treino']) && $conta) {
            et_registrar_partida($uid, $p['estado'], $lado, $res === 'vitorias');
        }
        if ($res === 'vitorias' && $conta) {
            missoes_registrar($uid, 'vencer');
            if (in_array($p['modo'], ['ia', 'online'], true)) {
                missoes_registrar($uid, 'vencer_' . $p['modo']);
            }
            if ($p['modo'] === 'online' && empty($p['estado']['casual'])) {
                missoes_registrar($uid, 'vencer_ranqueado');
            }
            if (isset($p['estado']['historia']) && empty($p['estado']['historia']['crossover'])) {
                missoes_registrar($uid, 'vencer_historia');
            }
            if ($p['modo'] === 'ia' && $p['nivel_ia'] === 'dificil') {
                missoes_registrar($uid, 'vencer_dificil');
            }
        }
        $pontos = 0;
        $rq = 0;
        if ($p['modo'] === 'online' && !$casual && !$repetida) { // ranqueado
            $pontos = rq_pontos_partida($pontosAntes[$lado], $pontosAntes[3 - $lado], $res);
            $rq = 1;
        }
        $tut = 0;
        if (!empty($p['estado']['tutorial']) && $lado === 1 && $res === 'vitorias') { // tutorial: prêmio na 1ª vez
            $tut = tut_concluir($uid);
            $moedas += $tut;
        }
        $hist = null;
        $chefe = null;
        if (!empty($p['estado']['historia']['crossover']) && $lado === 1) { // chefe de evento: prêmios e fichas
            $chefe = cx_resultado($uid, $p['estado']['historia'], $res === 'vitorias', hist_estrelas($p['estado'], 1));
            $moedas += $chefe['moedas'] ?? 0;
            if (!$saiu) {
                cx_registrar_missoes($uid, (int)$p['estado']['historia']['crossover']['evento'], $res === 'vitorias');
            }
        } elseif (isset($p['estado']['historia']) && $lado === 1 && $res === 'vitorias') { // modo história: 1ª vitória na fase
            $hist = hist_vitoria($uid, $p['estado']['historia'], hist_estrelas($p['estado'], 1));
            $moedas += $hist['moedas'];
        }
        $soma = $contaVitoria ? "$res = $res + 1, " : ''; // vitória que não conta: só o resultado da partida muda
        db()->prepare("UPDATE usuarios SET {$soma}moedas = moedas + ?, pontos = GREATEST(0, pontos + ?), jogos_temporada = jogos_temporada + ? WHERE id = ?")
            ->execute([$moedas, $pontos, $rq, $uid]);
        if ($contaVitoria) {
            pf_registrar($uid, $p['estado'], $lado, $res, $p['modo'] === 'online' ? max(0, usuario($uid)['pontos']) : 0);
        }
        [$xp, $subiu, $moedasNivel, $xpIni] = $p['modo'] === 'sala' || $repetida || ($res === 'derrotas' && in_array($fim['motivo'], ['abandono', 'desistencia'], true))
            ? [0, 0, 0, 0] : xp_ganhar($uid, $res); // nível do jogador (+ bônus do Passe de Iniciante)
        // Passe da temporada: toda partida conta, menos Sala, Tutorial e desistência/abandono.
        $passe = $p['modo'] === 'sala' || $repetida || !empty($p['estado']['tutorial']) || ($res === 'derrotas' && in_array($fim['motivo'], ['abandono', 'desistencia'], true))
            ? null : ps_ganhar($uid, $res);
        $p['estado']['premios'][(string)$lado] = ['moedas' => $moedas, 'pontos' => $pontos]
            + ($repetida ? ['sem_premio' => 'Vocês já jogaram ' . (int)$anti['mesmo_rival_dia'] . ' vezes hoje um contra o outro: esta partida não vale prêmio.'] : [])
            + ($saiu && $fim['motivo'] === 'desistencia' ? ['sem_premio' => 'Quem desiste não ganha moedas.'] : []) + ($hist ? ['historia' => $hist] : []) + ($chefe ? ['chefe' => $chefe] : []) + ($dq ? ['destaque' => $dq] : []) + ($ev ? ['evento_tema' => $ev] : []) + (!empty($p['estado']['tutorial']) ? ['tutorial' => $tut] : [])
            + ($p['modo'] === 'online' && !$casual ? ['dif_rival' => $pontosAntes[3 - $lado] - $pontosAntes[$lado]] : [])
            + ($passe && $passe['pontos'] ? ['passe' => $passe] : [])
            + ($xpIni ? ['xp_iniciante' => $xpIni] : [])
            + ($res === 'vitorias' && $relampago ? ['nao_conta' => 'O rival saiu antes de ' . (int)($anti['rodadas_min_vitoria'] ?? 10) . ' rodadas: esta vitória não conta para missões, conquistas nem campeonato.'] : [])
            + ($salaLigadas ? ['nao_conta' => 'Sala entre contas da mesma conexão: a partida não conta para conquistas nem campeonato.'] : [])
            + ['xp' => $xp, 'nivel_subiu' => $subiu, 'moedas_nivel' => $moedasNivel, 'nivel' => xp_nivel((int)usuario($uid)['xp'])];
    }
    if ($p['j2'] !== null && !$relampago && !$salaLigadas && !partida_campeonato_repetido($p)) {
        campeonato_registrar((int)$p['j1'], (int)$p['j2'], (int)$fim['vencedor']);
    }
    if (isset($p['estado']['torneio'])) { // partida da chave do torneio de fim de semana
        tn_resultado($p['estado'], (int)$fim['vencedor']);
    }
    db()->prepare('UPDATE partidas SET recompensa_paga = 1 WHERE id = ?')->execute([$p['id']]);
    $p['recompensa_paga'] = 1;
}

/**
 * Online entre duas pessoas: já jogaram 'mesmo_rival_dia' partidas hoje uma contra a outra? Então esta não vale
 * moedas, pontos, XP nem missões (evita duas contas combinadas passando vitórias uma para a outra).
 */
function partida_rival_repetido(array $p): bool
{
    $max = (int)(config('antitrapaca')['mesmo_rival_dia'] ?? 0);
    if ($max <= 0 || $p['modo'] !== 'online' || $p['j2'] === null || isset($p['estado']['torneio'])) {
        return false;
    }
    $st = db()->prepare("SELECT COUNT(*) FROM partidas WHERE modo = 'online' AND id < ? AND criado_em >= CURDATE()
        AND ((j1 = ? AND j2 = ?) OR (j1 = ? AND j2 = ?))");
    $st->execute([$p['id'], $p['j1'], $p['j2'], $p['j2'], $p['j1']]);
    if ((int)$st->fetchColumn() < $max) {
        return false;
    }
    require_once __DIR__ . '/seguranca.php';
    seg_anotar('mesmo_rival', (int)$p['j1'], (int)$p['j2'], 'partida ' . $p['id']);
    return true;
}

/** As duas contas usaram a mesma conexão (provável mesmo dono)? lib/seguranca.php, config antitrapaca.dias_ligadas. */
function partida_contas_ligadas(int $a, int $b): bool
{
    require_once __DIR__ . '/seguranca.php';
    return seg_ligadas($a, $b);
}

/**
 * Campeonato: a mesma dupla só soma pontos em 'mesmo_rival_dia' partidas por dia, contando Online e Sala juntos
 * (sem isso, duas contas combinadas jogavam Salas sem parar para subir na tabela).
 */
function partida_campeonato_repetido(array $p): bool
{
    $max = (int)(config('antitrapaca')['mesmo_rival_dia'] ?? 0);
    if ($max <= 0 || $p['j2'] === null || isset($p['estado']['torneio'])) {
        return false;
    }
    $st = db()->prepare("SELECT COUNT(*) FROM partidas WHERE modo IN ('online', 'sala') AND id < ? AND criado_em >= CURDATE()
        AND ((j1 = ? AND j2 = ?) OR (j1 = ? AND j2 = ?))");
    $st->execute([$p['id'], $p['j1'], $p['j2'], $p['j2'], $p['j1']]);
    return (int)$st->fetchColumn() >= $max;
}

/** Resposta da partida do ponto de vista de um jogador. */
function partida_visao(array $p, int $uid): array
{
    $lado = partida_lado($p, $uid);
    $base = [
        'id' => (int)$p['id'],
        'modo' => $p['modo'],
        'nivel_ia' => $p['nivel_ia'],
        'status' => $p['status'],
        'versao' => (int)$p['versao'],
        'codigo_sala' => $p['codigo_sala'],
        'agora' => time(),
    ];
    if (!empty($p['estado']['casual'])) {
        $base['casual'] = true;
    }
    if (!empty($p['estado']['treino'])) {
        $base['treino'] = $p['estado']['treino'];
    }
    if (!empty($p['estado']['torneio'])) { // partida da chave do torneio
        $base['torneio'] = ['fase' => $p['estado']['torneio']['fase'], 'id' => $p['estado']['torneio']['id']];
    }
    $oponente = $lado === 1 ? $p['j2'] : $p['j1'];
    if ($oponente === null) {
        $niveis = ['facil' => 'fácil', 'normal' => 'normal', 'dificil' => 'difícil'];
        $base['oponente'] = $p['modo'] === 'ia' ? ['nome' => $p['estado']['historia']['nome'] ?? 'Computador (' . ($niveis[$p['nivel_ia']] ?? 'normal') . ')'] : null;
        if (partida_bot($p)) { // para o jogador, é um rival como outro qualquer
            $base['oponente'] = ['nome' => $p['estado']['bot']['nome'], 'pontos' => (int)$p['estado']['bot']['pontos']];
        }
        if (isset($p['estado']['historia'])) {
            $base['historia'] = $p['estado']['historia'];
        }
        if (!empty($p['estado']['treino'])) {
            $base['oponente'] = ['nome' => '🏋️ Deck de ' . $p['estado']['treino']['anime']];
        }
        if (!empty($p['estado']['tutorial'])) {
            $base['tutorial'] = true;
            $base['oponente'] = ['nome' => '🎓 Treinador'];
        }
    } else {
        $o = usuario((int)$oponente);
        $base['oponente'] = ['nome' => $o['nome'], 'pontos' => $o['pontos']];
    }
    if (in_array($p['modo'], ['online', 'sala'], true)) { // amigos: convites da sala e chat rápido (lib/amigos.php)
        require_once __DIR__ . '/amigos.php';
        if ($p['status'] === 'aguardando') {
            $base['convidados'] = am_convidados((int)$p['id']);
        } else {
            $base['chat'] = ['frases' => am_frases(), 'msgs' => chat_lista((int)$p['id'], $lado), 'pode' => chat_permitido($p)];
        }
    }
    if (!$p['estado'] || !isset($p['estado']['montes'])) {
        return $base;
    }
    $v = regras_visao($p['estado'], $lado, catalogo_partida(), regras_dados());
    // Visual: o fundo é a arena de quem está escolhendo o atributo (quem venceu a rodada anterior);
    // os versos são os de cada jogador.
    $minha = visual_arena_partida($uid, (int)$p['id'], (int)$v['rodada']);
    $dele = visual_arena_partida($oponente === null ? null : (int)$oponente, (int)$p['id'] + 7, (int)$v['rodada']);
    $v['visual'] = ['arena' => $v['minha_vez'] || !$dele ? $minha : $dele, 'arena_dono' => $v['minha_vez'] || !$dele ? 'eu' : 'ele',
        'arena_minha' => $minha, 'arena_dele' => $dele,
        'verso_meu' => visual_verso($uid), 'verso_dele' => partida_bot($p)
            ? (visual_itens('verso')[$p['estado']['bot']['verso']] ?? visual_verso(null)) : visual_verso($oponente === null ? null : (int)$oponente),
        'avatar_meu' => visual_avatar($uid), 'avatar_dele' => partida_avatar_rival($p, $oponente === null ? null : (int)$oponente)];
    if (isset($p['estado']['parimpar'])) {
        $pi = $p['estado']['parimpar'];
        $l = (string)$lado;
        $o = (string)(3 - $lado);
        $r = $pi['resultado'];
        $v['parimpar'] = ['pendente' => !$r, 'minha' => $pi['escolha'][$l], 'dele' => $pi['escolha'][$o],
            'meu_num' => $pi['num'][$l], 'dele_num' => $r ? $pi['num'][$o] : null, 'ja_jogou_dele' => $pi['num'][$o] !== null,
            'soma' => $r['soma'] ?? null, 'deu' => $r['deu'] ?? null, 'comeco' => $r ? ($r['vencedor'] === $lado ? 'eu' : 'ele') : null];
    }
    if ($v['fim'] && isset($p['estado']['premios'][(string)$lado])) {
        $v['fim']['premio'] = $p['estado']['premios'][(string)$lado];
    }
    return $base + ['jogo' => $v];
}

/** Abre a partida travada, avança o que for preciso, salva e devolve. */
function partida_atualizar(int $id, int $uid, ?callable $mudar = null): array
{
    return transacao(function () use ($id, $uid, $mudar) {
        $p = partida_carregar($id, true);
        $lado = partida_lado($p, $uid);
        $mudou = partida_avancar($p);
        if ($mudar) {
            $mudar($p, $lado);
            $mudou = true;
        }
        if ($mudou) {
            partida_premiar($p);
            partida_salvar($p);
            $p['versao'] = (int)$p['versao'] + 1;
            if ($p['estado']['fim']) {
                $p['status'] = 'fim';
            }
        }
        return partida_visao($p, $uid);
    });
}

/**
 * Trava de "partida nova" do jogador até o fim do pedido: dois pedidos de partida nova ao mesmo tempo esperam um
 * pelo outro, e o segundo já vê a partida do primeiro (partida_em_andamento). O MySQL solta a trava sozinho no fim.
 * Também tira o jogador da fila do Online.
 */
function partida_trava_nova(int $uid): void
{
    $st = db()->prepare('SELECT GET_LOCK(?, 5)');
    $st->execute(['cartas_nova_' . $uid]);
    if ((int)$st->fetchColumn() !== 1) {
        falhar('Já estamos abrindo uma partida para você. Espere um instante.', 429);
    }
    db()->prepare('DELETE FROM fila WHERE usuario_id = ?')->execute([$uid]);
}

function partida_em_andamento(int $uid): ?int
{
    $st = db()->prepare("SELECT id FROM partidas WHERE status IN ('andamento','aguardando') AND (j1 = ? OR j2 = ?) ORDER BY id DESC LIMIT 1");
    $st->execute([$uid, $uid]);
    $id = $st->fetchColumn();
    return $id ? (int)$id : null;
}

function deck_para_jogar(int $uid): array
{
    $d = deck($uid);
    $erro = validar_deck($d, colecao($uid));
    if ($erro) {
        falhar('Seu deck não está pronto: ' . $erro);
    }
    return $d;
}

/** Cria uma Sala (amistoso com código) e devolve o id da partida. */
function sala_criar(int $uid): int
{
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
    return (int)db()->lastInsertId();
}

/** Entra na Sala de outro jogador pelo código; começa a partida. Devolve o id. */
function sala_entrar(int $uid, string $codigo): int
{
    $codigo = strtoupper(trim($codigo));
    if (partida_em_andamento($uid)) {
        falhar('Você já tem uma partida em andamento.', 409);
    }
    $meu = deck_para_jogar($uid);
    return transacao(function ($pdo) use ($codigo, $uid, $meu) {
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
}

/** Avatar de quem está do outro lado: pessoa (o dela), rival automático (sorteado na fila), chefe/duelo da História (a carta) ou o computador. */
function partida_avatar_rival(array $p, ?int $oponente): array
{
    if ($oponente !== null) {
        return visual_avatar($oponente);
    }
    $e = $p['estado'] ?? [];
    if (!empty($e['bot'])) {
        $av = $e['bot']['avatar'] ?? null;
        if ($av === null) { // partidas de antes dos avatares: um grátis, fixo pelo nome
            $gratis = array_keys(array_filter(visual_itens('avatar'), fn($i) => $i['preco'] === 0));
            $av = $gratis ? $gratis[crc32((string)($e['bot']['nome'] ?? '')) % count($gratis)] : 'inicial';
        }
        if (str_starts_with((string)$av, 'carta:')) {
            return ['tipo' => 'carta', 'carta' => substr($av, 6)];
        }
        $it = visual_itens('avatar')[$av] ?? null;
        return $it ? ['tipo' => 'item'] + $it : ['tipo' => 'inicial'];
    }
    if (!empty($e['historia']['lider'])) {
        return ['tipo' => 'carta', 'carta' => (string)$e['historia']['lider']];
    }
    return visual_avatar(null);
}

