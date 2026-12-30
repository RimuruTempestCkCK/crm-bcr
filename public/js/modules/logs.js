/* System activity logs viewer */
import {
  PAGE_SIZE,
  state,
  esc,
  toast,
  api,
  paginate,
  renderPagination,
} from './core.js';

  // ------------------------------------------------------------------
  // LOG SISTEM (KHUSUS USERNAME: andre)
  // ------------------------------------------------------------------
  async function loadLogs() {
    const dateEl = document.getElementById('log-date-select');
    const levelEl = document.getElementById('log-level-select');
    const catEl = document.getElementById('log-cat-select');
    const date = dateEl ? dateEl.value : '';
    const level = levelEl ? levelEl.value : 'ALL';
    const category = catEl ? catEl.value : 'ALL';
    try {
      const qs = new URLSearchParams({ date, level, category }).toString();
      const data = await api(`/api/logs?${qs}`);
      const c = data.counts || {};
      const setTxt = (id, v) => {
        const el = document.getElementById(id);
        if (el) el.textContent = String(v ?? 0);
      };
      setTxt('log-cnt-total', c.total);
      setTxt('log-cnt-error', c.error);
      setTxt('log-cnt-warning', c.warning);
      setTxt('log-cnt-info', c.info);
      state.logEntries = data.logs || [];
      state.logPage = 1;
      renderLogs();
    } catch (e) {
      toast(e.message, true);
    }
  }

  function onLogSearch() {
    state.logPage = 1;
    renderLogs();
  }

  function setLogPage(p) {
    state.logPage = p;
    renderLogs();
  }

  function logLevelBadge(level) {
    const l = String(level || 'INFO').toUpperCase();
    if (['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'].includes(l)) return `<span class="badge danger dot">${esc(l)}</span>`;
    if (l === 'WARNING') return `<span class="badge warning dot">${esc(l)}</span>`;
    if (l === 'DEBUG') return `<span class="badge dot">${esc(l)}</span>`;
    return `<span class="badge success dot">${esc(l)}</span>`;
  }

  function renderLogs() {
    const tbody = document.getElementById('log-tbody');
    if (!tbody) return;
    const q = (document.getElementById('log-search')?.value || '').trim().toLowerCase();
    const list = (state.logEntries || []).filter((e) => {
      if (!q) return true;
      const hay = `${e.time} ${e.level} ${e.category} ${e.action} ${e.actor} ${e.message}`.toLowerCase();
      return hay.includes(q);
    });

    const pg = paginate(list, state.logPage, PAGE_SIZE);
    state.logPage = pg.page;
    renderPagination('log-pagination', pg, 'setLogPage');

    if (pg.rows.length === 0) {
      tbody.innerHTML = `<tr><td colspan="5" class="bcr-empty">Tidak ada log pada tanggal atau filter ini. Coba ubah tanggal, level, atau kategori log.</td></tr>`;
      return;
    }

    tbody.innerHTML = pg.rows
      .map(
        (e) => `
        <tr>
          <td style="white-space:nowrap"><span class="bcr-mono">${esc(e.time)}</span></td>
          <td>${logLevelBadge(e.level)}</td>
          <td>${esc(e.category)}<div style="font-size:11.5px;color:var(--t-muted)">${esc(e.action)}</div></td>
          <td style="white-space:nowrap">${esc(e.actor)}${e.ip ? `<div style="font-size:11px;color:var(--t-muted)">${esc(e.ip)}</div>` : ''}</td>
          <td style="white-space:pre-wrap;max-width:520px;font-size:12.5px;line-height:1.45">${esc(e.message)}</td>
        </tr>`
      )
      .join('');
  }

export { loadLogs, onLogSearch, setLogPage };
