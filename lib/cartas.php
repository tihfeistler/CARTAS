<?php
// Catálogo de cartas, coleção do jogador e sorteio de pacotes.
declare(strict_types=1);

const RARIDADES = ['comum', 'incomum', 'rara', 'epica', 'lendaria'];

function atributos(): array
{
    static $a = null;
    if ($a === null) {
        $a = db()->query('SELECT id, nome, unidade, maior_vence FROM atributos ORDER BY ordem')->fetchAll();
        foreach ($a as &$x) {
            $x['maior_vence'] = (bool)$x['maior_vence'];
        }
    }
    return $a;
}

// Todas as cartas ativas, indexadas por id.
function catalogo(): array
{
    static $c = null;
    if ($c === null) {
        $c = [];
        foreach (db()->query('SELECT * FROM cartas WHERE ativa = 1 ORDER BY grupo, CAST(codigo AS UNSIGNED)') as $r) {
            $c[$r['id']] = formatar_carta($r);
        }
    }
    return $c;
}

require_once __DIR__ . '/regras.php';

// Elementos, efeitos das habilidades e energia (vêm direto de data/cartas.json).
function regras_dados(): array
{
    static $d = null;
    if ($d === null) {
        $j = json_decode(file_get_contents(__DIR__ . '/../data/cartas.json'), true);
        $d = [
            'elementos' => array_column($j['elementos'] ?? [], null, 'id'),
            'bonus_elemento' => (int)($j['bonus_elemento'] ?? 10),
            'efeitos' => array_column($j['efeitos'] ?? [], null, 'id'),
            'energia' => $j['energia'] ?? ['inicial' => 1, 'por_rodada' => 1, 'maximo' => 5],
        ];
    }
    return $d;
}

// Imagem do personagem: arquivo em img/cartas/<id>.(png|jpg|jpeg|webp) ou endereço salvo
// em img/imagens.json (pela ferramenta imagens.html). Sem imagem, a carta usa a arte gerada.
function imagem_carta(string $id): ?string
{
    static $urls = null;
    $dir = __DIR__ . '/../img/cartas/';
    foreach (['png', 'jpg', 'jpeg', 'webp'] as $ext) {
        if (is_file($dir . $id . '.' . $ext)) {
            return 'img/cartas/' . $id . '.' . $ext . '?v=' . filemtime($dir . $id . '.' . $ext);
        }
    }
    if ($urls === null) {
        $f = __DIR__ . '/../img/imagens.json';
        $urls = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
    }
    $u = $urls[$id] ?? null;
    return is_string($u) && preg_match('#^https://#', $u) ? $u : null;
}

function formatar_carta(array $r): array
{
    return [
        'id' => $r['id'],
        'codigo' => $r['codigo'],
        'grupo' => $r['grupo'],
        'nome' => $r['nome'],
        'versao' => $r['versao'] ?? null,
        'personagem' => $r['personagem'] ?? $r['id'],
        'titulo' => $r['titulo'],
        'raridade' => $r['raridade'],
        'mestra' => (bool)$r['mestra'],
        'descricao' => $r['descricao'],
        'elemento' => $r['elemento'] ?? null,
        'habilidade' => !empty($r['habilidade']) ? regras_hab_carta(json_decode($r['habilidade'], true), regras_dados()) : null,
        'busca' => $r['busca'] ?? null,
        'wiki' => $r['wiki'] ?? null,
        'imagem' => imagem_carta($r['id']),
        'visual' => $r['visual'] ? json_decode($r['visual'], true) : null,
        'valores' => json_decode($r['valores'], true),
    ];
}

function colecao(int $uid): array
{
    $st = db()->prepare('SELECT carta_id, quantidade FROM colecao WHERE usuario_id = ?');
    $st->execute([$uid]);
    $r = [];
    foreach ($st as $l) {
        $r[$l['carta_id']] = (int)$l['quantidade'];
    }
    return $r;
}

function dar_carta(int $uid, string $cartaId, int $qtd = 1): void
{
    db()->prepare('INSERT INTO colecao (usuario_id, carta_id, quantidade) VALUES (?, ?, ?)
                   ON DUPLICATE KEY UPDATE quantidade = quantidade + VALUES(quantidade)')
        ->execute([$uid, $cartaId, $qtd]);
}

function deck(int $uid): array
{
    $st = db()->prepare('SELECT cartas FROM decks WHERE usuario_id = ?');
    $st->execute([$uid]);
    $d = $st->fetchColumn();
    return $d ? json_decode($d, true) : [];
}

// Confere se o deck é válido para a coleção do jogador; devolve a mensagem de erro ou null.
function validar_deck(array $ids, array $colecao): ?string
{
    $cat = catalogo();
    $tam = (int)config('tamanho_deck');
    if (count($ids) !== $tam) {
        return "O deck precisa ter exatamente $tam cartas.";
    }
    $usadas = array_count_values($ids);
    $mestras = 0;
    foreach ($usadas as $id => $n) {
        if (!isset($cat[$id])) {
            return 'Carta desconhecida no deck.';
        }
        if ($n > 1) {
            return 'Cada carta só pode entrar uma vez no deck.';
        }
        if (($colecao[$id] ?? 0) < 1) {
            return "Você não tem a carta {$cat[$id]['nome']}.";
        }
        $mestras += $cat[$id]['mestra'] ? 1 : 0;
    }
    if ($mestras > (int)config('max_mestras_deck')) {
        return 'Só cabe ' . config('max_mestras_deck') . ' carta Mestra por deck.';
    }
    return null;
}

// Monta automaticamente o melhor deck possível com a coleção (soma dos atributos normalizados).
function deck_automatico(array $colecao): array
{
    $cat = catalogo();
    $forca = [];
    foreach (array_keys($colecao) as $id) {
        if (isset($cat[$id])) {
            $forca[$id] = poder_carta($cat[$id]);
        }
    }
    arsort($forca);
    $deck = [];
    $mestras = 0;
    foreach (array_keys($forca) as $id) {
        if ($cat[$id]['mestra']) {
            if ($mestras >= (int)config('max_mestras_deck')) {
                continue;
            }
            $mestras++;
        }
        $deck[] = $id;
        if (count($deck) === (int)config('tamanho_deck')) {
            break;
        }
    }
    return $deck;
}

// Faixa (mínimo/máximo) de cada atributo no catálogo, para comparar cartas e para a IA.
function faixas(): array
{
    static $f = null;
    if ($f === null) {
        $f = [];
        foreach (atributos() as $a) {
            $vals = array_map(fn($c) => (float)$c['valores'][$a['id']], catalogo());
            sort($vals);
            $f[$a['id']] = $vals;
        }
    }
    return $f;
}

// Percentil (0..1) de um valor dentro do catálogo, já invertido quando menor vence.
function percentil(string $atrib, float $valor): float
{
    $vals = faixas()[$atrib];
    $n = count($vals);
    if ($n < 2) {
        return 0.5;
    }
    $abaixo = 0;
    $iguais = 0;
    foreach ($vals as $v) {
        if ($v < $valor) {
            $abaixo++;
        } elseif ($v == $valor) {
            $iguais++;
        }
    }
    $p = ($abaixo + ($iguais - 1) / 2) / ($n - 1);
    foreach (atributos() as $a) {
        if ($a['id'] === $atrib && !$a['maior_vence']) {
            $p = 1 - $p;
        }
    }
    return max(0.0, min(1.0, $p));
}

function poder_carta(array $c): float
{
    $s = 0.0;
    foreach (atributos() as $a) {
        $s += percentil($a['id'], (float)$c['valores'][$a['id']]);
    }
    return $s + ($c['mestra'] ? 2 : 0);
}

function sortear_raridade(array $chances): string
{
    $total = array_sum($chances);
    $r = random_int(1, max(1, (int)round($total * 100))) / 100;
    foreach ($chances as $rar => $p) {
        $r -= $p;
        if ($r <= 0) {
            return $rar;
        }
    }
    return array_key_last($chances);
}

function sortear_carta(string $raridade): string
{
    $ids = [];
    foreach (catalogo() as $c) {
        if ($c['raridade'] === $raridade) {
            $ids[] = $c['id'];
        }
    }
    if (!$ids) { // raridade sem cartas: cai para a anterior
        $i = array_search($raridade, RARIDADES, true);
        return sortear_carta(RARIDADES[max(0, $i - 1)]);
    }
    return $ids[random_int(0, count($ids) - 1)];
}

// Sorteia as cartas de um pacote, respeitando a raridade mínima garantida.
function sortear_pacote(array $pacote): array
{
    $chances = $pacote['chances'];
    $rars = [];
    for ($i = 0; $i < $pacote['qtd_cartas']; $i++) {
        $rars[] = sortear_raridade($chances);
    }
    if (!empty($pacote['garantia'])) {
        $min = array_search($pacote['garantia'], RARIDADES, true);
        $tem = false;
        foreach ($rars as $r) {
            $tem = $tem || array_search($r, RARIDADES, true) >= $min;
        }
        if (!$tem) {
            $acima = array_filter($chances, fn($p, $r) => array_search($r, RARIDADES, true) >= $min, ARRAY_FILTER_USE_BOTH);
            $rars[count($rars) - 1] = sortear_raridade($acima ?: [$pacote['garantia'] => 1]);
        }
    }
    return array_map('sortear_carta', $rars);
}
