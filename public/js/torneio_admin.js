// Painel do admin, aba 🥊 Torneios: os torneios de sábado e domingo desta semana e os especiais (data própria),
// com inscritos e fase. Dá para criar um torneio especial, começar um agora e cancelar um que ainda está com
// inscrições abertas (devolve as moedas de todos e avisa). Vagas, hora e preço padrão: aba ⚙️ Configurações.
// API: admin.php torneios / torneio_criar / torneio_cancelar / torneio_comecar (lib/torneio_admin.php).

async function admTorneios() {
  const j = await api('admin', 'torneios', { _get: {} });
  const STT = { inscricoes: '📝 inscrições abertas', andamento: '⚔️ em andamento', fim: '🏁 encerrado', cancelado: '✖️ cancelado' };
  const linha = (t) => `<tr><td>${esc(t.dia)} <small>${dataBR(t.data)}</small>${t.especial ? ' <small class="tag">especial</small>' : ''}</td>
    <td>${STT[t.status] || esc(t.status)}</td><td>${t.inscritos} / ${t.vagas}</td><td>${esc(t.fase || '—')}</td>
    <td>${new Date(t.inicio * 1000).toLocaleString('pt-BR')}</td><td>${t.inscricao}</td>
    <td>${t.status === 'inscricoes' || t.status === 'andamento' ? `<button data-tn-comecar="${t.id}" data-tn-nome="${esc(t.dia)}">▶️ Começar agora</button>` : ''}
      ${t.status === 'inscricoes' ? ` <button data-tn-cancelar="${t.id}" data-tn-nome="${esc(t.dia)}">✖️ Cancelar e devolver</button>` : ''}</td></tr>`;
  const hoje = new Date(); hoje.setDate(hoje.getDate() + 1);
  const amanha = hoje.toISOString().slice(0, 10);
  $('#adm').innerHTML = `<p class="sub">Cada torneio começa sozinho na hora marcada, se houver inscritos (sem inscritos, é cancelado).
      Inscrição padrão ${j.inscricao} moedas, ${j.premio_pct}% vira prêmio, garantia de ${j.garantia}.
      Vagas e hora padrão: aba ⚙️ Configurações.</p>
    <h3>Fim de semana</h3>
    <table class="ranking adm-tab"><tr><th>Dia</th><th>Situação</th><th>Inscritos</th><th>Fase</th><th>Início</th><th>Inscrição</th><th></th></tr>
      ${j.torneios.map(linha).join('')}</table>
    <h3>Torneios especiais</h3>
    <table class="ranking adm-tab"><tr><th>Torneio</th><th>Situação</th><th>Inscritos</th><th>Fase</th><th>Início</th><th>Inscrição</th><th></th></tr>
      ${j.especiais.map(linha).join('') || '<tr><td colspan="7" class="sub">Nenhum agendado.</td></tr>'}</table>
    <form class="painel form-adm" id="tn-novo">
      <h4>Criar torneio especial</h4>
      <p class="sub">Dia de semana (não sábado nem domingo), de amanhã até 60 dias. Os jogadores veem o torneio nas abas, com as regras da chave normal.</p>
      <div class="campos">
        <label>Nome<input name="nome" maxlength="60" required placeholder="Ex.: Torneio da Quarta"></label>
        <label>Dia<input type="date" name="dia" min="${amanha}" required></label>
        <label>Hora (0 a 23)<input type="number" name="hora" min="0" max="23" value="${j.hora}" required></label>
        <label>Inscrição (moedas, vazio = padrão)<input type="number" name="inscricao" min="0" max="100000" placeholder="${j.inscricao}"></label>
      </div>
      <button class="principal">Criar torneio</button>
    </form>`;
  document.querySelectorAll('[data-tn-comecar]').forEach((b) => {
    b.onclick = async () => {
      if (!certeza(b, `Começar o torneio ${b.dataset.tnNome} agora? Quem está inscrito entra na chave já.`)) return;
      try { await api('admin', 'torneio_comecar', { id: +b.dataset.tnComecar }); aviso('Torneio andou.', 'ok'); admTorneios(); } catch (e) { aviso(e.message); }
    };
  });
  document.querySelectorAll('[data-tn-cancelar]').forEach((b) => {
    b.onclick = async () => {
      if (!certeza(b, `Cancelar ${b.dataset.tnNome} e devolver a inscrição de todos?`)) return;
      try { const r = await api('admin', 'torneio_cancelar', { id: +b.dataset.tnCancelar }); aviso(`Cancelado. ${r.devolvidas} inscrição(ões) devolvida(s).`, 'ok'); admTorneios(); } catch (e) { aviso(e.message); }
    };
  });
  $('#tn-novo').onsubmit = async (ev) => {
    ev.preventDefault();
    const f = ev.target;
    try {
      await api('admin', 'torneio_criar', { nome: f.nome.value, dia: f.dia.value, hora: +f.hora.value, inscricao: f.inscricao.value });
      aviso('Torneio criado. Já aparece para os jogadores.', 'ok');
      admTorneios();
    } catch (e) { aviso(e.message); }
  };
}
