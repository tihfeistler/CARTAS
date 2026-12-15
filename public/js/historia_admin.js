// Painel do admin, aba 📖 História: intro, fala de derrota e até 2 regras de cada anime do Modo História.
// Campos vazios não existem: cada anime precisa de pelo menos uma regra. "Voltar ao padrão" volta ao data/historia.json.
// API: admin.php historia / historia_salvar / historia_padrao (lib/historia_admin.php).

async function admHistoria(anime) {
  const j = await api('admin', 'historia', { _get: {} });
  const lista = j.anime;
  const atual = lista.find((x) => x.anime === anime) || lista[0];
  const tipos = j.tipos;
  const atrs = j.atributos;
  const precisaAtr = (t) => ['bonus', 'bloqueio', 'invertido'].includes(t);
  const linhaRegra = (i, g) => `<tr><td>
      <select name="tipo${i}">${Object.entries(tipos).map(([k, l]) => `<option value="${k}" ${g.tipo === k ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select></td>
    <td><select name="atr${i}"><option value="">—</option>${atrs.map((a) => `<option value="${a.id}" ${g.atributo === a.id ? 'selected' : ''}>${esc(a.nome)}</option>`).join('')}</select></td>
    <td><input type="number" name="valor${i}" min="0" max="100" value="${g.valor ?? 0}" style="width:5em"></td>
    <td><input name="nome${i}" maxlength="40" value="${esc(g.nome)}"></td></tr>`;
  $('#adm').innerHTML = `<p class="sub">Mude a intro, a fala de derrota e as regras de cada anime da História. ${lista.filter((x) => x.mudado).length} anime(s) com ajuste do painel.
      Vale para a próxima partida. Atributo só é usado nas regras de bônus, bloqueio e invertido.</p>
    <form class="painel form-adm" id="hist-form">
      <label>Anime <select name="anime">${lista.map((x) => `<option value="${esc(x.anime)}" ${x.anime === atual.anime ? 'selected' : ''}>${x.mudado ? '✏️ ' : ''}${esc(x.anime)}</option>`).join('')}</select></label>
      <label>Intro (o chefe fala antes da luta)<textarea name="intro" maxlength="400" rows="3">${esc(atual.intro)}</textarea></label>
      <label>Derrota (o chefe fala quando perde)<textarea name="derrota" maxlength="300" rows="2">${esc(atual.derrota)}</textarea></label>
      <h4>Regras</h4>
      <table class="ranking adm-tab"><tr><th>Tipo</th><th>Atributo</th><th>Valor</th><th>Nome na tela</th></tr>
        ${[0, 1].map((i) => linhaRegra(i, atual.regras[i] || { tipo: 'bonus', atributo: null, valor: 0, nome: '' })).join('')}</table>
      <button class="principal">Salvar ${esc(atual.anime)}</button>
      ${atual.mudado ? ' <button type="button" id="hist-padrao">↩️ Voltar ao padrão</button>' : ''}
    </form>`;
  const f = $('#hist-form');
  f.anime.onchange = () => admHistoria(f.anime.value);
  f.onsubmit = async (ev) => {
    ev.preventDefault();
    const regras = [0, 1].map((i) => ({ tipo: f['tipo' + i].value, atributo: f['atr' + i].value, valor: +f['valor' + i].value || 0, nome: f['nome' + i].value.trim() }))
      .filter((g) => g.nome !== '');
    try {
      await api('admin', 'historia_salvar', { anime: f.anime.value, intro: f.intro.value, derrota: f.derrota.value, regras });
      aviso('História salva.', 'ok');
      admHistoria(f.anime.value);
    } catch (e) { aviso(e.message); }
  };
  const pad = $('#hist-padrao');
  if (pad) pad.onclick = async () => {
    if (!certeza(pad, 'Voltar este anime ao que está no arquivo? Os ajustes do painel saem.')) return;
    try { await api('admin', 'historia_padrao', { anime: f.anime.value }); aviso('Voltou ao padrão.', 'ok'); admHistoria(f.anime.value); } catch (e) { aviso(e.message); }
  };
}
