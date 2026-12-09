<?php
// Fundo temático das folhas do álbum. Imagem opcional em img/albuns/<slug>.{webp,jpg,png} (fora do git, gerada no Gemini
// e enviada em fundos.html). Sem imagem, a folha usa a arena do anime (se houver) ou as cores e o emblema do anime.
declare(strict_types=1);

require_once __DIR__ . '/visual.php';

/** Nome de arquivo do álbum: "Naruto Shippuden" -> naruto-shippuden, "grupo:Akatsuki" -> grupo-akatsuki. */
function alb_slug(string $chave): string
{
    $s = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $chave) ?: $chave;
    $s = strtolower(trim((string)preg_replace('/[^a-zA-Z0-9]+/', '-', $s), '-'));
    return substr($s ?: 'album', 0, 80);
}

function alb_dir(): string
{
    return __DIR__ . '/../img/albuns/';
}

function alb_imagem(string $chave): ?string
{
    $slug = alb_slug($chave);
    foreach (['webp', 'jpg', 'jpeg', 'png'] as $ext) {
        $f = alb_dir() . $slug . '.' . $ext;
        if (is_file($f)) {
            return 'img/albuns/' . $slug . '.' . $ext . '?v=' . filemtime($f);
        }
    }
    return null;
}

/** Guarda a imagem do álbum (troca a anterior). $bytes null = só apaga. */
function alb_guardar(string $chave, ?string $bytes, string $mime = ''): ?string
{
    $slug = alb_slug($chave);
    if ($bytes !== null) {
        if (strlen($bytes) > 8 * 1024 * 1024) {
            throw new RuntimeException('imagem grande demais');
        }
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][strtolower(trim(explode(';', $mime)[0]))] ?? null;
        if (!$ext || @getimagesizefromstring($bytes) === false) {
            throw new RuntimeException('não é uma imagem (' . $mime . ')');
        }
    }
    if (!is_dir(alb_dir())) {
        mkdir(alb_dir(), 0775, true);
    }
    foreach (['webp', 'jpg', 'jpeg', 'png'] as $e) {
        if (is_file(alb_dir() . $slug . '.' . $e)) {
            unlink(alb_dir() . $slug . '.' . $e);
        }
    }
    if ($bytes === null) {
        return null;
    }
    file_put_contents(alb_dir() . $slug . '.' . $ext, $bytes);
    return alb_imagem($chave);
}

/** Primeira arena ativa do anime (com imagem ou desenho pronto). */
function alb_arena(string $anime): ?array
{
    foreach (visual_itens('arena') as $a) {
        if ($a['anime'] === $anime && ($a['imagem'] || $a['desenho'])) {
            return ['id' => $a['id'], 'nome' => $a['nome'], 'imagem' => $a['imagem']];
        }
    }
    return null;
}

/** Dados do fundo de um álbum: imagem enviada, arena do anime e cores/emblema de reserva. */
function alb_fundo(string $chave, string $animePrincipal, array $visual): array
{
    return ['imagem' => alb_imagem($chave), 'arena' => alb_arena($animePrincipal),
        'cor1' => $visual['cor1'] ?? '#7c3aed', 'cor2' => $visual['cor2'] ?? '#f59e0b', 'emblema' => $visual['emblema'] ?? '📖'];
}

/** Cenários por anime tirados das linhas "% anime | série | cenários" de data/fonte/prompts.txt. */
function alb_cenarios(): array
{
    static $c = null;
    if ($c === null) {
        $c = [];
        foreach (@file(__DIR__ . '/../data/fonte/prompts.txt', FILE_IGNORE_NEW_LINES) ?: [] as $l) {
            if (str_starts_with($l, '%')) {
                $p = array_map('trim', explode('|', substr($l, 1)));
                if (count($p) >= 3) {
                    $c[$p[0]][] = ['serie' => $p[1], 'lugares' => array_map('trim', explode(';', $p[2]))];
                }
            }
        }
    }
    return $c;
}

/** Prompt (inglês) para gerar o fundo do álbum no Gemini. */
function alb_prompt(array $a, string $animePrincipal): string
{
    $cen = alb_cenarios()[$animePrincipal] ?? [];
    $serie = $cen[0]['serie'] ?? $animePrincipal;
    $lugares = array_slice(array_merge(...array_map(fn($x) => $x['lugares'], $cen ?: [['lugares' => []]])), 0, 3);
    $lugar = $lugares ? implode(', blending into ', $lugares) : "the most iconic and recognizable places of the anime \"$animePrincipal\"";
    $tema = match ($a['tipo']) {
        'grupo' => "the group \"{$a['nome']}\" from $serie: their hideout or headquarters, their symbols and colors, " .
            "in a setting such as $lugar",
        'arco' => "the \"{$a['nome']}\" arc of $serie, its most iconic setting",
        default => $lugares ? "the world of the anime \"$serie\": a panoramic view of $lugar" : "a panoramic view of $lugar",
    };
    return "Wide decorative background illustration for a trading card collector album page about $tema. " .
        'Anime art style, rich colors, painterly, atmospheric lighting. Landscape 3:2, 1536x1024. ' .
        'Scenery and symbols only, no characters in the foreground, no faces. ' .
        'Calm composition with soft detail across the whole image, because cards will be placed on top in a 3x3 grid on each half. ' .
        'No text, no letters, no logos, no watermark, no borders, no card frames.';
}
