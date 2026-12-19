<?php
// Catálogo de cartas, coleção do jogador e sorteio de pacotes.
declare(strict_types=1);

const RARIDADES = ['comum', 'incomum', 'rara', 'epica', 'lendaria', 'mitica', 'divina'];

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
        // partes (animes) com lançamento marcado para depois ficam de fora até a data
        foreach (db()->query('SELECT * FROM cartas WHERE ativa = 1 AND titulo NOT IN (SELECT nome FROM animes WHERE lancamento IS NOT NULL AND lancamento > NOW())
            ORDER BY grupo, CAST(codigo AS UNSIGNED)') as $r) {
            $c[$r['id']] = formatar_carta($r);
        }
    }
    return $c;
}

/**
 * Cartas que podem sair por sorte (pacotes, computador, História, prêmios sorteados, álbuns): o catálogo sem as
 * exclusivas de evento, que só chegam pelo próprio evento (chefe, loja do evento, missão ou prêmio final).
 */
function catalogo_sorteio(): array
{
    static $c = null;
    return $c ??= array_filter(catalogo(), fn($x) => !$x['exclusiva']);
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
            'bonus_elemento' => regras_pct($j['bonus_elemento'] ?? 1.5),
            'efeitos' => array_column($j['efeitos'] ?? [], null, 'id'),
            'energia' => $j['energia'] ?? ['inicial' => 1, 'por_rodada' => 1, 'maximo' => 5],
            // Estrelas e energia vêm do config.php.
            'bonus_estrela' => (float)(config('bonus_estrela') ?? 0.6),
            'golpe_max' => regras_pct(config('golpe_max') ?? 3),
            'energia_cada' => (int)(config('energia_cada') ?? 1),
            'energia_sequencia' => (int)(config('energia_sequencia') ?? 0),
            'sinergia_teto' => min((int)REGRAS_BONUS_MAX, (int)(config('sinergia_teto') ?? 3)),
            'seg_resultado' => (int)(config('seg_resultado') ?? 5),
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
    if ($urls === null) {
        $f = __DIR__ . '/../img/imagens.json';
        $urls = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
    }
    $baixada = imagens_baixadas()[$id] ?? null;
    // arquivo baixado de um endereço antigo (a imagem foi trocada e ainda não baixou): usa o endereço novo
    $velha = $baixada !== null && isset($urls[$id]) && $urls[$id] !== $baixada;
    foreach (['png', 'jpg', 'jpeg', 'webp'] as $ext) {
        if (!$velha && is_file($dir . $id . '.' . $ext)) {
            return 'img/cartas/' . $id . '.' . $ext . '?v=' . filemtime($dir . $id . '.' . $ext);
        }
    }
    $u = $urls[$id] ?? null;
    return is_string($u) && preg_match('#^https://#', $u) ? $u : null;
}

// ---------- Miniaturas (celular e cartas pequenas) ----------
// A imagem da carta tem ~680x800 e 50 a 400 KB; numa grade da Coleção isso pesa dezenas de MB no celular.
// A miniatura (largura MINI_LARGURA, webp) fica em img/cartas/mini/<id>.webp e é criada na primeira vez que alguém
// a pede (api/mini.php) ou pelo instalar.php. Sem a extensão GD do PHP, o jogo segue usando a imagem normal.
const MINI_LARGURA = 300;

function imagem_arquivo(string $id): ?string
{
    $dir = __DIR__ . '/../img/cartas/';
    $img = imagem_carta($id);
    if ($img === null || strncmp($img, 'img/cartas/', 11) !== 0) return null;
    $arq = $dir . basename(strtok(substr($img, 11), '?'));
    return is_file($arq) ? $arq : null;
}

function mini_suportado(): bool
{
    return function_exists('imagewebp') && function_exists('imagecreatetruecolor');
}

function imagem_mini(string $id): ?string
{
    if (!($orig = imagem_arquivo($id))) return null;
    $mini = __DIR__ . '/../img/cartas/mini/' . $id . '.webp';
    if (is_file($mini) && filemtime($mini) >= filemtime($orig)) return 'img/cartas/mini/' . $id . '.webp?v=' . filemtime($mini);
    // sem GD, as miniaturas são feitas pelo navegador do admin (miniaturas.html); até lá, a imagem normal
    return mini_suportado() ? 'api/mini.php?id=' . rawurlencode($id) . '&v=' . filemtime($orig) : null;
}

/** Cartas com imagem na pasta e sem miniatura atualizada: [{id, imagem}] (miniaturas.html). */
function imagem_mini_faltam(): array
{
    $r = [];
    foreach (db()->query('SELECT id FROM cartas')->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $u = imagem_mini($id);
        if (($u === null || strncmp($u, 'api/', 4) === 0) && imagem_arquivo($id)) $r[] = ['id' => $id, 'imagem' => imagem_carta($id)];
    }
    return $r;
}

/** Grava a miniatura feita no navegador (webp). */
function imagem_mini_guardar(string $id, string $bytes): void
{
    if (!preg_match('/^[a-z0-9-]{1,40}$/', $id) || !imagem_arquivo($id)) throw new RuntimeException('carta sem imagem');
    if (strlen($bytes) > 300000 || substr($bytes, 0, 4) !== 'RIFF' || substr($bytes, 8, 4) !== 'WEBP') throw new RuntimeException('miniatura inválida');
    $dir = __DIR__ . '/../img/cartas/mini/';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    if (file_put_contents($dir . $id . '.webp', $bytes) === false) throw new RuntimeException('não deu para gravar');
}

/** Cria (ou refaz, se a imagem mudou) a miniatura. Devolve o caminho do arquivo ou null se não deu. */
function imagem_mini_gerar(string $id): ?string
{
    if (!mini_suportado() || !preg_match('/^[a-z0-9-]+$/', $id) || !($orig = imagem_arquivo($id))) return null;
    $dir = __DIR__ . '/../img/cartas/mini/';
    $mini = $dir . $id . '.webp';
    if (is_file($mini) && filemtime($mini) >= filemtime($orig)) return $mini;
    $dados = @file_get_contents($orig);
    $im = $dados !== false ? @imagecreatefromstring($dados) : false; // png, jpg e webp
    if (!$im) return null;
    [$w, $h] = [imagesx($im), imagesy($im)];
    if ($w > MINI_LARGURA) {
        $nh = (int)round($h * MINI_LARGURA / $w);
        $novo = imagecreatetruecolor(MINI_LARGURA, $nh);
        imagealphablending($novo, false);
        imagesavealpha($novo, true);
        imagecopyresampled($novo, $im, 0, 0, 0, 0, MINI_LARGURA, $nh, $w, $h);
        imagedestroy($im);
        $im = $novo;
    }
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $tmp = $mini . '.' . getmypid() . '.tmp';
    $ok = @imagewebp($im, $tmp, 72);
    imagedestroy($im);
    if (!$ok || !@rename($tmp, $mini)) { @unlink($tmp); return null; }
    return $mini;
}

/** instalar.php: cria as miniaturas que faltam, até $segundos (as que sobrarem são criadas quando alguém abrir). */
function imagem_mini_todas(int $segundos = 20): array
{
    $fim = microtime(true) + $segundos;
    $feitas = 0; $faltam = 0;
    if (!mini_suportado()) return ['suportado' => false, 'feitas' => 0, 'faltam' => 0];
    foreach (db()->query('SELECT id FROM cartas')->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $u = imagem_mini($id);
        if ($u === null || strncmp($u, 'api/', 4) !== 0) continue;
        if (microtime(true) > $fim) { $faltam++; continue; }
        imagem_mini_gerar($id) ? $feitas++ : $faltam++;
    }
    return ['suportado' => true, 'feitas' => $feitas, 'faltam' => $faltam];
}

/**
 * Baixa a imagem de um endereço https para img/cartas/<id>.<ext>, para o jogo não depender do link.
 * Guarda em img/cartas/baixadas.json de onde veio cada arquivo. Devolve o caminho ou lança erro.
 */
function imagem_baixar(string $id, string $url): string
{
    if (!preg_match('/^[a-z0-9-]+$/', $id) || !preg_match('#^https://[^\s"<>]+$#', $url)) {
        throw new RuntimeException('endereço inválido');
    }
    $ch = curl_init($url);
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_TIMEOUT => 25,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'DueloDeCartas/1.0 (jogo local)'];
    // XAMPP no Windows: o PHP às vezes não acha os certificados; usa o pacote que vem com o Apache do XAMPP.
    if (!ini_get('curl.cainfo')) {
        foreach ([__DIR__ . '/../../../apache/bin/curl-ca-bundle.crt', 'C:/xampp/apache/bin/curl-ca-bundle.crt'] as $ca) {
            if (is_file($ca)) {
                $opt[CURLOPT_CAINFO] = $ca;
                break;
            }
        }
    }
    curl_setopt_array($ch, $opt);
    $dados = curl_exec($ch);
    $tipo = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    $cod = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $erro = curl_error($ch);
    curl_close($ch);
    if ($dados === false || $cod !== 200) {
        throw new RuntimeException($erro ?: "HTTP $cod");
    }
    return imagem_guardar($id, $url, $dados, $tipo);
}

/** Grava os bytes de uma imagem (baixada pelo servidor ou enviada pelo navegador) em img/cartas/. */
function imagem_guardar(string $id, string $url, string $dados, string $tipo): string
{
    if (!preg_match('/^[a-z0-9-]+$/', $id)) {
        throw new RuntimeException('id inválido');
    }
    if (strlen($dados) > 8 * 1024 * 1024) {
        throw new RuntimeException('imagem grande demais');
    }
    $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][strtolower(trim(explode(';', $tipo)[0]))] ?? null;
    if (!$ext || @getimagesizefromstring($dados) === false) {
        throw new RuntimeException('não é uma imagem (' . $tipo . ')');
    }
    $dir = __DIR__ . '/../img/cartas/';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    foreach (['png', 'jpg', 'jpeg', 'webp'] as $e) {
        if (is_file($dir . $id . '.' . $e)) {
            unlink($dir . $id . '.' . $e);
        }
    }
    file_put_contents($dir . $id . '.' . $ext, $dados);
    $reg = is_file($dir . 'baixadas.json') ? (json_decode((string)file_get_contents($dir . 'baixadas.json'), true) ?: []) : [];
    $reg[$id] = $url;
    file_put_contents($dir . 'baixadas.json', json_encode($reg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    return 'img/cartas/' . $id . '.' . $ext;
}

/** Lista {id: endereço} das imagens já baixadas para a pasta do jogo. */
function imagens_baixadas(bool $recarregar = false): array
{
    static $r = null;
    if ($r === null || $recarregar) {
        $f = __DIR__ . '/../img/cartas/baixadas.json';
        $r = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
    }
    return $r;
}

/** Cartas com imagem gerada por IA (prompts.html): {id: data}. A busca do imagens.html não as troca. */
function imagens_ia(): array
{
    $f = __DIR__ . '/../img/cartas/ia.json';
    return is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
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
        'arco' => ($r['arco'] ?? null) ?: null,
        'exclusiva' => !empty($r['exclusiva']), // só de evento: não sai em pacote nem no computador
        'tags' => json_decode((string)($r['tags'] ?? ''), true) ?: [], // grupos (organizações): sinergia de grupo e álbuns
        'raridade' => $r['raridade'],
        'mestra' => (bool)$r['mestra'],
        'descricao' => $r['descricao'],
        'elemento' => $r['elemento'] ?? null,
        'habilidade' => !empty($r['habilidade']) ? regras_hab_carta(json_decode($r['habilidade'], true), regras_dados()) : null,
        'busca' => $r['busca'] ?? null,
        'wiki' => $r['wiki'] ?? null,
        'imagem' => imagem_carta($r['id']),
        'mini' => imagem_mini($r['id']), // versão leve para cartas pequenas e para o celular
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

/** Estrelas de cada carta da coleção (1 a 5). */
function estrelas(int $uid): array
{
    $st = db()->prepare('SELECT carta_id, estrelas FROM colecao WHERE usuario_id = ?');
    $st->execute([$uid]);
    $r = [];
    foreach ($st as $l) {
        $r[$l['carta_id']] = max(1, (int)$l['estrelas']);
    }
    return $r;
}

/** Quantas cópias repetidas custa levar a carta ao próximo nível (null se já está no máximo). */
function custo_evoluir(int $estrelasAtuais, string $raridade = 'comum'): ?int
{
    $tabela = in_array($raridade, config('fusao_2em2') ?? [], true) ? config('custo_estrela_2em2') : config('custo_estrela');
    $c = $tabela[$estrelasAtuais + 1] ?? null;
    return $c === null ? null : (int)$c;
}

/** Evolui a carta gastando cópias repetidas. Devolve o novo nível. */
function evoluir_carta(int $uid, string $cartaId): int
{
    return transacao(function ($pdo) use ($uid, $cartaId) {
        $st = $pdo->prepare('SELECT quantidade, estrelas FROM colecao WHERE usuario_id = ? AND carta_id = ? FOR UPDATE');
        $st->execute([$uid, $cartaId]);
        $r = $st->fetch();
        if (!$r) {
            falhar('Você não tem esta carta.');
        }
        $est = max(1, (int)$r['estrelas']);
        $custo = custo_evoluir($est, (string)(catalogo()[$cartaId]['raridade'] ?? 'comum'));
        if ($custo === null) {
            falhar('Esta carta já tem 5 estrelas.');
        }
        if ((int)$r['quantidade'] - 1 < $custo) {
            falhar("Precisa de $custo repetida(s) desta carta para fundir.");
        }
        $pdo->prepare('UPDATE colecao SET quantidade = quantidade - ?, estrelas = estrelas + 1 WHERE usuario_id = ? AND carta_id = ?')
            ->execute([$custo, $uid, $cartaId]);
        return $est + 1;
    });
}

/**
 * Vende cópias repetidas ao jogo pelo preço fixo da raridade ('venda_repetida'). Sempre fica 1 de cada carta.
 * Sem $id: todas as repetidas (só das $raridades, se vier a lista). Com $id: até $qtd cópias dessa carta.
 */
function vender_repetidas(int $uid, ?array $raridades = null, string $id = '', int $qtd = 0): array
{
    return transacao(function ($pdo) use ($uid, $raridades, $id, $qtd) {
        $sql = 'SELECT carta_id, quantidade FROM colecao WHERE usuario_id = ? AND quantidade > 1' . ($id !== '' ? ' AND carta_id = ?' : '') . ' FOR UPDATE';
        $st = $pdo->prepare($sql);
        $st->execute($id !== '' ? [$uid, $id] : [$uid]);
        $linhas = $st->fetchAll();
        if ($id !== '' && !$linhas) {
            falhar('Você não tem cópias repetidas desta carta.');
        }
        $precos = config('venda_repetida');
        $up = $pdo->prepare('UPDATE colecao SET quantidade = quantidade - ? WHERE usuario_id = ? AND carta_id = ?');
        $total = 0;
        $cartas = 0;
        foreach ($linhas as $r) {
            $c = catalogo()[$r['carta_id']] ?? null;
            if (!$c || ($raridades !== null && !in_array($c['raridade'], $raridades, true))) {
                continue;
            }
            $n = (int)$r['quantidade'] - 1;
            if ($id !== '') {
                $n = max(1, min($n, $qtd));
            }
            $up->execute([$n, $uid, $r['carta_id']]);
            $total += $n * (int)$precos[$c['raridade']];
            $cartas += $n;
        }
        if (!$cartas && ($id !== '' || $raridades !== null)) { // sem filtro, "nada a vender" só devolve 0
            falhar('Nenhuma repetida para vender com essa escolha.');
        }
        $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$total, $uid]);
        return ['ganhou' => $total, 'vendidas' => $cartas];
    });
}

/** Funde tudo o que der: uma carta ($id) ou todas (só das $raridades, se vier a lista). Devolve as fusões feitas. */
function fundir_tudo(int $uid, string $id = '', ?array $raridades = null): array
{
    return transacao(function ($pdo) use ($uid, $id, $raridades) {
        $sql = 'SELECT carta_id, quantidade, estrelas FROM colecao WHERE usuario_id = ? AND quantidade > 1' . ($id !== '' ? ' AND carta_id = ?' : '') . ' FOR UPDATE';
        $st = $pdo->prepare($sql);
        $st->execute($id !== '' ? [$uid, $id] : [$uid]);
        $up = $pdo->prepare('UPDATE colecao SET quantidade = ?, estrelas = ? WHERE usuario_id = ? AND carta_id = ?');
        $fusoes = 0;
        $cartas = [];
        foreach ($st->fetchAll() as $r) {
            $c = catalogo()[$r['carta_id']] ?? null;
            if (!$c || ($raridades !== null && !in_array($c['raridade'], $raridades, true))) {
                continue;
            }
            $q = (int)$r['quantidade'];
            $e0 = $e = max(1, (int)$r['estrelas']);
            while (($custo = custo_evoluir($e, $c['raridade'])) !== null && $q - 1 >= $custo) {
                $q -= $custo;
                $e++;
            }
            if ($e > $e0) {
                $up->execute([$q, $e, $uid, $r['carta_id']]);
                $fusoes += $e - $e0;
                $cartas[$r['carta_id']] = $e;
            }
        }
        if (!$fusoes) {
            falhar($id !== '' ? 'Ainda não há cópias suficientes para fundir esta carta.' : 'Nenhuma carta pode ser fundida agora.');
        }
        return ['fusoes' => $fusoes, 'cartas' => (object)$cartas];
    });
}

/**
 * Álbuns de figurinhas: um por anime (parte), um por grupo (Akatsuki, Kage...) e um por arco (etiqueta).
 * Cada álbum traz as cartas na ordem das folhas (personagem e as versões dele juntas), quantas o jogador tem
 * e o prêmio de completar. 'anime' = chave do resgate (nome do anime, "grupo:Nome" ou "arco:Nome").
 */
function albuns(int $uid): array
{
    require_once __DIR__ . '/animes.php';
    require_once __DIR__ . '/album_fundos.php';
    $col = colecao($uid);
    $st = db()->prepare('SELECT anime FROM albuns_resgatados WHERE usuario_id = ?');
    $st->execute([$uid]);
    $feitos = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
    $an = an_dados();
    $cat = catalogo_sorteio(); // exclusivas de evento ficam fora dos álbuns (não daria para completar depois do evento)
    // ordem das folhas: o personagem na ordem em que aparece no catálogo, com as versões dele logo depois
    $primeiro = [];
    $i = 0;
    foreach ($cat as $c) {
        $primeiro[$c['personagem']] ??= $i;
        $i++;
    }
    $pos = array_flip(array_keys($cat));
    $min = (int)(config('album_min_cartas') ?? 3);
    $listas = [];
    foreach ($cat as $c) {
        $listas['anime'][$c['titulo']][] = $c['id'];
        foreach ($c['tags'] as $t) {
            $listas['grupo'][$t][] = $c['id'];
        }
        if ($c['arco']) {
            $listas['arco'][$c['arco']][] = $c['id'];
        }
    }
    $r = [];
    foreach ($listas as $tipo => $grupos) {
        foreach ($grupos as $nome => $ids) {
            if ($tipo !== 'anime' && count($ids) < $min) {
                continue;
            }
            usort($ids, fn($x, $y) => [$primeiro[$cat[$x]['personagem']], $pos[$x]] <=> [$primeiro[$cat[$y]['personagem']], $pos[$y]]);
            $chave = $tipo === 'anime' ? $nome : "$tipo:$nome";
            $tenho = count(array_filter($ids, fn($id) => ($col[$id] ?? 0) > 0));
            $primeira = $cat[$ids[0]];
            $freq = array_count_values(array_map(fn($id) => $cat[$id]['titulo'], $ids));
            arsort($freq);
            $principal = (string)array_key_first($freq);
            $base = $primeira['titulo'] === $principal ? $primeira : $cat[array_values(array_filter($ids, fn($id) => $cat[$id]['titulo'] === $principal))[0]];
            $r[] = [
                'tipo' => $tipo, 'anime' => $chave, 'nome' => $nome,
                'emblema' => $tipo === 'grupo' ? '🔗' : ($tipo === 'arco' ? '📜' : ($primeira['visual']['emblema'] ?? '')),
                'serie' => $tipo === 'anime' ? (($an[$nome]['serie'] ?? '') ?: $nome) : null,
                'animes' => array_values(array_unique(array_map(fn($id) => $cat[$id]['titulo'], $ids))),
                'cartas' => $ids, 'total' => count($ids), 'tenho' => $tenho,
                'faltam' => array_values(array_filter($ids, fn($id) => !($col[$id] ?? 0))),
                'premio' => count($ids) * (int)($tipo === 'anime' ? config('premio_album_por_carta') : (config('premio_album_grupo_por_carta') ?? 20)),
                'completo' => $tenho === count($ids),
                'resgatado' => isset($feitos[$chave]),
                'principal' => $principal,
                'fundo' => alb_fundo($chave, $principal, $base['visual'] ?? []),
            ];
        }
    }
    usort($r, fn($x, $y) => [$x['resgatado'], -($x['tenho'] / $x['total']), $x['nome']] <=> [$y['resgatado'], -($y['tenho'] / $y['total']), $y['nome']]);
    return $r;
}

function album_resgatar(int $uid, string $anime): int
{
    return transacao(function ($pdo) use ($uid, $anime) {
        $a = array_values(array_filter(albuns($uid), fn($x) => $x['anime'] === $anime))[0] ?? null;
        if (!$a) {
            falhar('Álbum não encontrado.');
        }
        if (!$a['completo']) {
            falhar('Ainda faltam ' . ($a['total'] - $a['tenho']) . ' carta(s) neste álbum.');
        }
        $st = $pdo->prepare('INSERT IGNORE INTO albuns_resgatados (usuario_id, anime) VALUES (?, ?)');
        $st->execute([$uid, mb_substr($anime, 0, 80)]);
        if ($st->rowCount() === 0) {
            falhar('Prêmio deste álbum já resgatado.');
        }
        $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$a['premio'], $uid]);
        return $a['premio'];
    });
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

/** Catálogo para as partidas: o normal + cartas desativadas ou de partes ainda não lançadas (uma partida que já começou
 *  com uma carta que o admin desativou termina normalmente). */
function catalogo_partida(): array
{
    static $c = null;
    if ($c === null) {
        $c = catalogo();
        foreach (db()->query('SELECT * FROM cartas') as $r) {
            $c[$r['id']] ??= formatar_carta($r);
        }
    }
    return $c;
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
            $st = db()->prepare('SELECT nome FROM cartas WHERE id = ?');
            $st->execute([$id]);
            $nome = $st->fetchColumn();
            return $nome !== false ? "A carta $nome saiu do jogo: troque-a no deck." : 'Carta desconhecida no deck.';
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
        return 'Só cabe ' . config('max_mestras_deck') . ' carta Mestre por deck.';
    }
    $divinas = count(array_filter(array_keys($usadas), fn($id) => $cat[$id]['raridade'] === 'divina'));
    if ($divinas > (int)(config('deck_max_divinas') ?? 1)) {
        return 'Só cabe ' . config('deck_max_divinas') . ' carta Divina por deck.';
    }
    $max = deck_pontos_max();
    if ($max > 0 && ($pts = deck_pontos($ids)) > $max) {
        return "O deck tem $pts pontos e o limite é $max. Troque alguma carta forte por uma mais fraca.";
    }
    return null;
}

/** Teto de pontos do deck (0 = sem teto). */
function deck_pontos_max(): int
{
    return (int)((config('deck_pontos') ?? [])['max'] ?? 0);
}

/** Pontos que uma carta custa no deck, pela raridade. */
function carta_custo(array $c): int
{
    return (int)(((config('deck_pontos') ?? [])['custo'] ?? [])[$c['raridade']] ?? 1);
}

/** Pontos de um deck (soma do custo de cada carta). */
function deck_pontos(array $ids): int
{
    $cat = catalogo_partida();
    $t = 0;
    foreach ($ids as $id) {
        $t += isset($cat[$id]) ? carta_custo($cat[$id]) : 1;
    }
    return $t;
}

// Monta automaticamente o melhor deck possível com a coleção: a maior soma de força (atributos normalizados)
// que cabe nos pontos do deck, com no máximo 1 Mestre e as Divinas permitidas. Sempre completa o deck quando
// a coleção tem cartas baratas suficientes (antes, o limite de pontos deixava o deck incompleto).
function deck_automatico(array $colecao): array
{
    $cat = catalogo();
    $tam = (int)config('tamanho_deck');
    $maxM = (int)config('max_mestras_deck');
    $maxD = (int)(config('deck_max_divinas') ?? 1);
    $teto = deck_pontos_max() ?: PHP_INT_MAX;
    // Dentro de cada tipo (raridade + Mestre ou não) só as $tam mais fortes podem entrar no melhor deck.
    $tipos = [];
    foreach (array_keys($colecao) as $id) {
        if (isset($cat[$id])) {
            $c = $cat[$id];
            $tipos[$c['raridade'] . ($c['mestra'] ? '*' : '')][] = ['id' => (string)$id, 'p' => poder_carta($c),
                'k' => carta_custo($c), 'm' => $c['mestra'] ? 1 : 0, 'd' => $c['raridade'] === 'divina' ? 1 : 0];
        }
    }
    $itens = [];
    foreach ($tipos as $l) {
        usort($l, fn($x, $y) => $y['p'] <=> $x['p']);
        array_push($itens, ...array_slice($l, 0, $tam));
    }
    // Mochila: estado "quantas cartas|pontos|mestres|divinas" => [força, cartas].
    $dp = ['0|0|0|0' => [0.0, []]];
    foreach ($itens as $it) {
        foreach ($dp as $chave => [$v, $l]) {
            [$n, $k, $m, $d] = array_map('intval', explode('|', $chave));
            $n++;
            $k += $it['k'];
            $m += $it['m'];
            $d += $it['d'];
            if ($n > $tam || $k > $teto || $m > $maxM || $d > $maxD) {
                continue;
            }
            $nova = "$n|$k|$m|$d";
            if (!isset($dp[$nova]) || $dp[$nova][0] < $v + $it['p']) {
                $dp[$nova] = [$v + $it['p'], [...$l, $it['id']]];
            }
        }
    }
    // O deck mais cheio possível e, entre os de mesmo tamanho, o mais forte.
    $melhor = [];
    $melhorV = -1.0;
    foreach ($dp as $chave => [$v, $l]) {
        if (count($l) > count($melhor) || (count($l) === count($melhor) && $v > $melhorV)) {
            $melhor = $l;
            $melhorV = $v;
        }
    }
    usort($melhor, fn($x, $y) => poder_carta($cat[$y]) <=> poder_carta($cat[$x]));
    return $melhor;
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
    $r = random_int(1, max(1, (int)round($total * 1000))) / 1000;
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
    foreach (catalogo_sorteio() as $c) {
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

/**
 * Mestre de boas-vindas: sorteia 3 cartas Mestre diferentes (raridade pelos pesos de config 'capita_inicial')
 * e o jogador escolhe 1. As opções ficam guardadas (recarregar a página não sorteia de novo).
 * Devolve [] se a conta já escolheu.
 */
function capita_opcoes(int $uid): array
{
    $st = db()->prepare('SELECT capita_ganha, capita_opcoes FROM usuarios WHERE id = ?');
    $st->execute([$uid]);
    $u = $st->fetch();
    if (!$u || (int)$u['capita_ganha'] === 1) {
        return [];
    }
    $cat = catalogo();
    $salvas = array_values(array_filter(json_decode((string)$u['capita_opcoes'], true) ?: [], fn($id) => !empty($cat[$id]['mestra'])));
    if (count($salvas) === 3) {
        return $salvas;
    }
    $pesos = config('capita_inicial') ?? [];
    $porRar = [];
    foreach ($cat as $c) {
        if ($c['mestra'] && isset($pesos[$c['raridade']])) {
            $porRar[$c['raridade']][] = $c['id'];
        }
    }
    $ops = [];
    for ($tent = 0; count($ops) < 3 && $tent < 100; $tent++) {
        $p = array_intersect_key($pesos, array_filter($porRar));
        if (!$p) {
            break;
        }
        $sorte = random_int(1, array_sum($p));
        foreach ($p as $rar => $peso) {
            if (($sorte -= $peso) <= 0) {
                break;
            }
        }
        $k = array_rand($porRar[$rar]);
        $ops[] = $porRar[$rar][$k];
        unset($porRar[$rar][$k]); // as 3 opções são diferentes
    }
    db()->prepare('UPDATE usuarios SET capita_opcoes = ? WHERE id = ?')->execute([json_encode($ops), $uid]);
    return $ops;
}

/** O jogador escolhe 1 das 3 cartas Mestre sorteadas; ela entra na coleção. */
function escolher_capita(int $uid, string $id): void
{
    if (!in_array($id, capita_opcoes($uid), true)) {
        falhar('Escolha uma das 3 cartas Mestre sorteadas.');
    }
    $st = db()->prepare('UPDATE usuarios SET capita_ganha = 1, capita_opcoes = NULL WHERE id = ? AND capita_ganha = 0');
    $st->execute([$uid]);
    if ($st->rowCount() === 1) {
        dar_carta($uid, $id);
    }
}
