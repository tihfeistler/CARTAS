<?php
// Torneios especiais (data própria) e cancelamento com devolução: criar, recusar datas e nomes inválidos, aparecer
// nas abas do jogador, e devolver a inscrição de todos ao cancelar. Cria e apaga os próprios dados de teste.
// Uso: php tests/torneio_especial_test.php http://127.0.0.1:8099 (só em banco de teste)
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require_once __DIR__ . '/../lib/torneio_admin.php';

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8099', '/');
$falhas = 0;
function ok(bool $c, string $msg): void
{
    global $falhas;
    echo ($c ? '  ok  ' : 'FALHOU ') . $msg . "\n";
    $falhas += $c ? 0 : 1;
}
function recusa(callable $f): bool
{
    try { $f(); return false; } catch (ErroJogo $e) { return true; }
}
function chamar(string $jar, string $arq, string $acao, ?array $dados = null): array
{
    global $base;
    $ch = curl_init("$base/api/$arq.php?acao=$acao");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar]);
    if ($dados !== null) {
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($dados), CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Cartas: 1']]);
    }
    return json_decode((string)curl_exec($ch), true) ?? ['ok' => false, 'erro' => 'sem JSON'];
}

// data: o primeiro dia de semana a partir de depois de amanhã
$d = new DateTimeImmutable('today +2 days', tn_fuso());
while (in_array((int)$d->format('N'), [6, 7], true)) { $d = $d->modify('+1 day'); }
$dia = $d->format('Y-m-d');
$fds = (new DateTimeImmutable('today +2 days', tn_fuso()));
while (!in_array((int)$fds->format('N'), [6], true)) { $fds = $fds->modify('+1 day'); }

ok(recusa(fn() => ta2_criar_especial('Nome', $fds->format('Y-m-d'), 14, null)), 'sábado é recusado (já tem o automático)');
ok(recusa(fn() => ta2_criar_especial('Nome', (new DateTimeImmutable('yesterday'))->format('Y-m-d'), 14, null)), 'data passada é recusada');
ok(recusa(fn() => ta2_criar_especial('ab', $dia, 14, null)), 'nome curto é recusado');
ok(recusa(fn() => ta2_criar_especial('Teste', $dia, 25, null)), 'hora 25 é recusada');
ok(recusa(fn() => ta2_criar_especial('Teste', $dia, 14, 999999)), 'inscrição acima do limite é recusada');

$id = ta2_criar_especial('Teste Especial', $dia, 14, 50);
ok($id > 0, 'cria torneio especial');
ok(recusa(fn() => ta2_criar_especial('Outro', $dia, 15, null)), 'segunda data igual é recusada');
$lista = ta2_tela()['especiais'];
ok(count(array_filter($lista, fn($t) => $t['id'] === $id && $t['inscricao'] === 50)) === 1, 'aparece na aba do admin com a inscrição própria');

$jar = tempnam(sys_get_temp_dir(), 'jar');
$nome = 'Tes' . substr((string)(int)(microtime(true) * 10), -6);
$c = chamar($jar, 'conta', 'cadastro', ['nome' => $nome, 'email' => strtolower($nome) . '@teste.com', 'senha' => 'segredo1']);
$uid = (int)($c['usuario']['id'] ?? 0);
ok($uid > 0, 'jogador de teste criado');
$antes = (int)db()->query("SELECT moedas FROM usuarios WHERE id = $uid")->fetchColumn();
db()->prepare('INSERT INTO torneio_inscritos (torneio_id, usuario_id, pago) VALUES (?, ?, 50)')->execute([$id, $uid]);
db()->prepare('UPDATE usuarios SET moedas = moedas - 50 WHERE id = ?')->execute([$uid]);

$abas = tn_tela($uid, 'x' . $id);
ok($abas['torneio']['id'] === $id && $abas['inscricao'] === 50, 'a tela do torneio especial mostra a inscrição própria');
ok(in_array('x' . $id, array_column($abas['dias'], 'qual'), true), 'o especial entra nas abas dos jogadores');

$r = ta2_cancelar($id);
ok($r === 1, 'cancela e conta 1 devolvida');
ok((int)db()->query("SELECT moedas FROM usuarios WHERE id = $uid")->fetchColumn() === $antes, 'a inscrição volta às moedas');
ok((int)db()->query("SELECT COUNT(*) FROM presentes WHERE usuario_id = $uid AND moedas = 50")->fetchColumn() >= 1, 'o jogador recebe o aviso da devolução');
ok(db()->query("SELECT status FROM torneios WHERE id = $id")->fetchColumn() === 'cancelado', 'o torneio fica cancelado');
ok(recusa(fn() => ta2_cancelar($id)), 'não cancela de novo');

db()->prepare('DELETE FROM torneio_inscritos WHERE torneio_id = ?')->execute([$id]);
db()->prepare('DELETE FROM torneios WHERE id = ?')->execute([$id]);
db()->prepare('DELETE FROM presentes WHERE usuario_id = ?')->execute([$uid]);
echo $falhas ? "\n$falhas falha(s).\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
