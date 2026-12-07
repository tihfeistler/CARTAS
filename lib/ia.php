<?php
// Oponente controlado pelo computador. Vê só a própria carta, como um jogador.
declare(strict_types=1);

/**
 * Escolhe um atributo para a carta da IA.
 * fácil: muitas vezes aleatório; normal: quase sempre o atributo mais forte
 * da carta (comparado com todo o catálogo); difícil: sempre o mais forte.
 * $percentil é uma função (atributo, valor) => 0..1.
 */
function ia_escolher(array $carta, array $atributos, string $nivel, callable $percentil): string
{
    $notas = [];
    foreach ($atributos as $a) {
        $notas[$a['id']] = $percentil($a['id'], (float)$carta['valores'][$a['id']]);
    }
    arsort($notas);
    $ids = array_keys($notas);
    if ($nivel === 'facil') {
        return random_int(1, 100) <= 40 ? $ids[0] : $ids[random_int(0, count($ids) - 1)];
    }
    if ($nivel === 'normal') {
        // Às vezes erra e pega o segundo melhor.
        return random_int(1, 100) <= 80 || count($ids) < 2 ? $ids[0] : $ids[1];
    }
    return $ids[0];
}
