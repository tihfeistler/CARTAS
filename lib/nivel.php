<?php
// Nível do jogador (XP): toda partida que vale prêmio dá XP (Treino e Sala com amigo não dão).
// Subir de nível paga um pouco de moedas. Config 'xp'. Nível máximo 'max' (40): lá o XP para de contar.
declare(strict_types=1);

function xp_cfg(): array
{
    return (config('xp') ?? []) + ['vitorias' => 30, 'derrotas' => 10, 'empates' => 20, 'base' => 100, 'aumento' => 50, 'premio_nivel' => 100, 'max' => 40];
}

/** Do 1 para o 2 precisa de 'base' XP; cada nível seguinte pede 'aumento' a mais. */
function xp_nivel(int $xp): array
{
    $c = xp_cfg();
    $nivel = 1;
    $resto = max(0, $xp);
    $precisa = (int)$c['base'];
    $max = (int)$c['max'];
    while ($resto >= $precisa && $nivel < $max) {
        $resto -= $precisa;
        $nivel++;
        $precisa = (int)$c['base'] + (int)$c['aumento'] * ($nivel - 1);
    }
    if ($nivel >= $max) {
        return ['nivel' => $max, 'xp' => $xp, 'no_nivel' => 0, 'precisa' => 0, 'progresso' => 100, 'max' => true];
    }
    return ['nivel' => $nivel, 'xp' => $xp, 'no_nivel' => $resto, 'precisa' => $precisa, 'progresso' => (int)floor(100 * $resto / $precisa), 'max' => false];
}

/** XP total para chegar ao nível máximo. */
function xp_total_max(): int
{
    $c = xp_cfg();
    $t = 0;
    for ($n = 1; $n < (int)$c['max']; $n++) {
        $t += (int)$c['base'] + (int)$c['aumento'] * ($n - 1);
    }
    return $t;
}

/** Dá XP pelo resultado. Com o Passe de Iniciante aberto, abaixo do nível final, ganha 'bonus_xp' % a mais.
 *  Devolve [xp ganho, níveis subidos, moedas do prêmio de nível (já pagas), % de bônus do iniciante]. */
function xp_ganhar(int $uid, string $res): array
{
    $c = xp_cfg();
    $ganho = (int)($c[$res] ?? 0);
    if ($ganho <= 0) {
        return [0, 0, 0, 0];
    }
    require_once __DIR__ . '/iniciante.php';
    $bonus = in_bonus_xp($uid, xp_nivel((int)db()->query('SELECT xp FROM usuarios WHERE id = ' . $uid)->fetchColumn())['nivel']);
    if ($bonus > 0) {
        $ganho = (int)round($ganho * (1 + $bonus / 100));
    }
    $r = xp_somar($uid, $ganho);
    return [$r[0], $r[1], $r[2], $r[0] > 0 ? $bonus : 0];
}

/** Soma XP (partida, missão do Passe de Iniciante...). No nível máximo o XP para de contar.
 *  Devolve [xp ganho, níveis subidos, moedas do prêmio de nível] (moedas já pagas). */
function xp_somar(int $uid, int $ganho): array
{
    $c = xp_cfg();
    if ($ganho <= 0) {
        return [0, 0, 0];
    }
    $xp = (int)db()->query('SELECT xp FROM usuarios WHERE id = ' . $uid)->fetchColumn();
    $teto = xp_total_max();
    $ganho = min($ganho, max(0, $teto - $xp));   // no nível máximo o XP para de contar
    if ($ganho <= 0) {
        return [0, 0, 0];
    }
    $antes = xp_nivel($xp)['nivel'];
    db()->prepare('UPDATE usuarios SET xp = xp + ? WHERE id = ?')->execute([$ganho, $uid]);
    $depois = xp_nivel((int)db()->query('SELECT xp FROM usuarios WHERE id = ' . $uid)->fetchColumn())['nivel'];
    $subiu = $depois - $antes;
    $moedas = $subiu * (int)$c['premio_nivel'];
    if ($moedas > 0) {
        db()->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$moedas, $uid]);
    }
    return [$ganho, $subiu, $moedas];
}
