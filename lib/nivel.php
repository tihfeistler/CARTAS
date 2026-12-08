<?php
// Nível do jogador (XP): toda partida que vale prêmio dá XP (Treino e Sala com amigo não dão).
// Subir de nível paga um pouco de moedas. Config 'xp'.
declare(strict_types=1);

function xp_cfg(): array
{
    return (config('xp') ?? []) + ['vitorias' => 30, 'derrotas' => 10, 'empates' => 20, 'base' => 100, 'aumento' => 50, 'premio_nivel' => 100];
}

/** Do 1 para o 2 precisa de 'base' XP; cada nível seguinte pede 'aumento' a mais. */
function xp_nivel(int $xp): array
{
    $c = xp_cfg();
    $nivel = 1;
    $resto = max(0, $xp);
    $precisa = (int)$c['base'];
    while ($resto >= $precisa) {
        $resto -= $precisa;
        $nivel++;
        $precisa = (int)$c['base'] + (int)$c['aumento'] * ($nivel - 1);
    }
    return ['nivel' => $nivel, 'xp' => $xp, 'no_nivel' => $resto, 'precisa' => $precisa, 'progresso' => (int)floor(100 * $resto / $precisa)];
}

/** Dá XP pelo resultado. Devolve [xp ganho, níveis subidos, moedas do prêmio de nível] (moedas já pagas). */
function xp_ganhar(int $uid, string $res): array
{
    $c = xp_cfg();
    $ganho = (int)($c[$res] ?? 0);
    if ($ganho <= 0) {
        return [0, 0, 0];
    }
    $antes = xp_nivel((int)db()->query('SELECT xp FROM usuarios WHERE id = ' . $uid)->fetchColumn())['nivel'];
    db()->prepare('UPDATE usuarios SET xp = xp + ? WHERE id = ?')->execute([$ganho, $uid]);
    $depois = xp_nivel((int)db()->query('SELECT xp FROM usuarios WHERE id = ' . $uid)->fetchColumn())['nivel'];
    $subiu = $depois - $antes;
    $moedas = $subiu * (int)$c['premio_nivel'];
    if ($moedas > 0) {
        db()->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$moedas, $uid]);
    }
    return [$ganho, $subiu, $moedas];
}
