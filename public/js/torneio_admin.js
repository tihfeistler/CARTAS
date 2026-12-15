// Painel do admin, aba 🥊 Torneios: os torneios de sábado e domingo desta semana (inscritos, fase, hora de início)
// e "começar agora". Os preços, as vagas e a hora ficam em ⚙️ Configurações (torneio.*).
// API: admin.php torneios / torneio_comecar (lib/torneio_admin.php).

async function admTorneios() {
  const j = await api('admin', 'torneios', { _get: {} });
  const STT = { inscricoes: '📝 inscrições abertas', andamento: '⚔️ em andamento', fim: '🏁 encerrado', cancelado: '✖️ cancelado' };
  $('#adm').innerHTML = `<p class="sub">Cada torneio começa sozinho na hora marcada, se houver inscritos (sem inscritos, é cancelado).
      Aqui você acompanha os da semana e pode começar um agora. Inscrição ${j.inscricao} moedas, ${j.premio_pct}% vira prêmio, garantia de ${j.garantia}.
      Vagas e hora de início: aba ⚙️ Configurações. Mudanças de vagas valem só para os torneios que ainda não começaram.</p>
    <table class="ranking adm-tab"><tr><th>Dia</th><th>Situação</th><th>Inscritos</th><th>Fase</th><th>Início</th><th></th></tr>
      ${j.torneios.map((t) => `<tr><td>${esc(t.dia)} <small>${dataBR(t.data)}</small></td><td>${STT[t.status] || esc(t.status)}</td>
        <td>${t.inscritos} / ${t.vagas}</td><td>${esc(t.fase || '—')}</td><td>${new Date(t.inicio * 1000).toLocaleString('pt-BR')}</td>
        <td>${t.status === 'inscricoes' || t.status === 'andamento' ? `<button data-tn-comecar="${t.id}" data-tn-nome="${esc(t.dia)}">▶️ Começar agora</button>` : ''}</td></tr>`).join('')}
    </table>`;
  document.querySelectorAll('[data-tn-comecar]').forEach((b) => {
    b.onclick = async () => {
      if (!certeza(b, `Começar o torneio de ${b.dataset.tnNome} agora? Quem está inscrito entra na chave já.`)) return;
      try { await api('admin', 'torneio_comecar', { id: +b.dataset.tnComecar }); aviso('Torneio andou.', 'ok'); admTorneios(); } catch (e) { aviso(e.message); }
    };
  });
}
