// Painel do admin, aba ⚙️ Configurações: números do dia a dia (moedas por partida, XP, preços da Loja, compras com
// dinheiro, login diário, missões do dia, Mercado, venda de repetidas, ranqueado, Passe e campeonato semanal) sem mexer no config.php.
// Campo vazio = volta ao valor do config.php. API: admin.php configuracoes / salvar_configuracoes (lib/config_jogo.php).

async function admConfiguracoes(dados) {
  const j = dados || await api('admin', 'configuracoes', { _get: {} });
  const fmt = (v) => (v === null || v === undefined ? '—' : String(v));
  $('#adm').innerHTML = `<p class="sub">Mude aqui os números do jogo. O que você mudar vale na hora para todos e fica guardado no banco
      (rodar o instalar.php de novo não apaga). Deixe o campo vazio, ou clique em ↩️, para voltar ao valor do config.php.</p>
    ${j.grupos.map((g) => `<form class="painel cj-grupo" data-cj="${esc(g.id)}"><h3>${esc(g.nome)}</h3>
      <table class="ranking adm-tab"><tr><th>O quê</th><th>Valor</th><th>Padrão (config.php)</th><th></th></tr>
      ${g.campos.map((c) => `<tr class="${c.mudado ? 'cj-mudado' : ''}"><td>${esc(c.nome)}${c.mudado ? ' <small class="tag">mudado</small>' : ''}</td>
        <td><input type="number" name="${esc(c.caminho)}" value="${c.mudado ? esc(fmt(c.valor)) : ''}" placeholder="${esc(fmt(c.padrao))}"
          min="${c.min}" max="${c.max}" step="${c.tipo === 'real' ? '0.01' : '1'}" style="width:9em"></td>
        <td><small>${esc(fmt(c.padrao))}</small></td>
        <td>${c.mudado ? `<button type="button" data-cj-padrao="${esc(c.caminho)}" title="Voltar ao valor do config.php">↩️</button>` : ''}</td></tr>`).join('')
        || '<tr><td colspan="4" class="sub">Nada aqui.</td></tr>'}</table>
      <button class="principal">Salvar ${esc(g.nome.replace(/^\S+\s/, ''))}</button></form>`).join('')}`;
  const salvar = async (mudancas) => {
    if (!Object.keys(mudancas).length) { aviso('Nada mudou.'); return; }
    try {
      const r = await api('admin', 'salvar_configuracoes', { mudancas });
      aviso(`${r.salvos} configuração(ões) salva(s).`, 'ok');
      admConfiguracoes(r);
    } catch (e) { aviso(e.message); }
  };
  document.querySelectorAll('.cj-grupo').forEach((f) => {
    f.onsubmit = (ev) => {
      ev.preventDefault();
      const grupo = j.grupos.find((g) => g.id === f.dataset.cj);
      const mud = {};
      grupo.campos.forEach((c) => {
        const v = f.elements[c.caminho].value.trim();
        const antes = c.mudado ? String(c.valor) : '';
        if (v !== antes) mud[c.caminho] = v; // vazio = voltar ao padrão
      });
      salvar(mud);
    };
  });
  document.querySelectorAll('[data-cj-padrao]').forEach((b) => {
    b.onclick = () => salvar({ [b.dataset.cjPadrao]: '' });
  });
}
