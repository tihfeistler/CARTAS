<?php
// Mercado Pago falso para tests/passe_test.php (php -S 127.0.0.1:8097 tests/mp_falso.php).
// Guarda o último pedido em $MP_FALSO_DIR/preferencia.json e responde a busca com $MP_FALSO_DIR/pagamentos.json.
$dir = getenv('MP_FALSO_DIR') ?: sys_get_temp_dir();
header('Content-Type: application/json');
$caminho = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $caminho === '/checkout/preferences') {
    $corpo = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $corpo['auth'] = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    file_put_contents("$dir/preferencia.json", json_encode($corpo));
    $id = 'pref-' . bin2hex(random_bytes(4));
    echo json_encode(['id' => $id, 'init_point' => "https://www.mercadopago.com.br/checkout/v1/redirect?pref_id=$id"]);
    return;
}
if ($caminho === '/v1/payments/search') {
    $todos = json_decode((string)@file_get_contents("$dir/pagamentos.json"), true) ?: [];
    $ref = $_GET['external_reference'] ?? '';
    echo json_encode(['results' => array_values(array_filter($todos, fn($p) => ($p['external_reference'] ?? '') === $ref))]);
    return;
}
http_response_code(404);
echo json_encode(['message' => 'not found']);
