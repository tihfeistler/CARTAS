<?php
// Miniatura da imagem de uma carta (img/cartas/mini/<id>.webp), criada na primeira vez que é pedida.
// Público como as próprias imagens; se não der para criar, manda para a imagem normal.
declare(strict_types=1);
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';

$id = (string)($_GET['id'] ?? '');
if (!preg_match('/^[a-z0-9-]{1,40}$/', $id)) { http_response_code(404); exit; }
$arq = imagem_mini_gerar($id);
if ($arq === null) {
    $img = imagem_carta($id);
    if ($img === null) { http_response_code(404); exit; }
    header('Location: ../' . $img, true, 302);
    exit;
}
header('Content-Type: image/webp');
header('Cache-Control: public, max-age=604800');
header('Content-Length: ' . filesize($arq));
readfile($arq);
