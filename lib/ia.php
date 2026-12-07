<?php
// Oponente controlado pelo computador. Vê só a própria carta, como um jogador
// (a não ser que use Espiar, como qualquer jogador pode).
declare(strict_types=1);

/**
 * Atributo mais forte da carta (comparado com todo o catálogo), com erros conforme o nível.
 * fácil: muitas vezes aleatório; normal: quase sempre o mais forte; difícil: sempre o mais forte.
 * $percentil é uma função (atributo, valor) => 0..1.
 */
function ia_escolher(array $carta, array $atributos, string $nivel, callable $percentil, ?array $arena = null): string
{
    $notas = ia_notas($carta, $atributos, $percentil, $nivel === 'facil' ? null : $arena);
    $ids = array_keys($notas);
    if ($nivel === 'facil') {
        return random_int(1, 100) <= 40 ? $ids[0] : $ids[random_int(0, count($ids) - 1)];
    }
    if ($nivel === 'normal') {
        return random_int(1, 100) <= 80 || count($ids) < 2 ? $ids[0] : $ids[1];
    }
    return $ids[0];
}

/** $arena = [atributo, bônus %]: o atributo da arena vale mais para quem escolhe. */
function ia_notas(array $carta, array $atributos, callable $percentil, ?array $arena = null): array
{
    $notas = [];
    foreach ($atributos as $a) {
        $v = (float)$carta['valores'][$a['id']];
        if ($arena && $arena[0] === $a['id']) {
            $v *= 1 + $arena[1] / 100;
        }
        $notas[$a['id']] = $percentil($a['id'], $v);
    }
    arsort($notas);
    return $notas;
}

/** Decide se usa a habilidade "antes" (espiar/trocar) da carta atual. */
function ia_quer_antes(array $hab, array $carta, array $atributos, string $nivel, callable $percentil): bool
{
    if ($nivel === 'facil') {
        return random_int(1, 100) <= 20;
    }
    $melhor = max(ia_notas($carta, $atributos, $percentil));
    if ($hab['efeito'] === 'trocar') {
        return $melhor < 0.45;
    }
    return true; // espiar: sempre vale a pena para quem pensa
}

/**
 * Escolhe atributo e se usa a habilidade "jogada". Se espiou, conhece a carta do rival
 * e procura um atributo que vença (de preferência sem gastar a habilidade).
 * Devolve [atributo, usarHabilidade].
 */
function ia_decidir(array $minha, ?array $dele, ?array $hab, array $atributos, string $nivel, callable $percentil, array $d,
    ?array $arena = null, ?callable $extras = null): array
{
    $podeHab = $hab && $hab['quando'] === 'jogada';
    if ($dele) {
        $mods = function ($com, $atrib) use ($hab, $extras) {
            $x = $extras ? $extras($atrib) : ['1' => [], '2' => []];
            return ['2' => ($com ? regras_mods_hab($hab) : []) + ['extras' => $x['2']], '1' => ['extras' => $x['1']]];
        };
        foreach ([false, true] as $com) {
            if ($com && !$podeHab) {
                continue;
            }
            $melhor = null;
            foreach (ia_notas($minha, $atributos, $percentil, $arena) as $id => $nota) {
                $a = array_values(array_filter($atributos, fn($x) => $x['id'] === $id))[0];
                // A IA é sempre o lado 2 aqui.
                $r = regras_comparar($dele, $minha, $a, $d, $mods($com, $id));
                if ($r['vencedor'] === 2) {
                    $melhor = $id;
                    break;
                }
            }
            if ($melhor) {
                return [$melhor, $com];
            }
        }
        // Não dá para vencer: guarda a carta com escudo se tiver.
        return [array_key_first(ia_notas($minha, $atributos, $percentil, $arena)), $podeHab && $hab['efeito'] === 'escudo'];
    }
    $atrib = ia_escolher($minha, $atributos, $nivel, $percentil, $arena);
    if (!$podeHab) {
        return [$atrib, false];
    }
    if ($nivel === 'facil') {
        return [$atrib, random_int(1, 100) <= 15];
    }
    $nota = $percentil($atrib, (float)$minha['valores'][$atrib]);
    $usar = match ($hab['efeito']) {
        'bonus' => $hab['valor'] >= 50 ? $nota >= 0.4 : ($nota >= 0.35 && $nota <= 0.9),
        'escudo' => $nota < 0.5,
        'foco' => random_int(1, 100) <= 40,
        default => false,
    };
    return [$atrib, $usar];
}
