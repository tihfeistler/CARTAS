<?php
// Grupos (organizações) das cartas: Akatsuki, Kage, Vila da Folha, Bando do Chapéu de Palha...
// Uma carta pode ter vários. Servem para a sinergia de grupo (somada à do anime, com teto) e para os álbuns.
// Base: data/grupos.json (grupo => ids de personagem, vale para todas as versões; id de versão vale só para ela; "!id" tira a versão). O painel troca por carta (tabela carta_tags).

/** Limpa uma lista de grupos: sem repetidos, sem vazios, até 6 por carta, até 40 letras cada. */
function gr_limpar($tags): array
{
    if (is_string($tags)) {
        $tags = explode(',', $tags);
    }
    $r = [];
    foreach ((array)$tags as $t) {
        $t = mb_substr(trim(preg_replace('/\s+/', ' ', (string)$t)), 0, 40);
        if ($t !== '' && !in_array(mb_strtolower($t), array_map('mb_strtolower', $r), true)) {
            $r[] = $t;
        }
    }
    return array_slice($r, 0, 6);
}

/** Troca os grupos das cartas. $modo: 'trocar' (a lista nova), 'somar' (acrescenta) ou 'tirar'. Guarda para o instalar.php. */
function gr_definir(array $ids, $tags, string $modo = 'trocar'): int
{
    $tags = gr_limpar($tags);
    return transacao(function ($pdo) use ($ids, $tags, $modo) {
        $le = $pdo->prepare('SELECT tags FROM cartas WHERE id = ?');
        $gr = $pdo->prepare('UPDATE cartas SET tags = ? WHERE id = ?');
        $sv = $pdo->prepare('INSERT INTO carta_tags (carta_id, tags) VALUES (?, ?) ON DUPLICATE KEY UPDATE tags = VALUES(tags)');
        $n = 0;
        foreach (array_unique(array_map('strval', $ids)) as $id) {
            $le->execute([$id]);
            $atual = $le->fetchColumn();
            if ($atual === false) {
                continue;
            }
            $lista = json_decode((string)$atual, true) ?: [];
            $novo = match ($modo) {
                'somar' => gr_limpar(array_merge($lista, $tags)),
                'tirar' => array_values(array_filter($lista, fn($t) => !in_array(mb_strtolower($t), array_map('mb_strtolower', $tags), true))),
                default => $tags,
            };
            $j = json_encode($novo, JSON_UNESCAPED_UNICODE);
            $gr->execute([$j, $id]);
            $sv->execute([$id, $j]);
            $n++;
        }
        return $n;
    });
}

/** Todos os grupos em uso, com quantas cartas cada um tem. */
function gr_lista(): array
{
    $n = [];
    foreach (catalogo() as $c) {
        foreach ($c['tags'] as $t) {
            $n[$t] = ($n[$t] ?? 0) + 1;
        }
    }
    ksort($n, SORT_NATURAL | SORT_FLAG_CASE);
    return $n;
}
