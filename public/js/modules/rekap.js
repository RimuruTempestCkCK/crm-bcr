/* Rekap Data Penjualan (summary, cash-in matrix, print, and payment schedule modal) */
import {
  cfg,
  PAGE_SIZE,
  CURRENT_REKAP_YEAR,
  state,
  esc,
  rp,
  fmtDate,
  toast,
  api,
  openModal,
  paginate,
  renderPagination,
  toggleResetBtn,
  calcCommissionPreview,
} from './core.js';

  // ------------------------------------------------------------------
  // REKAP DATA PENJUALAN (ADMIN - Ringkasan + Cash In 12 Bulan + Jadwal Vertikal)
  // ------------------------------------------------------------------
  function setRekapMode(mode) {
    state.rekapMode = mode === 'matrix' ? 'matrix' : 'summary';
    const sumTab = document.getElementById('rk-tab-summary');
    const matTab = document.getElementById('rk-tab-matrix');
    const isSummary = state.rekapMode === 'summary';
    sumTab?.classList.toggle('is-active', isSummary);
    sumTab?.setAttribute('aria-selected', isSummary ? 'true' : 'false');
    matTab?.classList.toggle('is-active', !isSummary);
    matTab?.setAttribute('aria-selected', !isSummary ? 'true' : 'false');
    renderRekap();
  }

  function getFilteredRekapRows() {
    const q = (document.getElementById('rekap-search')?.value || '').trim().toLowerCase();
    return (state.rekapRows || []).filter((r) => {
      if (state.rekapStatus !== 'all' && r.status !== state.rekapStatus) return false;
      if (q) {
        const hay = `${r.unit_code || ''} ${r.buyer_name || ''} ${r.sales_name || ''} ${r.payment_method || ''} ${r.periode || ''} ${r.due_date_note || ''} ${r.submission_code || ''}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });
  }

  function updateRekapExportLink() {
    const expBtn = document.getElementById('rekap-export-btn');
    if (!expBtn) return;
    const yearEl = document.getElementById('rekap-year-select');
    const year = yearEl ? yearEl.value : (state.rekapYear || CURRENT_REKAP_YEAR);
    const q = (document.getElementById('rekap-search')?.value || '').trim();
    const qs = new URLSearchParams({
      scope: 'rekap',
      year,
      status: state.rekapStatus || 'all',
      mode: state.rekapMode || 'summary',
    });
    if (q) qs.set('q', q);
    expBtn.href = `${cfg.baseUrl}/api/submissions/export?${qs.toString()}`;
  }

  function updateRekapResetBtn() {
    const q = (document.getElementById('rekap-search')?.value || '').trim();
    const yearEl = document.getElementById('rekap-year-select');
    const year = yearEl ? yearEl.value : (state.rekapYear || CURRENT_REKAP_YEAR);
    const isFiltered = q !== '' || state.rekapStatus !== 'all' || year !== CURRENT_REKAP_YEAR;
    toggleResetBtn('rekap-reset-btn', isFiltered);
    return isFiltered;
  }

  async function loadRekap() {
    const yearEl = document.getElementById('rekap-year-select');
    const year = yearEl ? yearEl.value : CURRENT_REKAP_YEAR;
    state.rekapYear = year;
    updateRekapResetBtn();
    updateRekapExportLink();
    try {
      const data = await api(`/api/submissions/rekap?year=${encodeURIComponent(year)}`);
      if (data.rate_pct !== undefined) {
        state.commissionRatePct = Number(data.rate_pct);
      }
      if (Array.isArray(data.rules)) {
        state.commissionRules = data.rules;
      }
      state.rekapRows = data.rows || [];
      state.rekapMonths = data.months || [];
      state.rekapPage = 1;
      renderRekap();
    } catch (e) {
      toast(e.message, true);
    }
  }

  function onRekapSearch() {
    state.rekapPage = 1;
    renderRekap();
  }

  function setRekapStatus(val) {
    state.rekapStatus = val;
    state.rekapPage = 1;
    renderRekap();
  }

  function resetRekapFilter() {
    state.rekapStatus = 'all';
    state.rekapPage = 1;
    const qEl = document.getElementById('rekap-search');
    const sEl = document.getElementById('rekap-status-select');
    const yEl = document.getElementById('rekap-year-select');
    if (qEl) qEl.value = '';
    if (sEl) sEl.value = 'all';
    if (yEl) yEl.value = CURRENT_REKAP_YEAR;
    loadRekap();
  }

  function printRekap() {
    const list = getFilteredRekapRows();
    const fmtNum = (n) => Number(n || 0).toLocaleString('en-US');
    const yearLabel = state.rekapYear === 'all' ? 'Semua Tahun' : `Tahun ${state.rekapYear}`;
    const stLabels = { all: 'Semua Status', Lunas: 'Lunas', Approved: 'Berjalan', Pending: 'Diproses', Revisi: 'Revisi / Kadaluarsa', Rejected: 'Ditolak' };
    const q = (document.getElementById('rekap-search')?.value || '').trim();
    const parts = [yearLabel, state.rekapMode === 'matrix' ? 'Cash In Bulanan' : 'Ringkasan', `Status: ${stLabels[state.rekapStatus] || state.rekapStatus}`];
    if (q) parts.push(`Pencarian: "${q}"`);

    const sumPriceAll = list.reduce((a, r) => a + Number(r.price || 0), 0);
    const sumKomisiAll = list.reduce((a, r) => a + Number(r.commission ?? calcCommissionPreview(r.price, null).total), 0);
    const sumPaidAll = list.reduce((a, r) => a + Number(r.total_paid || 0), 0);
    const sumRemAll = list.reduce((a, r) => a + Number(r.remaining || 0), 0);

    let headHtml = '';
    let bodyHtml = '';
    let footHtml = '';

    if (state.rekapMode === 'summary') {
      headHtml = `<tr><th>No.</th><th>Blok / Unit</th><th>Nama Pembeli</th><th>Nilai Jual</th><th>Total Komisi (SOP)</th><th>Cara Bayar</th><th>Total Terbayar</th><th>Sisa</th><th>Status</th><th>Progress</th></tr>`;
      bodyHtml = list.length === 0
        ? '<tr><td colspan="10" style="text-align:center;color:#647871;padding:18px">Tidak ada data rekap yang sesuai dengan filter.</td></tr>'
        : list.map((r, i) => `<tr>
            <td style="text-align:center">${i + 1}</td>
            <td style="text-align:center">${esc(r.unit_code)}</td>
            <td>${esc(r.buyer_name)}<div style="font-size:9.5px;color:#647871">${esc(r.sales_name || '-')} · ${esc(r.periode || '')}</div></td>
            <td style="text-align:right">${esc(fmtNum(r.price))}</td>
            <td style="text-align:right">${esc(fmtNum(r.commission ?? calcCommissionPreview(r.price, null).total))}</td>
            <td>${esc(r.payment_method || '-')}</td>
            <td style="text-align:right">${esc(fmtNum(r.total_paid))}</td>
            <td style="text-align:right">${esc(fmtNum(r.remaining))}</td>
            <td style="text-align:center">${esc(r.is_expired_revisi ? 'Kadaluarsa (3 Hari)' : (stLabels[r.status] || r.status))}</td>
            <td style="text-align:center">${Number(r.progress_pct || 0)}%</td>
          </tr>`).join('');
      footHtml = `<tr><td colspan="3">Total (${list.length} data)</td><td style="text-align:right">${esc(fmtNum(sumPriceAll))}</td><td style="text-align:right">${esc(fmtNum(sumKomisiAll))}</td><td></td><td style="text-align:right">${esc(fmtNum(sumPaidAll))}</td><td style="text-align:right">${esc(fmtNum(sumRemAll))}</td><td colspan="2"></td></tr>`;
    } else {
      const months = state.rekapMonths || [];
      const baseCols = ['No.', 'Blok / Unit', 'Nama Pembeli', 'Nilai Jual', 'Total Komisi (SOP)', 'Sales', 'Cara Bayar'];
      headHtml = '<tr>' + baseCols.map((h) => `<th>${esc(h)}</th>`).join('') + months.map((m) => `<th>${esc(m.label)}</th>`).join('') + '</tr>';
      const totalCols = baseCols.length + months.length;
      bodyHtml = list.length === 0
        ? `<tr><td colspan="${totalCols}" style="text-align:center;color:#647871;padding:18px">Tidak ada data rekap yang sesuai dengan filter.</td></tr>`
        : list.map((r, i) => `<tr>
            <td style="text-align:center">${i + 1}</td>
            <td style="text-align:center">${esc(r.unit_code)}</td>
            <td>${esc(r.buyer_name)}</td>
            <td style="text-align:right">${esc(fmtNum(r.price))}</td>
            <td style="text-align:right">${esc(fmtNum(r.commission ?? calcCommissionPreview(r.price, null).total))}</td>
            <td>${esc(r.sales_name)}</td>
            <td>${esc(r.payment_method)}</td>
            ${months.map((m) => {
              const hasKey = r.cash_in && Object.prototype.hasOwnProperty.call(r.cash_in, m.ym);
              return `<td style="text-align:right">${hasKey ? esc(fmtNum(r.cash_in[m.ym])) : ''}</td>`;
            }).join('')}
          </tr>`).join('');
      footHtml = `<tr><td colspan="3">Total (${list.length} data)</td><td style="text-align:right">${esc(fmtNum(sumPriceAll))}</td><td style="text-align:right">${esc(fmtNum(sumKomisiAll))}</td><td colspan="2"></td>${months.map((m) => {
        const s = list.reduce((a, r) => a + Number((r.cash_in && r.cash_in[m.ym]) || 0), 0);
        return `<td style="text-align:right">${s > 0 ? esc(fmtNum(s)) : ''}</td>`;
      }).join('')}</tr>`;
    }

    const w = window.open('', '_blank', 'width=1160,height=760');
    if (!w) {
      toast('Popup diblokir browser. Izinkan popup untuk mencetak.', true);
      return;
    }
    w.document.write(`<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Rekap Data Penjualan - Bumi Citra Regency</title>
      <style>
        @page { size: A4 landscape; margin: 10mm; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { font-family: Arial, sans-serif; color: #11241f; margin: 0; padding: 14px; font-size: ${state.rekapMode === 'matrix' ? '8.5px' : '10.5px'}; }
        h1 { margin: 0 0 4px; font-size: 16px; color: #113b31; }
        .sub { margin: 0 0 10px; color: #4b6059; font-size: 10.5px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #cbd5e1; padding: ${state.rekapMode === 'matrix' ? '4px 5px' : '6px 8px'}; vertical-align: middle; white-space: nowrap; }
        th { background: #113b31; color: #fff; font-weight: 600; text-align: center; }
        tbody tr:nth-child(even) td { background: #f7faf8; }
        tfoot td { background: #e6f2ee; color: #113b31; font-weight: 400; border-top: 2px solid #113b31; }
      </style></head><body>
      <h1>Rekap Data Penjualan - Bumi Citra Regency</h1>
      <p class="sub">${esc(parts.join(' · '))} &middot; ${list.length} data &middot; Dicetak ${esc(fmtDate(new Date().toISOString()))}</p>
      <table><thead>${headHtml}</thead><tbody>${bodyHtml}</tbody><tfoot>${footHtml}</tfoot></table>
      <script>window.onload = function(){ setTimeout(function(){ window.print(); }, 120); };<\/script>
      </body></html>`);
    w.document.close();
  }

  function setRekapPage(p) {
    state.rekapPage = p;
    renderRekap();
  }

  function renderRekap() {
    updateRekapExportLink();
    const isFiltered = updateRekapResetBtn();
    const thead = document.getElementById('rekap-thead');
    const tbody = document.getElementById('rekap-tbody');
    const tfoot = document.getElementById('rekap-tfoot');
    if (!thead || !tbody || !tfoot) return;

    const tableEl = thead.closest('table');
    if (tableEl) tableEl.classList.toggle('is-matrix', state.rekapMode === 'matrix');

    const list = getFilteredRekapRows();

    const sumPriceAll = list.reduce((a, r) => a + Number(r.price || 0), 0);
    const sumKomisiAll = list.reduce((a, r) => a + Number(r.commission ?? calcCommissionPreview(r.price, null).total), 0);
    const sumPaidAll = list.reduce((a, r) => a + Number(r.total_paid || 0), 0);
    const sumRemAll = list.reduce((a, r) => a + Number(r.remaining || 0), 0);
    const setTxt = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
    setTxt('rk-cnt-total', String(list.length));
    setTxt('rk-sum-price', rp(sumPriceAll));
    setTxt('rk-sum-paid', rp(sumPaidAll));
    setTxt('rk-sum-rem', rp(sumRemAll));

    const fmtNum = (n) => Number(n || 0).toLocaleString('en-US');
    const pg = paginate(list, state.rekapPage, PAGE_SIZE);
    state.rekapPage = pg.page;
    renderPagination('rekap-pagination', pg, 'setRekapPage');
    const startNo = (pg.page - 1) * PAGE_SIZE + 1;

    if (state.rekapMode === 'summary') {
      const cols = ['No.', 'Blok / Unit', 'Nama Pembeli', 'Nilai Jual', 'Total Komisi (SOP)', 'Cara Bayar', 'Total Terbayar', 'Sisa', 'Progress'];
      thead.innerHTML = '<tr>' + cols.map((h) => `<th scope="col">${esc(h)}</th>`).join('') + '</tr>';

      if (pg.rows.length === 0) {
        tbody.innerHTML = `<tr><td colspan="${cols.length}" class="bcr-empty">${isFiltered ? 'Tidak ada data rekap yang sesuai dengan filter. Klik Reset untuk menampilkan semua data.' : 'Belum ada data rekap penjualan.'}</td></tr>`;
        tfoot.innerHTML = '';
        return;
      }

      tbody.innerHTML = pg.rows
        .map((r, i) => {
          const canEdit = r.source === 'contract' && Number(r.id) > 0;
          const pct = Math.min(100, Math.max(0, Number(r.progress_pct || 0)));
          const komisiVal = Number(r.commission ?? calcCommissionPreview(r.price, null).total);
          const rowClick = canEdit
            ? `class="bcr-clickable-row" title="Klik untuk lihat & catat jadwal cicilan" onclick="BCR.openRekapSchedule(${r.id})"`
            : '';
          return `
            <tr ${rowClick}>
              <td>${startNo + i}</td>
              <td class="cell-name">${esc(r.unit_code)}</td>
              <td>${esc(r.buyer_name)}<div style="font-size:11.5px;color:var(--t-muted)">Sales: ${esc(r.sales_name || '-')} &middot; ${esc(r.periode || '')}</div></td>
              <td class="cell-price" style="text-align:end">${esc(fmtNum(r.price))}</td>
              <td class="cell-price bcr-txt-ok" style="text-align:end">${esc(fmtNum(komisiVal))}</td>
              <td>${esc(r.payment_method)}<div style="font-size:11.5px;color:var(--t-muted)">${esc(r.due_date_note || '')}</div></td>
              <td class="cell-price bcr-txt-ok" style="text-align:end">${esc(fmtNum(r.total_paid))}</td>
              <td class="cell-price ${Number(r.remaining) > 0 ? 'bcr-txt-warn' : 'bcr-txt-done'}" style="text-align:end">${esc(fmtNum(r.remaining))}</td>
              <td>
                <div class="bcr-prog-wrap">
                  <div class="bcr-prog-bar"><i style="width:${pct}%"></i></div>
                  <span class="bcr-prog-val">${pct}%</span>
                </div>
              </td>
            </tr>`;
        })
        .join('');

      tfoot.innerHTML = `
        <tr class="bcr-rekap-total">
          <td colspan="3">Total (${list.length} kontrak)</td>
          <td style="text-align:end">${esc(fmtNum(sumPriceAll))}</td>
          <td style="text-align:end">${esc(fmtNum(sumKomisiAll))}</td>
          <td></td>
          <td style="text-align:end">${esc(fmtNum(sumPaidAll))}</td>
          <td style="text-align:end">${esc(fmtNum(sumRemAll))}</td>
          <td></td>
        </tr>`;
      return;
    }

    // Matrix mode: max 12 month columns for selected year
    const months = state.rekapMonths || [];
    const baseCols = ['No.', 'Blok / Unit', 'Nama Pembeli', 'Nilai Jual', 'Total Komisi (SOP)', 'Sales', 'Cara Bayar'];
    thead.innerHTML =
      '<tr>' +
      baseCols.map((h) => `<th scope="col">${esc(h)}</th>`).join('') +
      months.map((m) => `<th scope="col" style="text-align:end">${esc(m.label)}</th>`).join('') +
      '</tr>';

    const totalCols = baseCols.length + months.length;
    if (pg.rows.length === 0) {
      tbody.innerHTML = `<tr><td colspan="${totalCols}" class="bcr-empty">${isFiltered ? 'Tidak ada data rekap yang sesuai dengan filter. Klik Reset untuk menampilkan semua data.' : 'Belum ada data rekap penjualan.'}</td></tr>`;
      tfoot.innerHTML = '';
      return;
    }

    tbody.innerHTML = pg.rows
      .map((r, i) => {
        const canEdit = r.source === 'contract' && Number(r.id) > 0;
        const komisiVal = Number(r.commission ?? calcCommissionPreview(r.price, null).total);
        const monthCells = months
          .map((m) => {
            const hasKey = r.cash_in && Object.prototype.hasOwnProperty.call(r.cash_in, m.ym);
            const v = hasKey ? Number(r.cash_in[m.ym] || 0) : null;
            const clickAttr = canEdit
              ? `class="bcr-rekap-cell" title="Klik untuk catat/ubah ${esc(m.label)}" onclick="event.stopPropagation();BCR.openRekapSchedule(${r.id}, '${esc(m.ym)}')"`
              : '';
            return `<td style="text-align:end" ${clickAttr}>${hasKey ? esc(fmtNum(v)) : ''}</td>`;
          })
          .join('');
        const rowClick = canEdit
          ? `class="bcr-clickable-row" onclick="BCR.openRekapSchedule(${r.id})"`
          : '';
        return `
          <tr ${rowClick}>
            <td>${startNo + i}</td>
            <td class="cell-name">${esc(r.unit_code)}</td>
            <td>${esc(r.buyer_name)}</td>
            <td class="cell-price" style="text-align:end">${esc(fmtNum(r.price))}</td>
            <td class="cell-price bcr-txt-ok" style="text-align:end">${esc(fmtNum(komisiVal))}</td>
            <td>${esc(r.sales_name)}</td>
            <td>${esc(r.payment_method)}</td>
            ${monthCells}
          </tr>`;
      })
      .join('');

    const monthTotals = months
      .map((m) => {
        const s = list.reduce((a, r) => a + Number((r.cash_in && r.cash_in[m.ym]) || 0), 0);
        return `<td style="text-align:end">${s > 0 ? esc(fmtNum(s)) : ''}</td>`;
      })
      .join('');
    tfoot.innerHTML = `
      <tr class="bcr-rekap-total">
        <td colspan="3">Total (${list.length} data)</td>
        <td style="text-align:end">${esc(fmtNum(sumPriceAll))}</td>
        <td style="text-align:end">${esc(fmtNum(sumKomisiAll))}</td>
        <td colspan="2"></td>
        ${monthTotals}
      </tr>`;
  }

  let schedModalState = { contract: null, scheds: [], year: 'all', focusYm: '' };

  async function openRekapSchedule(id, focusYm = '') {
    try {
      const data = await api(`/api/submissions/rekap/${id}/schedule`);
      const c = data.contract;
      const scheds = data.schedules || [];
      const years = [...new Set(scheds.map((s) => String(s.period_ym || '').slice(0, 4)).filter((y) => /^\d{4}$/.test(y)))].sort();
      let defaultYear = 'all';
      if (focusYm && /^\d{4}/.test(focusYm)) {
        defaultYear = focusYm.slice(0, 4);
      } else if (years.length > 0) {
        const curY = String(state.rekapYear && state.rekapYear !== 'all' ? state.rekapYear : CURRENT_REKAP_YEAR);
        defaultYear = years.includes(curY) ? curY : years[0];
      }
      schedModalState = { contract: c, scheds, year: defaultYear, focusYm };
      renderRekapScheduleModal(Boolean(focusYm));
    } catch (e) {
      toast(e.message, true);
    }
  }

  function setScheduleYear(year, focusTab = false) {
    const form = document.getElementById('rekap-pay-form');
    const keepOpen = Boolean(form && getComputedStyle(form).display !== 'none');
    const draft = keepOpen
      ? {
          ym: document.getElementById('rp_ym')?.value || '',
          amount: document.getElementById('rp_amount')?.value || '',
          note: document.getElementById('rp_note')?.value || '',
        }
      : null;
    schedModalState.year = year;
    renderRekapScheduleModal(keepOpen, draft);
    if (focusTab) {
      document.querySelector(`.bcr-sched-year-btn[data-year="${CSS.escape(String(year))}"]`)?.focus();
    }
  }

  function onScheduleYearKeydown(e) {
    const keys = ['ArrowLeft', 'ArrowRight', 'Home', 'End'];
    if (!keys.includes(e.key)) return;
    const tabs = [...document.querySelectorAll('.bcr-sched-year-btn')];
    if (tabs.length === 0) return;
    const idx = tabs.indexOf(e.currentTarget);
    if (idx < 0) return;
    e.preventDefault();
    let nextIdx = idx;
    if (e.key === 'ArrowRight') nextIdx = (idx + 1) % tabs.length;
    else if (e.key === 'ArrowLeft') nextIdx = (idx - 1 + tabs.length) % tabs.length;
    else if (e.key === 'Home') nextIdx = 0;
    else if (e.key === 'End') nextIdx = tabs.length - 1;
    const nextYear = tabs[nextIdx].dataset.year || 'all';
    setScheduleYear(nextYear, true);
  }

  function toggleScheduleForm(show) {
    const form = document.getElementById('rekap-pay-form');
    const trigger = document.getElementById('sched-add-btn');
    if (form) form.style.display = show ? 'block' : 'none';
    if (trigger) trigger.style.display = show ? 'none' : '';
    if (show) document.getElementById('rp_amount')?.focus();
  }

  function renderRekapScheduleModal(openFormInitially = false, draft = null) {
    const c = schedModalState.contract;
    const scheds = schedModalState.scheds || [];
    if (!c) return;

    const paidTotal = scheds.reduce((a, s) => a + Number(s.amount_paid || 0), 0);
    const rem = Math.max(0, Number(c.price || 0) - paidTotal);
    const years = [...new Set(scheds.map((s) => String(s.period_ym || '').slice(0, 4)).filter((y) => /^\d{4}$/.test(y)))].sort();
    const activeYear = schedModalState.year || 'all';
    const filtered = activeYear === 'all'
      ? scheds
      : scheds.filter((s) => String(s.period_ym || '').startsWith(activeYear + '-'));

    const initialFocusYm = schedModalState.focusYm;
    schedModalState.focusYm = '';
    const defaultYm = draft?.ym || initialFocusYm || (filtered[filtered.length - 1]?.period_ym || `${activeYear !== 'all' ? activeYear : CURRENT_REKAP_YEAR}-01`);
    const existing = scheds.find((s) => s.period_ym === defaultYm);
    const defaultAmt = draft ? draft.amount : (existing ? (Number(existing.amount_paid || 0) > 0 ? Number(existing.amount_paid) : (Number(existing.amount_due || 0) > 0 ? Number(existing.amount_due) : '')) : '');
    const defaultNote = draft ? draft.note : (existing?.note || '');
    const canEditPay = Boolean(cfg.user.isAdmin);
    const schedCols = canEditPay ? 6 : 5;

    const yearTabsHtml = years.length > 1
      ? `<div class="bcr-sched-years" role="tablist" aria-label="Filter tahun jadwal">
          ${years.map((y) => {
            const cnt = scheds.filter((s) => String(s.period_ym || '').startsWith(y + '-')).length;
            const active = activeYear === y;
            return `<button type="button" role="tab" aria-selected="${active ? 'true' : 'false'}" aria-controls="bcr-sched-panel" tabindex="${active ? '0' : '-1'}" data-year="${esc(y)}" class="bcr-sched-year-btn${active ? ' is-active' : ''}" onclick="BCR.setScheduleYear('${esc(y)}')" onkeydown="BCR.onScheduleYearKeydown(event)">${esc(y)} (${cnt})</button>`;
          }).join('')}
          <button type="button" role="tab" aria-selected="${activeYear === 'all' ? 'true' : 'false'}" aria-controls="bcr-sched-panel" tabindex="${activeYear === 'all' ? '0' : '-1'}" data-year="all" class="bcr-sched-year-btn${activeYear === 'all' ? ' is-active' : ''}" onclick="BCR.setScheduleYear('all')" onkeydown="BCR.onScheduleYearKeydown(event)">Semua (${scheds.length})</button>
        </div>`
      : '';

    const schedRows =
      filtered.length === 0
        ? `<tr><td colspan="${schedCols}" class="bcr-empty">Belum ada jadwal pembayaran untuk filter ini.</td></tr>`
        : filtered
            .map((s) => {
              const isPaid = Number(s.amount_paid || 0) > 0;
              const fillAmt = isPaid ? Number(s.amount_paid || 0) : Number(s.amount_due || 0);
              const statusLow = String(s.status || '').toLowerCase();
              const badgeCls = statusLow === 'sebagian' ? 'info' : (isPaid ? 'success' : 'warning');
              const badgeLbl = s.status || (isPaid ? 'Lunas' : 'Belum Bayar');
              return `
              <tr${canEditPay ? ` class="bcr-clickable-row" data-ym="${esc(s.period_ym)}" data-amount="${fillAmt}" data-note="${esc(s.note || '')}" onclick="BCR.fillScheduleEdit(this.dataset.ym, Number(this.dataset.amount), this.dataset.note)"` : ''}>
                <td><span class="bcr-mono">${esc(s.period_ym)}</span></td>
                <td style="text-align:end;color:var(--t-muted)">${Number(s.amount_due || 0) > 0 ? esc(rp(s.amount_due)) : '-'}</td>
                <td style="text-align:end">${isPaid ? esc(rp(s.amount_paid)) : '-'}</td>
                <td><span class="badge ${badgeCls} dot">${esc(badgeLbl)}</span></td>
                <td style="font-size:12px;color:var(--t-muted)">${esc(s.note || '-')}</td>
                ${canEditPay ? `<td style="text-align:end"><button type="button" class="btn btn--ghost btn--sm" data-ym="${esc(s.period_ym)}" data-amount="${fillAmt}" data-note="${esc(s.note || '')}" onclick="event.stopPropagation();BCR.fillScheduleEdit(this.dataset.ym, Number(this.dataset.amount), this.dataset.note)">${isPaid ? 'Edit' : 'Catat'}</button></td>` : ''}
              </tr>`;
            })
            .join('');

    const schedCards =
      filtered.length === 0
        ? `<div class="bcr-empty">Belum ada jadwal pembayaran untuk filter ini.</div>`
        : filtered
            .map((s) => {
              const isPaid = Number(s.amount_paid || 0) > 0;
              const fillAmt = isPaid ? Number(s.amount_paid || 0) : Number(s.amount_due || 0);
              const statusLow = String(s.status || '').toLowerCase();
              const badgeCls = statusLow === 'sebagian' ? 'info' : (isPaid ? 'success' : 'warning');
              const badgeLbl = s.status || (isPaid ? 'Lunas' : 'Belum Bayar');
              return `
              <div class="bcr-sched-card">
                <div class="bcr-sched-card-top">
                  <span class="bcr-mono">${esc(s.period_ym)}</span>
                  <span class="badge ${badgeCls} dot">${esc(badgeLbl)}</span>
                </div>
                <div class="bcr-sched-card-grid">
                  <div>
                    <span class="bcr-sched-card-lbl">Tagihan</span>
                    <span class="bcr-sched-card-val">${Number(s.amount_due || 0) > 0 ? esc(rp(s.amount_due)) : '-'}</span>
                  </div>
                  <div>
                    <span class="bcr-sched-card-lbl">Terbayar</span>
                    <span class="bcr-sched-card-val ${isPaid ? 'bcr-txt-ok' : ''}">${isPaid ? esc(rp(s.amount_paid)) : '-'}</span>
                  </div>
                </div>
                ${s.note ? `<div class="bcr-sched-card-note">${esc(s.note)}</div>` : ''}
                ${canEditPay ? `<button type="button" class="btn btn--ghost btn--sm" data-ym="${esc(s.period_ym)}" data-amount="${fillAmt}" data-note="${esc(s.note || '')}" onclick="BCR.fillScheduleEdit(this.dataset.ym, Number(this.dataset.amount), this.dataset.note)">${isPaid ? 'Edit Pembayaran' : 'Catat Pembayaran'}</button>` : ''}
              </div>`;
            })
            .join('');

    const payFormHtml = canEditPay
      ? `
      <form id="rekap-pay-form" onsubmit="BCR.submitRekapPayment(event, ${c.id})" style="display:${openFormInitially ? 'block' : 'none'};padding:14px;border:1px solid var(--border);border-radius:10px;background:var(--bg-hover)">
        <div style="font-weight:600;font-size:13px;margin-bottom:4px">Catat / Ubah Pembayaran Bulan</div>
        <div class="bcr-req-note">* Wajib diisi</div>
        <div class="form-grid" style="grid-template-columns:1fr 1fr">
          <div class="field">
            <label class="field-label" for="rp_ym">Bulan<span class="bcr-req" aria-hidden="true">*</span></label>
            <input id="rp_ym" name="ym" class="input" type="month" value="${esc(defaultYm)}" required />
          </div>
          <div class="field">
            <label class="field-label" for="rp_amount">Nominal (Rp)<span class="bcr-req" aria-hidden="true">*</span></label>
            <input id="rp_amount" name="amount" class="input" type="number" min="0" value="${esc(defaultAmt)}" placeholder="0 untuk hapus" required />
          </div>
          <div class="field span-2">
            <label class="field-label" for="rp_note">Catatan (opsional)</label>
            <input id="rp_note" name="note" class="input" value="${esc(defaultNote)}" placeholder="No. transfer / keterangan" />
          </div>
        </div>
        <div class="form-actions" style="margin-top:12px">
          <button type="button" class="btn btn--ghost" onclick="BCR.toggleScheduleForm(false)">Batal</button>
          <button type="submit" class="btn btn--primary">Simpan Pembayaran</button>
        </div>
      </form>`
      : '';

    openModal(
      `Jadwal Pembayaran: ${c.unit_code}`,
      `
      <div class="bcr-info-grid bcr-sched-summary">
        <div class="bcr-info-item"><span>Blok / Unit</span><b>${esc(c.unit_code)}</b></div>
        <div class="bcr-info-item"><span>Pembeli</span><b>${esc(c.buyer_name)}</b></div>
        <div class="bcr-info-item"><span>Nilai Jual</span><b>${esc(rp(c.price))}</b></div>
        <div class="bcr-info-item"><span>Total Terbayar</span><b class="bcr-txt-ok">${esc(rp(paidTotal))}</b></div>
        <div class="bcr-info-item"><span>Sisa Piutang</span><b class="${rem > 0 ? 'bcr-txt-warn' : 'bcr-txt-done'}">${esc(rp(rem))}</b></div>
        <div class="bcr-info-item"><span>Cara Bayar</span><b>${esc(c.payment_label || '-')}</b></div>
      </div>
      ${payFormHtml}
      <div>
        <div class="bcr-sched-head">
          <span class="bcr-sched-title">Riwayat Jadwal (${filtered.length} dari ${scheds.length} bulan)</span>
          ${canEditPay ? `<button type="button" class="btn btn--primary btn--sm" id="sched-add-btn" style="${openFormInitially ? 'display:none' : ''}" onclick="BCR.toggleScheduleForm(true)">Catat Pembayaran</button>` : ''}
        </div>
        ${yearTabsHtml}
        <div id="bcr-sched-panel" role="tabpanel">
          <div class="bcr-sched-table-wrap table-scroll" style="max-height:320px;overflow-y:auto">
            <table class="table">
              <thead><tr><th>Bulan</th><th style="text-align:end">Tagihan</th><th style="text-align:end">Terbayar</th><th>Status</th><th>Catatan</th>${canEditPay ? '<th style="text-align:end">Aksi</th>' : ''}</tr></thead>
              <tbody>${schedRows}</tbody>
            </table>
          </div>
          <div class="bcr-sched-cards">${schedCards}</div>
        </div>
      </div>`
    );
  }

  function fillScheduleEdit(ym, amount, note) {
    toggleScheduleForm(true);
    const yEl = document.getElementById('rp_ym');
    const aEl = document.getElementById('rp_amount');
    const nEl = document.getElementById('rp_note');
    if (yEl) yEl.value = ym;
    if (aEl) aEl.value = Number(amount || 0) > 0 ? amount : '';
    if (nEl) nEl.value = note;
    const form = document.getElementById('rekap-pay-form');
    form?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    aEl?.focus();
  }

  async function submitRekapPayment(e, id) {
    e.preventDefault();
    const f = e.target;
    const ym = f.ym.value;
    const amount = Number(f.amount.value || 0);
    const note = (f.note?.value || '').trim();
    try {
      const data = await api(`/api/submissions/rekap/${id}/payment`, {
        method: 'POST',
        body: JSON.stringify({ ym, amount, note }),
      });
      toast(data.message || 'Pembayaran berhasil disimpan.');
      await loadRekap();
      openRekapSchedule(id, ym);
    } catch (err) {
      toast(err.message, true);
    }
  }

export {
  loadRekap,
  setRekapMode,
  onRekapSearch,
  setRekapStatus,
  resetRekapFilter,
  printRekap,
  setRekapPage,
  openRekapSchedule,
  setScheduleYear,
  onScheduleYearKeydown,
  toggleScheduleForm,
  fillScheduleEdit,
  submitRekapPayment,
};
