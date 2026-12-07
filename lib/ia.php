<?php
// Oponente controlado pelo computador. Vê só a própria carta, como um jogador
// (a não ser que use Espiar, como qualquer jogador pode).
declare(strict_types=1);

/**
 * Atributo mais forte da carta (comparado com todo o catálogo), com erros conforme o nível.
 * fácil: muitas vezes aleatório; normal: quase sempre o mais forte; difícil: sempre o mais forte.
 * $percentil é uma função (atributo, valor) => 0..1.
 */
function ia_escolher(array $carta, array $atributos, string $nivel, callable $percentil): string
{
    $notas = ia_notas($carta, $atributos, $percentil);
    $ids = array_keys($notas);
    if ($nivel === 'facil') {
        return random_int(1, 100) <= 40 ? $ids[0] : $ids[random_int(0, count($ids) - 1)];
    }
    if ($nivel === 'normal') {
        return random_int(1, 100) <= 80 || count($ids) < 2 ? $ids[0] : $ids[1];
    }
    return $ids[0];
}

function ia_notas(array $carta, array $atributos, callable $percentil): array
{
    $notas = [];
    foreach ($atributos as $a) {
        $notas[$a['id']] = $percentil($a['id'], (float)$carta['valores'][$a['id']]);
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
    if ($hab['id'] === 'trocar') {
        return $melhor < 0.45;
    }
    return true; // espiar: sempre vale a pena para quem pensa
}

/**
 * Escolhe atributo e se usa a habilidade "jogada". Se espiou, conhece a carta do rival
 * e procura um atributo que vença (de preferência sem gastar a habilidade).
 * Devolve [atributo, usarHabilidade].
 */
function ia_decidir(array $minha, ?array $dele, ?array $hab, array $atributos, string $nivel, callable $percentil, array $d): array
{
    $podeHab = $hab && $hab['quando'] === 'jogada';
    if ($dele) {
        $mods = fn($com) => ['2' => $com ? ia_mods($hab['id']) : [], '1' => []];
        foreach ([false, true] as $com) {
            if ($com && !$podeHab) {
                continue;
            }
            $melhor = null;
            foreach (ia_notas($minha, $atributos, $percentil) as $id => $nota) {
                $a = array_values(array_filter($atributos, fn($x) => $x['id'] === $id))[0];
                // A IA é sempre o lado 2 aqui.
                $r = regras_comparar($dele, $minha, $a, $d, $mods($com));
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
        return [array_key_first(ia_notas($minha, $atributos, $percentil)), $podeHab && $hab['id'] === 'escudo'];
    }
    $atrib = ia_escolher($minha, $atributos, $nivel, $percentil);
    if (!$podeHab) {
        return [$atrib, false];
    }
    if ($nivel === 'facil') {
        return [$atrib, random_int(1, 100) <= 15];
    }
    $nota = $percentil($atrib, (float)$minha['valores'][$atrib]);
    $usar = match ($hab['id']) {
        'dobro' => $nota >= 0.4,
        'furia' => $nota >= 0.35 && $nota <= 0.9,
        'escudo' => $nota < 0.5,
        'foco' => random_int(1, 100) <= 40,
        default => false,
    };
    return [$atrib, $usar];
}

function ia_mods(string $hab): array
{
    return match ($hab) {
        'furia' => ['mult' => MULT_HABILIDADE['furia']],
        'dobro' => ['mult' => MULT_HABILIDADE['dobro']],
        'foco' => ['foco' => true],
        default => [],
    };
}
