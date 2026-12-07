<?php
// Ferramenta de imagens dos personagens (só no próprio computador).
// Salva endereços de imagem em img/imagens.json. Arquivos em img/cartas/ têm prioridade.
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';

api(function (string $acao, array $in, string $metodo) {
    if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
        falhar('A ferramenta de imagens só funciona no próprio computador (localhost).', 403);
    }
    $arq = __DIR__ . '/../img/imagens.json';
    $urls = is_file($arq) ? (json_decode((string)file_get_contents($arq), true) ?: []) : [];
    switch ($acao) {
        case 'listar':
            $r = [];
            foreach (catalogo() as $c) {
                $r[] = ['id' => $c['id'], 'nome' => $c['nome'], 'versao' => $c['versao'], 'titulo' => $c['titulo'],
                    'busca' => $c['busca'] ?: $c['nome'], 'wiki' => $c['wiki'],
                    'url' => $urls[$c['id']] ?? null, 'imagem' => $c['imagem']];
            }
            $animes = json_decode((string)file_get_contents(__DIR__ . '/../data/cartas.json'), true)['animes'] ?? [];
            return ['cartas' => $r, 'animes' => $animes];

        case 'salvar':
            foreach ((array)($in['urls'] ?? []) as $id => $url) {
                if (!isset(catalogo()[$id])) {
                    continue;
                }
                if ($url === null || $url === '') {
                    unset($urls[$id]);
                } elseif (is_string($url) && preg_match('#^https://[^\s"<>]+$#', $url)) {
                    $urls[$id] = $url;
                }
            }
            if (!is_dir(dirname($arq))) {
                mkdir(dirname($arq), 0775, true);
            }
            file_put_contents($arq, json_encode($urls, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            return ['salvas' => count($urls)];
    }
    falhar('Ação desconhecida.', 404);
});
