/* Bumi Citra Regency — Pengajuan & Approval App (Adminator 2026 UI) */
(function () {
  const cfg = window.BCR_CONFIG || {};
  const PAGE_SIZE = 10;
  const DASH_PAGE_SIZE = 5;

  const state = {
    recent: [],
    submissions: [],
    units: [],
    users: [],
    subFilter: 'all',
    unitFilter: 'all',
    userFilter: 'all',
    mapScale: 1,
    mapX: 0,
    mapY: 0,
    mapInit: false,
    dashPage: 1,
    subPage: 1,
    unitPage: 1,
    userPage: 1,
    rekapRows: [],
    rekapMonths: [],
    rekapYear: '2026',
    rekapMode: 'summary',
    rekapStatus: 'all',
    rekapPage: 1,
    logEntries: [],
    logPage: 1,
    revealedPw: {},
  };

  const STAGES = [
    { no: 1, short: 'Admin', label: 'Admin', color: 'var(--info)' },
    { no: 2, short: 'SM', label: 'Sales Manager (SM)', color: 'var(--warning)' },
    { no: 3, short: 'GM', label: 'General Manager (GM)', color: 'var(--purple)' },
    { no: 4, short: 'DM', label: 'Direktur Marketing (DM)', color: 'var(--success)' },
  ];

  const esc = (v) =>
    String(v ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');

  const rp = (n) => 'Rp ' + Number(n || 0).toLocaleString('id-ID');

  const fmtDate = (str) => {
    if (!str) return '-';
    const d = new Date(String(str).replace(' ', 'T'));
    if (isNaN(d.getTime())) return str;
    return d.toLocaleDateString('id-ID', {
      day: '2-digit',
      month: 'short',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    });
  };

  let toastTimer = null;
  function mountToastHost() {
    const el = document.getElementById('toast');
    if (!el) return null;
    const openDlg = document.querySelector('dialog[open]');
    const target = openDlg || document.body;
    if (el.parentElement !== target) target.appendChild(el);
    return el;
  }

  function rescueToast() {
    const el = document.getElementById('toast');
    if (el && el.parentElement !== document.body) {
      document.body.appendChild(el);
    }
  }

  function toast(msg, isErr = false) {
    const el = mountToastHost();
    if (!el) return;
    el.textContent = msg;
    el.className = 'bcr-toast show' + (isErr ? ' err' : '');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
      el.className = 'bcr-toast';
    }, 3200);
  }

  async function api(path, options = {}) {
    const headers = Object.assign(
      {
        Accept: 'application/json',
        [cfg.csrfHeader || 'X-CSRF-TOKEN']: cfg.csrfHash || '',
      },
      options.headers || {}
    );
    if (options.body && !(options.body instanceof FormData)) {
      headers['Content-Type'] = 'application/json';
    }
    const res = await fetch(cfg.baseUrl + path, Object.assign({}, options, { headers }));
    let data = {};
    try {
      data = await res.json();
    } catch (e) {}
    if (data.csrf_hash) {
      cfg.csrfHash = data.csrf_hash;
    }
    if (!res.ok || data.ok === false) {
      throw new Error(data.message || 'Terjadi kesalahan pada server.');
    }
    return data;
  }

  function menu(open) {
    document.body.classList.toggle('has-drawer-open', Boolean(open));
  }

  function toggleSidebar() {
    const collapsed = document.body.classList.toggle('has-sidebar-collapsed');
    try {
      localStorage.setItem('bcr-sidebar-collapsed', collapsed ? '1' : '0');
    } catch (e) {}
  }

  function toggleTheme() {
    const root = document.documentElement;
    const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
    root.dataset.theme = next;
    try {
      localStorage.setItem('dash26-theme', next);
    } catch (e) {}
  }

  function openModal(title, bodyHtml, footHtml = '') {
    rescueToast();
    const dlg = document.getElementById('modal');
    dlg.innerHTML = `
      <div class="modal-head">
        <h3 class="modal-title">${esc(title)}</h3>
        <button type="button" class="icon-btn" onclick="BCR.closeModal()" aria-label="Tutup">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 6l12 12M6 18 18 6"/></svg>
        </button>
      </div>
      <div class="modal-body">${bodyHtml}</div>
      ${footHtml ? `<div class="modal-foot">${footHtml}</div>` : ''}
    `;
    if (!dlg.open) dlg.showModal();
  }

  function closeModal() {
    rescueToast();
    const dlg = document.getElementById('modal');
    if (dlg && dlg.open) dlg.close();
  }

  const EYE_OPEN_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" width="17" height="17" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
  const EYE_OFF_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" width="17" height="17" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';

  function toggleFieldPw(inputId, btn) {
    const el = document.getElementById(inputId);
    if (!el) return;
    const show = el.type === 'password';
    el.type = show ? 'text' : 'password';
    if (btn) {
      btn.innerHTML = show ? EYE_OFF_SVG : EYE_OPEN_SVG;
      btn.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
      btn.setAttribute('title', show ? 'Sembunyikan password' : 'Tampilkan password');
    }
  }

  function statusBadge(status) {
    const s = String(status || '').toLowerCase();
    if (s === 'approved' || s === 'disetujui') return `<span class="badge success dot">Disetujui</span>`;
    if (s === 'rejected' || s === 'ditolak') return `<span class="badge danger dot">Ditolak</span>`;
    return `<span class="badge warning dot">Diproses</span>`;
  }

  function normalizeUnitStatus(status) {
    const s = String(status || '').trim().toLowerCase();
    if (s === 'tersedia') return 'Tersedia';
    if (s === 'menunggu approval' || s.includes('menunggu') || s.includes('pending') || s.includes('booking')) return 'Menunggu Approval';
    if (s === 'terjual') return 'Terjual';
    return 'Tersedia';
  }

  function unitBadge(status) {
    const st = normalizeUnitStatus(status);
    if (st === 'Tersedia') return `<span class="badge success dot">Tersedia</span>`;
    if (st === 'Menunggu Approval') return `<span class="badge warning dot">Menunggu Approval</span>`;
    return `<span class="badge danger dot">Terjual</span>`;
  }

  function renderMiniSteps(sub) {
    const st = sub.status;
    const curr = Number(sub.current_stage || 1);
    const logs = sub.approvals || [];
    const rejStage = logs.find((l) => l.decision === 'Rejected')?.stage_no;
    return (
      `<div class="bcr-steps">` +
      STAGES.map((stg, idx) => {
        let cls = '';
        if (st === 'Approved' || stg.no < curr) {
          if (st === 'Rejected' && Number(rejStage) === stg.no) cls = 'is-rej';
          else if (st === 'Rejected' && stg.no > Number(rejStage)) cls = '';
          else cls = 'is-done';
        } else if (st === 'Rejected' && Number(rejStage) === stg.no) {
          cls = 'is-rej';
        } else if (st === 'Pending' && stg.no === curr) {
          cls = 'is-curr';
        }
        return (
          `<span class="bcr-step ${cls}" title="${esc(stg.label)}">${esc(stg.short)}</span>` +
          (idx < STAGES.length - 1 ? `<span class="bcr-arrow">&rarr;</span>` : '')
        );
      }).join('') +
      `</div>`
    );
  }

  function paginate(items, page, pageSize) {
    const total = items.length;
    const totalPages = Math.max(1, Math.ceil(total / pageSize));
    const safePage = Math.min(Math.max(1, page), totalPages);
    const start = (safePage - 1) * pageSize;
    return {
      rows: items.slice(start, start + pageSize),
      page: safePage,
      totalPages,
      total,
      from: total === 0 ? 0 : start + 1,
      to: Math.min(start + pageSize, total),
    };
  }

  function renderPagination(elId, pg, handlerName) {
    const el = document.getElementById(elId);
    if (!el) return;
    const info = `<span>${pg.total === 0 ? '0 data' : `Menampilkan ${pg.from}–${pg.to} dari ${pg.total} data`}</span>`;

    if (pg.total === 0) {
      el.innerHTML = info;
      return;
    }

    let pagesHtml = '';
    const startP = Math.max(1, pg.page - 2);
    const endP = Math.min(pg.totalPages, pg.page + 2);
    for (let p = startP; p <= endP; p++) {
      pagesHtml += `<button type="button" class="bcr-page-btn${p === pg.page ? ' is-active' : ''}" onclick="BCR.${handlerName}(${p})">${p}</button>`;
    }

    el.innerHTML = `
      ${info}
      <div class="bcr-pager" role="navigation" aria-label="Pagination">
        <button type="button" class="bcr-page-btn" ${pg.page <= 1 ? 'disabled' : ''} onclick="BCR.${handlerName}(${pg.page - 1})">&laquo;</button>
        ${pagesHtml}
        <button type="button" class="bcr-page-btn" ${pg.page >= pg.totalPages ? 'disabled' : ''} onclick="BCR.${handlerName}(${pg.page + 1})">&raquo;</button>
      </div>
    `;
  }

  // ------------------------------------------------------------------
  // DASHBOARD
  // ------------------------------------------------------------------
  async function loadDashboard() {
    try {
      const df = document.getElementById('dash-date-from')?.value || '';
      const dt = document.getElementById('dash-date-to')?.value || '';
      const qs = new URLSearchParams();
      if (df) qs.set('date_from', df);
      if (dt) qs.set('date_to', dt);
      const query = qs.toString() ? `?${qs.toString()}` : '';

      const data = await api(`/api/dashboard${query}`);
      const k = data.kpi || {};
      const myStage = cfg.user.approvalStage;
      const myRole = cfg.user.role || '';

      const firstLabel = myStage !== null ? `Menunggu ${myRole}` : 'Pengajuan Saya';
      const firstVal = myStage !== null ? (k.my_queue ?? 0) : (k.submissions_total ?? 0);

      const stats = [
        { label: firstLabel, val: firstVal },
        { label: 'Diproses', val: k.submissions_pending ?? 0 },
        { label: 'Disetujui', val: k.submissions_approved ?? 0 },
        { label: 'Ditolak', val: k.submissions_rejected ?? 0 },
      ];

      document.getElementById('dash-kpis').innerHTML = stats
        .map(
          (c) => `<div class="bcr-stat-item"><span>${esc(c.label)}</span><strong>${esc(c.val)}</strong></div>`
        )
        .join('');

      renderLineChart(data.trend || []);

      state.recent = data.recent || [];
      state.dashPage = 1;
      renderDashRecent();
    } catch (e) {
      toast(e.message, true);
    }
  }

  function applyDashDateFilter(e) {
    e.preventDefault();
    loadDashboard();
  }

  function resetDashDateFilter() {
    const df = document.getElementById('dash-date-from');
    const dt = document.getElementById('dash-date-to');
    if (df) df.value = '';
    if (dt) dt.value = '';
    loadDashboard();
  }

  function renderLineChart(points) {
    const wrap = document.getElementById('chart-line-wrap');
    if (!wrap) return;
    if (!points || points.length === 0) {
      wrap.innerHTML = `<div class="bcr-empty">Belum ada data pada rentang tanggal ini.</div>`;
      return;
    }

    const W = 760;
    const H = 220;
    const padL = 38;
    const padR = 20;
    const padT = 18;
    const padB = 34;
    const plotW = W - padL - padR;
    const plotH = H - padT - padB;
    const maxVal = Math.max(1, ...points.flatMap((p) => [Number(p.submitted || 0), Number(p.approved || 0)]));
    const yMax = Math.ceil(maxVal / 1) || 1;
    const stepX = points.length > 1 ? plotW / (points.length - 1) : 0;
    const xAt = (i) => (points.length > 1 ? padL + i * stepX : padL + plotW / 2);
    const yAt = (v) => padT + plotH - (Number(v || 0) / yMax) * plotH;

    const subCoords = points.map((p, i) => [xAt(i), yAt(p.submitted)]);
    const appCoords = points.map((p, i) => [xAt(i), yAt(p.approved)]);
    const linePath = (coords) => coords.map((c, i) => `${i === 0 ? 'M' : 'L'}${c[0].toFixed(1)},${c[1].toFixed(1)}`).join(' ');
    const areaPath = (coords) =>
      `${linePath(coords)} L${coords[coords.length - 1][0].toFixed(1)},${(padT + plotH).toFixed(1)} L${coords[0][0].toFixed(1)},${(padT + plotH).toFixed(1)} Z`;

    const gridSteps = 4;
    let gridHtml = '';
    for (let g = 0; g <= gridSteps; g++) {
      const val = Math.round((yMax / gridSteps) * g);
      const y = yAt(val);
      gridHtml += `<line x1="${padL}" y1="${y}" x2="${W - padR}" y2="${y}" stroke="var(--border)" stroke-dasharray="3 3" />`;
      gridHtml += `<text x="${padL - 8}" y="${y + 4}" text-anchor="end" font-size="11" fill="var(--t-muted)">${val}</text>`;
    }

    const skip = Math.max(1, Math.ceil(points.length / 10));
    const xLabels = points
      .map((p, i) =>
        i % skip === 0 || i === points.length - 1
          ? `<text x="${xAt(i)}" y="${H - 10}" text-anchor="middle" font-size="11" fill="var(--t-muted)">${esc(p.label)}</text>`
          : ''
      )
      .join('');

    const subDots = subCoords
      .map((c, i) => `<circle cx="${c[0]}" cy="${c[1]}" r="3.5" fill="#113B31"><title>${esc(points[i].label)}: ${points[i].submitted} pengajuan</title></circle>`)
      .join('');
    const appDots = appCoords
      .map((c, i) => `<circle cx="${c[0]}" cy="${c[1]}" r="3.5" fill="#4f8b75"><title>${esc(points[i].label)}: ${points[i].approved} disetujui</title></circle>`)
      .join('');

    wrap.innerHTML = `
      <svg class="bcr-line-svg" viewBox="0 0 ${W} ${H}" preserveAspectRatio="xMidYMid meet" role="img" aria-label="Grafik garis pengajuan dan persetujuan">
        ${gridHtml}
        <path d="${areaPath(subCoords)}" fill="#113B31" fill-opacity="0.08" />
        <path d="${linePath(subCoords)}" fill="none" stroke="#113B31" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" />
        <path d="${linePath(appCoords)}" fill="none" stroke="#4f8b75" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round" stroke-dasharray="5 3" />
        ${subDots}
        ${appDots}
        ${xLabels}
      </svg>`;
  }

  function setDashPage(p) {
    state.dashPage = p;
    renderDashRecent();
  }

  function renderDashRecent() {
    const tbody = document.getElementById('dash-recent');
    if (!tbody) return;
    const pg = paginate(state.recent, state.dashPage, DASH_PAGE_SIZE);
    state.dashPage = pg.page;
    renderPagination('dash-pagination', pg, 'setDashPage');

    if (pg.rows.length === 0) {
      tbody.innerHTML = `<tr><td colspan="7" class="bcr-empty">Belum ada pengajuan.</td></tr>`;
      return;
    }
    tbody.innerHTML = pg.rows
      .map(
        (s) => `
        <tr>
          <td class="cell-name">${esc(s.submission_code)}<div style="font-weight:400;font-size:12px;color:var(--t-muted)">${esc(fmtDate(s.submitted_at))}</div></td>
          <td><span class="bcr-mono">${esc(s.unit_code)}</span></td>
          <td><strong>${esc(s.buyer_name)}</strong><div style="font-size:12px;color:var(--t-muted)">${esc(s.buyer_phone)}</div></td>
          <td>${esc(s.sales_name)}</td>
          <td class="cell-price">${esc(rp(s.price))}</td>
          <td>${renderMiniSteps(s)}</td>
          <td style="text-align:end">
            <button type="button" class="btn btn--sm ${s.can_decide ? 'btn--primary' : 'btn--ghost'}" onclick="BCR.openSubmissionDetail(${s.id})">
              ${s.can_decide ? 'Proses' : 'Detail'}
            </button>
          </td>
        </tr>`
      )
      .join('');
  }

  // ------------------------------------------------------------------
  // PENGAJUAN & APPROVAL
  // ------------------------------------------------------------------
  async function loadSubmissions() {
    try {
      const data = await api('/api/submissions');
      state.submissions = data.submissions || [];
      renderSubmissions();
    } catch (e) {
      toast(e.message, true);
    }
  }

  function onSubSearch() {
    state.subPage = 1;
    renderSubmissions();
  }

  function setSubFilter(filter) {
    state.subFilter = filter;
    state.subPage = 1;
    renderSubmissions();
  }

  function setSubPage(p) {
    state.subPage = p;
    renderSubmissions();
  }

  function resetSubFilter() {
    state.subFilter = 'all';
    state.subPage = 1;
    const sel = document.getElementById('sub-status-select');
    const q = document.getElementById('sub-search');
    if (sel) sel.value = 'all';
    if (q) q.value = '';
    renderSubmissions();
  }

  function renderSubmissions() {
    const tbody = document.getElementById('sub-tbody');
    if (!tbody) return;
    const q = (document.getElementById('sub-search')?.value || '').trim().toLowerCase();
    const list = state.submissions.filter((s) => {
      if (state.subFilter === 'mine' && !s.can_decide) return false;
      if (['Pending', 'Approved', 'Rejected'].includes(state.subFilter) && s.status !== state.subFilter) return false;
      if (q) {
        const hay = `${s.submission_code} ${s.unit_code} ${s.buyer_name} ${s.buyer_phone} ${s.sales_name}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });

    const pg = paginate(list, state.subPage, PAGE_SIZE);
    state.subPage = pg.page;
    renderPagination('sub-pagination', pg, 'setSubPage');

    if (pg.rows.length === 0) {
      tbody.innerHTML = `<tr><td colspan="8" class="bcr-empty">Tidak ada data pengajuan.</td></tr>`;
      return;
    }

    tbody.innerHTML = pg.rows
      .map(
        (s) => `
        <tr>
          <td class="cell-name">${esc(s.submission_code)}<div style="font-weight:400;font-size:12px;color:var(--t-muted)">${esc(fmtDate(s.submitted_at))}</div></td>
          <td><span class="bcr-mono">${esc(s.unit_code)}</span></td>
          <td><strong>${esc(s.buyer_name)}</strong><div style="font-size:12px;color:var(--t-muted)">${esc(s.buyer_phone)}</div></td>
          <td>${esc(s.sales_name)}</td>
          <td class="cell-price">${esc(rp(s.price))}<div style="font-weight:400;font-size:12px;color:var(--t-muted)">${esc(s.payment_method)}</div></td>
          <td>${renderMiniSteps(s)}</td>
          <td>${statusBadge(s.status)}</td>
          <td style="text-align:end">
            <button type="button" class="btn btn--sm ${s.can_decide ? 'btn--primary' : 'btn--ghost'}" onclick="BCR.openSubmissionDetail(${s.id})">
              ${s.can_decide ? 'Proses' : 'Detail'}
            </button>
          </td>
        </tr>`
      )
      .join('');
  }

  async function openNewSubmission(preselectUnitId = null) {
    try {
      const data = await api('/api/units');
      state.units = data.units || [];
      const available = state.units.filter((u) => String(u.status).toLowerCase() === 'tersedia');
      if (available.length === 0) {
        toast('Belum ada unit rumah berstatus Tersedia.', true);
        return;
      }
      const opts = available
        .map(
          (u) =>
            `<option value="${u.id}" data-price="${u.base_price}" ${Number(preselectUnitId) === Number(u.id) ? 'selected' : ''}>${esc(u.code)} — ${esc(u.cluster_name)} (${esc(u.unit_type)}) · ${esc(rp(u.base_price))}</option>`
        )
        .join('');
      const firstUnit = available.find((u) => Number(u.id) === Number(preselectUnitId)) || available[0];

      openModal(
        'Buat Pengajuan Unit',
        `
        <form id="new-sub-form" onsubmit="BCR.submitNewSubmission(event)">
          <div class="form-grid">
            <div class="field span-2">
              <label class="field-label" for="sub_unit_id">Unit Rumah</label>
              <select id="sub_unit_id" name="unit_id" class="select" required onchange="BCR.syncUnitPrice()">
                ${opts}
              </select>
            </div>
            <div class="field">
              <label class="field-label" for="sub_buyer_name">Nama Pembeli</label>
              <input id="sub_buyer_name" name="buyer_name" class="input" placeholder="Nama lengkap pembeli" required />
            </div>
            <div class="field">
              <label class="field-label" for="sub_buyer_phone">No. HP / WhatsApp</label>
              <input id="sub_buyer_phone" name="buyer_phone" class="input" placeholder="08xxxxxxxxxx" required />
            </div>
            <div class="field">
              <label class="field-label" for="sub_payment_method">Cara Bayar</label>
              <input id="sub_payment_method" name="payment_method" class="input" list="bcr-payment-presets" placeholder="Contoh: KPR DP 0% / Cash Keras" value="KPR DP 0%" required />
              <datalist id="bcr-payment-presets">
                <option value="KPR DP 0%"></option>
                <option value="KPR DP 10%"></option>
                <option value="KPR DP 20% dicicil 24 bulan"></option>
                <option value="Cash Keras"></option>
                <option value="Installment 36 bulan"></option>
                <option value="Installment 10 Tahun"></option>
              </datalist>
            </div>
            <div class="field">
              <label class="field-label" for="sub_periode_label">Periode</label>
              <input id="sub_periode_label" name="periode_label" class="input" placeholder="Contoh: Desember 2026" />
            </div>
            <div class="field">
              <label class="field-label" for="sub_due_date_note">Jatuh Tempo</label>
              <input id="sub_due_date_note" name="due_date_note" class="input" placeholder="Contoh: Setiap Tanggal 25 / Lunas" />
            </div>
            <div class="field">
              <label class="field-label" for="sub_price">Nilai Jual (Rp)</label>
              <input id="sub_price" name="price" class="input" type="number" min="0" value="${esc(firstUnit.base_price)}" required />
            </div>
            <div class="field">
              <label class="field-label" for="sub_booking_fee">Booking Fee (Rp)</label>
              <input id="sub_booking_fee" name="booking_fee" class="input" type="number" min="0" value="5000000" />
            </div>
            <div class="field span-2">
              <label class="field-label" for="sub_sales_note">Catatan (opsional)</label>
              <textarea id="sub_sales_note" name="sales_note" class="textarea" placeholder="Tulis catatan pengajuan..."></textarea>
            </div>
          </div>
        </form>`,
        `
        <button type="button" class="btn btn--ghost" onclick="BCR.closeModal()">Batal</button>
        <button type="submit" form="new-sub-form" class="btn btn--primary">Kirim Pengajuan</button>`
      );
    } catch (e) {
      toast(e.message, true);
    }
  }

  function syncUnitPrice() {
    const sel = document.getElementById('sub_unit_id');
    const opt = sel?.options[sel.selectedIndex];
    const priceInput = document.getElementById('sub_price');
    if (opt && priceInput) priceInput.value = opt.dataset.price || 0;
  }

  async function submitNewSubmission(e) {
    e.preventDefault();
    const form = e.target;
    try {
      const data = await api('/api/submissions', {
        method: 'POST',
        body: JSON.stringify({
          unit_id: Number(form.unit_id.value),
          buyer_name: form.buyer_name.value.trim(),
          buyer_phone: form.buyer_phone.value.trim(),
          payment_method: form.payment_method.value.trim(),
          periode_label: form.periode_label.value.trim(),
          due_date_note: form.due_date_note.value.trim(),
          price: Number(form.price.value || 0),
          booking_fee: Number(form.booking_fee.value || 0),
          sales_note: form.sales_note.value.trim(),
        }),
      });
      closeModal();
      toast(data.message || 'Pengajuan berhasil dikirim.');
      refreshCurrentPage();
    } catch (err) {
      toast(err.message, true);
    }
  }

  async function openSubmissionDetail(id) {
    try {
      const data = await api(`/api/submissions/${id}`);
      const s = data.submission;
      const logs = s.approvals || [];

      const timelineHtml =
        logs.length === 0
          ? `<div class="bcr-empty">Belum ada riwayat catatan.</div>`
          : logs
              .map((l) => {
                const dec = String(l.decision || '').toLowerCase();
                const decText = dec === 'submitted' ? 'Diajukan' : dec === 'approved' ? 'Disetujui' : 'Ditolak';
                return `
                  <div class="bcr-tl-item ${dec}">
                    <div class="bcr-tl-top">
                      <strong>${esc(l.stage_label)} &middot; ${esc(decText)}</strong>
                      <span style="font-size:12px;color:var(--t-muted)">${esc(fmtDate(l.decided_at))}</span>
                    </div>
                    <div style="font-size:12px;color:var(--t-muted)">Oleh: ${esc(l.actor_name)} (${esc(l.actor_role)})</div>
                    <div class="bcr-tl-note">${esc(l.note || '-')}</div>
                  </div>`;
              })
              .join('');

      const decisionHtml = s.can_decide
        ? `
          <div class="bcr-decision">
            <strong>Keputusan Tahap ${esc(s.current_stage)} — ${esc(s.stage_label)}</strong>
            <div class="field">
              <label class="field-label" for="dec_note">Catatan (wajib jika menolak)</label>
              <textarea id="dec_note" class="textarea" placeholder="Tulis catatan..."></textarea>
            </div>
            <div class="form-actions" style="margin-top:0">
              <button type="button" class="btn btn--primary" onclick="BCR.submitDecision(${s.id}, 'approve')">Setujui</button>
              <button type="button" class="btn btn--danger" onclick="BCR.submitDecision(${s.id}, 'reject')">Tolak</button>
            </div>
          </div>`
        : '';

      openModal(
        `Detail ${s.submission_code}`,
        `
        <div class="bcr-info-grid">
          <div class="bcr-info-item"><span>Unit</span><b>${esc(s.unit_code)}</b></div>
          <div class="bcr-info-item"><span>Status</span><div>${statusBadge(s.status)}</div></div>
          <div class="bcr-info-item"><span>Pembeli</span><b>${esc(s.buyer_name)}</b></div>
          <div class="bcr-info-item"><span>No. HP</span><b>${esc(s.buyer_phone)}</b></div>
          <div class="bcr-info-item"><span>Sales</span><b>${esc(s.sales_name)}</b></div>
          <div class="bcr-info-item"><span>Cara Bayar</span><b>${esc(s.payment_method)}</b></div>
          <div class="bcr-info-item"><span>Periode</span><b>${esc(s.periode_label || '-')}</b></div>
          <div class="bcr-info-item"><span>Jatuh Tempo</span><b>${esc(s.due_date_note || '-')}</b></div>
          <div class="bcr-info-item"><span>Nilai Jual</span><b>${esc(rp(s.price))}</b></div>
          <div class="bcr-info-item"><span>Booking Fee</span><b>${esc(rp(s.booking_fee))}</b></div>
        </div>
        <div>
          <div style="font-weight:600;font-size:13px;margin-bottom:6px">Progres</div>
          ${renderMiniSteps(s)}
        </div>
        ${decisionHtml}
        <div>
          <div style="font-weight:600;font-size:13px;margin-bottom:6px">Riwayat Catatan</div>
          <div class="bcr-timeline">${timelineHtml}</div>
        </div>`,
        `<button type="button" class="btn btn--ghost" onclick="BCR.printSubmission(${s.id})">Cetak Bukti</button>`
      );
    } catch (e) {
      toast(e.message, true);
    }
  }

  async function submitDecision(id, decision) {
    const note = (document.getElementById('dec_note')?.value || '').trim();
    if (decision === 'reject' && note === '') {
      toast('Catatan wajib diisi saat menolak pengajuan.', true);
      document.getElementById('dec_note')?.focus();
      return;
    }
    try {
      const data = await api(`/api/submissions/${id}/decide`, {
        method: 'POST',
        body: JSON.stringify({ decision, note }),
      });
      closeModal();
      toast(data.message || 'Keputusan berhasil disimpan.');
      refreshCurrentPage();
    } catch (e) {
      toast(e.message, true);
    }
  }

  // ------------------------------------------------------------------
  // MASTER STOK RUMAH
  // ------------------------------------------------------------------
  async function loadUnits() {
    try {
      const data = await api('/api/units');
      state.units = data.units || [];
      renderUnits();
    } catch (e) {
      toast(e.message, true);
    }
  }

  function onUnitSearch() {
    state.unitPage = 1;
    renderUnits();
  }

  function setUnitFilter(filter) {
    state.unitFilter = filter;
    state.unitPage = 1;
    renderUnits();
  }

  function setUnitPage(p) {
    state.unitPage = p;
    renderUnits();
  }

  function resetUnitFilter() {
    state.unitFilter = 'all';
    state.unitPage = 1;
    const sel = document.getElementById('unit-status-select');
    const q = document.getElementById('unit-search');
    if (sel) sel.value = 'all';
    if (q) q.value = '';
    renderUnits();
  }

  // ------------------------------------------------------------------
  // INTERACTIVE EXPLORABLE DENAH / MASTERPLAN (Pan + Zoom)
  // ------------------------------------------------------------------
  function applyMapTransform() {
    const stage = document.getElementById('mp-stage');
    const lbl = document.getElementById('mp-zoom-val');
    if (stage) {
      stage.style.transform = `translate(${state.mapX}px, ${state.mapY}px) scale(${state.mapScale})`;
    }
    if (lbl) {
      lbl.textContent = `${Math.round(state.mapScale * 100)}%`;
    }
  }

  function zoomMap(delta) {
    state.mapScale = Math.min(1.5, Math.max(0.7, Number((state.mapScale + delta).toFixed(2))));
    applyMapTransform();
  }

  function resetMapView() {
    const vp = document.getElementById('mp-viewport');
    if (vp) {
      const vpW = vp.clientWidth || 1120;
      const fit = Math.min(1.0, Math.max(0.7, (vpW - 24) / 1160));
      state.mapScale = Number(fit.toFixed(2));
      state.mapX = Math.max(0, Math.round((vpW - 1160 * state.mapScale) / 2));
      state.mapY = 0;
    } else {
      state.mapScale = 1;
      state.mapX = 0;
      state.mapY = 0;
    }
    applyMapTransform();
  }

  function initMapInteractions() {
    if (state.mapInit) return;
    const vp = document.getElementById('mp-viewport');
    if (!vp) return;
    state.mapInit = true;

    let dragging = false;
    let moved = false;
    let startX = 0;
    let startY = 0;
    let originX = 0;
    let originY = 0;

    vp.addEventListener('pointerdown', (e) => {
      if (e.target.closest('button')) return;
      dragging = true;
      moved = false;
      startX = e.clientX;
      startY = e.clientY;
      originX = state.mapX;
      originY = state.mapY;
      vp.classList.add('is-dragging');
      vp.setPointerCapture(e.pointerId);
    });

    vp.addEventListener('pointermove', (e) => {
      if (!dragging) return;
      const dx = e.clientX - startX;
      const dy = e.clientY - startY;
      if (Math.abs(dx) > 3 || Math.abs(dy) > 3) moved = true;
      state.mapX = originX + dx;
      state.mapY = originY + dy;
      applyMapTransform();
    });

    const endDrag = () => {
      dragging = false;
      vp.classList.remove('is-dragging');
    };
    vp.addEventListener('pointerup', endDrag);
    vp.addEventListener('pointercancel', endDrag);

    vp.addEventListener(
      'wheel',
      (e) => {
        e.preventDefault();
        const delta = e.deltaY < 0 ? 0.1 : -0.1;
        zoomMap(delta);
      },
      { passive: false }
    );
  }

  function unitStatusClass(status) {
    const st = normalizeUnitStatus(status);
    if (st === 'Tersedia') return 'is-avail';
    if (st === 'Menunggu Approval') return 'is-book';
    return 'is-sold';
  }

  function shortNo(code, block) {
    const c = String(code || '').trim();
    if (block && c.toUpperCase().startsWith(block.toUpperCase() + '-')) {
      return c.slice(block.length + 1);
    }
    return c.includes('-') ? c.split('-').pop() : c;
  }

  function lotTileHtml(u, block, filteredIds) {
    const st = normalizeUnitStatus(u.status);
    const cls = unitStatusClass(st);
    const dim = filteredIds && !filteredIds.has(Number(u.id)) ? ' is-dimmed' : '';
    const tip = `${u.code} · ${u.cluster_name} (${u.unit_type}) · ${rp(u.base_price)} · ${st}`;
    return `<button type="button" class="bcr-lot-tile ${cls}${dim}" title="${esc(tip)}" onclick="BCR.openUnitDetail(${u.id})">${esc(shortNo(u.code, block))}</button>`;
  }

  function renderAddTile(zoneKey) {
    return cfg.user.isAdmin
      ? `<button type="button" class="bcr-lot-add" onclick="BCR.openUnitForm(null, '${esc(zoneKey)}')" title="Tambah unit di Blok ${esc(zoneKey)}">+</button>`
      : '';
  }

  function renderHorizontalByList(zoneKey, title, unitMap, topNos, botNos, filteredIds, extraNos = []) {
    const pick = (nos) => nos.map((n) => unitMap.get(String(n))).filter(Boolean);
    const r1 = pick(topNos);
    const r2 = botNos ? pick(botNos) : [];
    const extras = extraNos.map((n) => unitMap.get(String(n))).filter(Boolean);
    const total = r1.length + r2.length + extras.length;
    return `
      <div class="bcr-mp-parcel">
        <div class="bcr-mp-parcel-head"><strong>${esc(title)}</strong><span>${total}</span></div>
        <div class="bcr-lot-row">${r1.map((u) => lotTileHtml(u, zoneKey, filteredIds)).join('')}${!botNos ? renderAddTile(zoneKey) : ''}</div>
        ${botNos ? `<div class="bcr-lot-row">${r2.map((u) => lotTileHtml(u, zoneKey, filteredIds)).join('')}${extras.map((u) => lotTileHtml(u, zoneKey, filteredIds)).join('')}${renderAddTile(zoneKey)}</div>` : ''}
      </div>`;
  }

  function renderVerticalByList(zoneKey, title, unitMap, col1Nos, col2Nos, filteredIds, extraNos = []) {
    const pick = (nos) => nos.map((n) => unitMap.get(String(n))).filter(Boolean);
    const c1 = pick(col1Nos);
    const c2 = col2Nos ? pick(col2Nos) : [];
    const extras = extraNos.map((n) => unitMap.get(String(n))).filter(Boolean);
    const total = c1.length + c2.length + extras.length;
    const headAdd = cfg.user.isAdmin
      ? `<button type="button" class="bcr-lot-add-sm" onclick="BCR.openUnitForm(null, '${esc(zoneKey)}')" title="Tambah unit di Blok ${esc(zoneKey)}">+</button>`
      : '';
    return `
      <div class="bcr-mp-parcel bcr-mp-parcel-v">
        <div class="bcr-mp-parcel-head"><strong>${esc(title)}</strong>${headAdd}</div>
        <div class="bcr-lot-vcols">
          <div class="bcr-lot-col">
            ${c1.map((u) => lotTileHtml(u, zoneKey, filteredIds)).join('')}
          </div>
          ${col2Nos ? `<div class="bcr-lot-col">${c2.map((u) => lotTileHtml(u, zoneKey, filteredIds)).join('')}${extras.map((u) => lotTileHtml(u, zoneKey, filteredIds)).join('')}</div>` : ''}
        </div>
      </div>`;
  }

  function renderMasterplan(allUnits, filteredIds) {
    const board = document.getElementById('mp-board');
    if (!board) return;

    let avail = 0;
    let book = 0;
    let sold = 0;
    allUnits.forEach((u) => {
      const cls = unitStatusClass(u.status);
      if (cls === 'is-avail') avail++;
      else if (cls === 'is-book') book++;
      else sold++;
    });

    const setTxt = (id, val) => {
      const el = document.getElementById(id);
      if (el) el.textContent = String(val);
    };
    setTxt('cnt-avail', avail);
    setTxt('cnt-book', book);
    setTxt('cnt-sold', sold);
    setTxt('cnt-total', allUnits.length);

    // Group all units into the EXACT 13 real blocks from CETAK MASTERPLAN 60x40.pdf + Rekap Data Penjualan.xlsx
    const keys = ['A1', 'A2', 'A3', 'B1', 'B2', 'B3', 'C1', 'C2', 'C3', 'E', 'D2', 'D3', 'D4'];
    const buckets = {};
    const maps = {};
    keys.forEach((k) => { buckets[k] = []; maps[k] = new Map(); });

    allUnits.forEach((u) => {
      const b = String(u.block || (u.code || '').split('-')[0] || 'B1').trim().toUpperCase();
      const target = buckets[b] ? b : 'B1';
      buckets[target].push(u);
      maps[target].set(shortNo(u.code, target), u);
    });

    const extraFor = (block, knownNos) => {
      const known = new Set(knownNos.map(String));
      return buckets[block].map((u) => shortNo(u.code, block)).filter((n) => !known.has(n));
    };

    // Exact lot order directly from CETAK MASTERPLAN 60x40.pdf Stream 7 (x,y) coordinates
    const a1Row   = ['1','2','3','4','5','6','7','8'];
    const a2Col   = ['8','7','6','5','4','3','2','1'];
    const a3Col1  = ['8','7','6','5','4','3','2','1'];
    const a3Col2  = ['16','15','14','12A','12','11','10','9'];

    const b1Top   = ['1','2','3','4','5','6','7','8','9','10','11','12','12A','14','15','16'];
    const b1Bot   = ['32','31','30','29','28','27','26','25','24','23','22','21','20','19','18','17'];

    const b2Top   = ['1','2','3','4','5','6','7','8','9','10','11','12','12A','14','15'];
    const b2Bot   = ['30','29','28','27','26','25','24','23','22','21','20','19','18','17','16'];

    const b3Top   = ['32','31','30','29','28','27','26','25','24','23','22','21','20','19','18','17'];
    const b3Bot   = ['1','2','3','4','5','6','7','8','9','10','11','12','12A','14','15','16'];

    const c1Row   = ['12','11','10','9','8','7','6','5','4','3','2','1'];

    const c2Top   = ['10','9','8','7','6','5','4','3','2','1'];
    const c2Bot   = ['20','19','18','17','16','15','14','12A','12','11'];

    const c3Top   = ['11','10','9','8','7','6','5','4','3','2','1'];
    const c3Bot   = ['22','21','20','19','18','17','16','15','14','12A','12'];

    const eTop    = ['1','2'];
    const eVert   = ['3','4','5','6','7','8','9'];

    const d2Top   = ['1','2','3','4','5','6','7','8','8A','8B'];
    const d2Bot   = ['9','10','11','12','12A','14','15','16'];

    const d3Top   = ['1','2','3','4','5','6','7','8'];
    const d3Bot   = ['9','10','11','12','12A','14','14A','15','16'];

    const d4Top   = ['1','2','3','4'];
    const d4Bot   = ['5','6','7','8'];

    const a1Items = a1Row.map((n) => maps.A1.get(n)).filter(Boolean)
      .concat(extraFor('A1', a1Row).map((n) => maps.A1.get(n)));

    const eTopItems  = eTop.map((n) => maps.E.get(n)).filter(Boolean);
    const eVertItems = eVert.map((n) => maps.E.get(n)).filter(Boolean)
      .concat(extraFor('E', [...eTop, ...eVert]).map((n) => maps.E.get(n)));

    const a1HeadAdd = cfg.user.isAdmin
      ? `<button type="button" class="bcr-lot-add-sm" onclick="BCR.openUnitForm(null, 'A1')" title="Tambah unit di Blok A1">+</button>`
      : '';

    board.innerHTML = `
      <div class="bcr-mp-top-road">
        <span>Jl. Betet</span>
        <span>Masterplan Bumi Citra Regency &middot; Total ${allUnits.length} Unit</span>
      </div>

      <div class="bcr-mp-grid">
        <!-- Upper-right wing: [Ruko + A1 (1-8 horiz) + A2 (8->1 vert) | ROW 6.5 | A3 (8->1 & 16->9 vert)] (col 4) | ROW 6.5 (col 5, aligns with ROW 7!) -->
        <div class="bcr-mp-empty"></div>
        <div class="bcr-mp-empty"></div>
        <div class="bcr-mp-road-fill is-v"><span>Akses</span></div>
        <div class="bcr-mp-wing-row">
          <div class="bcr-mp-wing-left">
            <div class="bcr-mp-gate-strip">
              <div class="bcr-gate-box">Gerbang / Ruko</div>
              <div class="bcr-a1-wrap">
                <div class="bcr-mp-parcel-head"><strong>Blok A1 (1–8)</strong>${a1HeadAdd}</div>
                <div class="bcr-ruko-strip">
                  ${a1Items.map((u) => lotTileHtml(u, 'A1', filteredIds)).join('')}
                </div>
              </div>
            </div>
          </div>
          ${renderVerticalByList('A2', 'A2', maps.A2, a2Col, null, filteredIds, extraFor('A2', a2Col))}
          <div class="bcr-mp-road-fill is-sub is-v"><span>ROW 6.5</span></div>
          ${renderVerticalByList('A3', 'A3', maps.A3, a3Col1, a3Col2, filteredIds, extraFor('A3', [...a3Col1, ...a3Col2]))}
        </div>
        <div class="bcr-mp-road-fill is-sub is-v"><span>ROW 6.5</span></div>
        <div class="bcr-park-chip bcr-mp-sarana1">SARANA 1</div>

        <!-- Horizontal ROW 6.5 below A1 / A2 / A3 -->
        <div class="bcr-mp-empty"></div>
        <div class="bcr-mp-empty"></div>
        <div class="bcr-mp-road-fill" style="height:20px"></div>
        <div class="bcr-mp-road-h">ROW 6.5</div>
        <div class="bcr-mp-road-fill is-sub" style="height:20px"></div>
        <div class="bcr-mp-empty"></div>

        <!-- C1 (left, 1 row 12-1) bottom-aligned with B1 (right, 1-16 / 32-17) -->
        <div class="bcr-mp-empty"></div>
        <div style="display:flex;flex-direction:column;justify-content:flex-end">
          ${renderHorizontalByList('C1', 'Blok C1 (12–1)', maps.C1, c1Row, null, filteredIds, extraFor('C1', c1Row))}
        </div>
        <div class="bcr-mp-road-fill"></div>
        ${renderHorizontalByList('B1', 'Blok B1 (1–16 / 32–17)', maps.B1, b1Top, b1Bot, filteredIds, extraFor('B1', [...b1Top, ...b1Bot]))}
        <div class="bcr-mp-road-fill is-sub is-v"><span>ROW 7</span></div>
        <div class="bcr-mp-empty"></div>

        <!-- Continuous horizontal ROW 6.5 -->
        <div class="bcr-mp-road-fill is-sub" style="height:20px"></div>
        <div class="bcr-mp-road-h">ROW 6.5</div>
        <div class="bcr-mp-road-fill" style="height:20px"></div>
        <div class="bcr-mp-road-h">ROW 6.5</div>
        <div class="bcr-mp-road-fill is-sub" style="height:20px"></div>
        <div class="bcr-mp-empty"></div>

        <!-- C2 (left, 10-1 / 20-11) level with B2 (right, 1-15 / 30-16) -->
        <div class="bcr-mp-road-fill is-sub"></div>
        <div class="bcr-mp-west-c2">
          ${renderHorizontalByList('C2', 'Blok C2 (10–1 / 20–11)', maps.C2, c2Top, c2Bot, filteredIds, extraFor('C2', [...c2Top, ...c2Bot]))}
        </div>
        <div class="bcr-mp-road-fill is-v"><span>ROW 9</span></div>
        <div class="bcr-mp-east-b2">
          ${renderHorizontalByList('B2', 'Blok B2 (1–15 / 30–16)', maps.B2, b2Top, b2Bot, filteredIds, extraFor('B2', [...b2Top, ...b2Bot]))}
        </div>
        <div class="bcr-mp-road-fill is-sub"></div>
        <div class="bcr-mp-empty"></div>

        <!-- Continuous horizontal ROW 6.5 -->
        <div class="bcr-mp-road-fill is-sub" style="height:20px"></div>
        <div class="bcr-mp-road-h">ROW 6.5</div>
        <div class="bcr-mp-road-fill" style="height:20px"></div>
        <div class="bcr-mp-road-h">ROW 6.5</div>
        <div class="bcr-mp-road-fill is-sub" style="height:20px"></div>
        <div class="bcr-mp-empty"></div>

        <!-- C3 (left, 11-1 / 22-12) level with B3 (right, 32-17 / 1-16) -->
        <div class="bcr-mp-road-fill is-sub"></div>
        <div class="bcr-mp-west-c3">
          ${renderHorizontalByList('C3', 'Blok C3 (11–1 / 22–12)', maps.C3, c3Top, c3Bot, filteredIds, extraFor('C3', [...c3Top, ...c3Bot]))}
        </div>
        <div class="bcr-mp-road-fill"></div>
        ${renderHorizontalByList('B3', 'Blok B3 (32–17 / 1–16)', maps.B3, b3Top, b3Bot, filteredIds, extraFor('B3', [...b3Top, ...b3Bot]))}
        <div class="bcr-mp-road-fill is-sub is-v"><span>ROW 7</span></div>
        <div class="bcr-mp-empty"></div>

        <!-- Continuous horizontal ROW 7 -->
        <div class="bcr-mp-road-fill is-sub" style="height:24px"></div>
        <div class="bcr-mp-road-h is-row7">ROW 7</div>
        <div class="bcr-mp-road-fill" style="height:24px"></div>
        <div class="bcr-mp-road-h is-row7">ROW 7</div>
        <div class="bcr-mp-road-fill is-sub" style="height:24px"></div>
        <div class="bcr-mp-empty"></div>

        <!-- Lower Tail: left = SARANA 2 + E (1-2 horiz, 3-9 vert) + SARANA 3 (below 9!) | ROW 9 | right = D2 / D3 / D4 -->
        <div class="bcr-mp-empty"></div>
        <div class="bcr-c4-area">
          <div class="bcr-c4-side">
            <div class="bcr-park-chip is-s2">SARANA 2</div>
          </div>
          <div class="bcr-c4-strip">
            <div class="bcr-mp-parcel-head" style="width:100%;justify-content:flex-end;gap:6px"><strong>Blok E</strong><span>${buckets.E.length}</span></div>
            <div class="bcr-lot-row">${eTopItems.map((u) => lotTileHtml(u, 'E', filteredIds)).join('')}</div>
            <div class="bcr-lot-col" style="width:30px">${eVertItems.map((u) => lotTileHtml(u, 'E', filteredIds)).join('')}${renderAddTile('E')}</div>
            <div class="bcr-park-chip is-s3">SARANA 3</div>
          </div>
        </div>
        <div class="bcr-mp-road-fill is-v"><span>ROW 9</span></div>
        <div class="bcr-mp-tail-stack">
          <div class="bcr-mp-tail-s1">${renderHorizontalByList('D2', 'Blok D2 (1–8B / 9–16)', maps.D2, d2Top, d2Bot, filteredIds, extraFor('D2', [...d2Top, ...d2Bot]))}</div>
          <div class="bcr-mp-road-h bcr-mp-tail-s1">ROW 6.5</div>
          <div class="bcr-mp-tail-s2">${renderHorizontalByList('D3', 'Blok D3 (1–8 / 9–16)', maps.D3, d3Top, d3Bot, filteredIds, extraFor('D3', [...d3Top, ...d3Bot]))}</div>
          <div class="bcr-mp-road-h bcr-mp-tail-s2">ROW 6.5</div>
          <div class="bcr-mp-tail-s3">${renderHorizontalByList('D4', 'Blok D4 (1–4 / 5–8)', maps.D4, d4Top, d4Bot, filteredIds, extraFor('D4', [...d4Top, ...d4Bot]))}</div>
          <div class="bcr-mp-road-h bcr-mp-tail-s3" style="border-radius:0 0 6px 0">ROW 6.5</div>
        </div>
        <div class="bcr-mp-empty"></div>
        <div class="bcr-mp-empty"></div>
      </div>

      <div class="bcr-mp-footer">
        <span>Denah Masterplan Bumi Citra Regency &middot; CETAK MASTERPLAN 60×40 (${allUnits.length} Unit)</span>
        <span class="bcr-compass" title="Arah Utara">U</span>
      </div>`;

    initMapInteractions();
    if (!state.mapScaledOnce) {
      state.mapScaledOnce = true;
      setTimeout(resetMapView, 20);
    }
  }

  function openUnitDetail(id) {
    const u = state.units.find((x) => Number(x.id) === Number(id));
    if (!u) return;
    const isAvail = String(u.status || '').toLowerCase() === 'tersedia';

    let foot = '';
    if (cfg.user.isAdmin) {
      foot = `
        <button type="button" class="btn btn--soft-danger" onclick="BCR.closeModal();BCR.deleteUnit(${u.id}, '${esc(u.code)}')">Hapus</button>
        <span class="spacer" style="flex:1"></span>
        <button type="button" class="btn btn--primary" onclick="BCR.openUnitForm(${u.id})">Edit Unit</button>`;
    } else if (cfg.user.isSales && isAvail) {
      foot = `
        <button type="button" class="btn btn--primary" onclick="BCR.openNewSubmission(${u.id})">Ajukan Unit Ini</button>`;
    }

    openModal(
      `Unit ${u.code}`,
      `
      <div class="bcr-info-grid">
        <div class="bcr-info-item"><span>Kode Unit</span><b>${esc(u.code)}</b></div>
        <div class="bcr-info-item"><span>Status</span><div>${unitBadge(u.status)}</div></div>
        <div class="bcr-info-item"><span>Cluster</span><b>${esc(u.cluster_name)}</b></div>
        <div class="bcr-info-item"><span>Blok</span><b>${esc(u.block)}</b></div>
        <div class="bcr-info-item"><span>Tipe (LB/LT)</span><b>${esc(u.unit_type)} (${esc(u.building_area)} / ${esc(u.land_area)} m&sup2;)</b></div>
        <div class="bcr-info-item"><span>Harga Dasar</span><b>${esc(rp(u.base_price))}</b></div>
        <div class="bcr-info-item" style="grid-column:1 / -1"><span>Catatan</span><b>${esc(u.notes || '-')}</b></div>
      </div>`,
      foot
    );
  }

  function renderUnits() {
    const q = (document.getElementById('unit-search')?.value || '').trim().toLowerCase();
    const list = state.units.filter((u) => {
      if (state.unitFilter !== 'all' && normalizeUnitStatus(u.status) !== state.unitFilter) return false;
      if (q) {
        const hay = `${u.code} ${u.cluster_name} ${u.block} ${u.unit_type} ${u.notes || ''}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });

    const isFiltered = state.unitFilter !== 'all' || q !== '';
    const filteredIds = isFiltered ? new Set(list.map((u) => Number(u.id))) : null;
    renderMasterplan(state.units, filteredIds);

    const tbody = document.getElementById('unit-tbody');
    if (!tbody) return;

    const pg = paginate(list, state.unitPage, PAGE_SIZE);
    state.unitPage = pg.page;
    renderPagination('unit-pagination', pg, 'setUnitPage');

    const cols = cfg.user.isAdmin || cfg.user.isSales ? 7 : 6;
    if (pg.rows.length === 0) {
      tbody.innerHTML = `<tr><td colspan="${cols}" class="bcr-empty">Tidak ada data unit.</td></tr>`;
      return;
    }

    tbody.innerHTML = pg.rows
      .map((u) => {
        let actions = '';
        if (cfg.user.isAdmin) {
          actions = `
            <td style="text-align:end">
              <div class="bcr-row-actions">
                <button type="button" class="btn btn--ghost btn--sm" onclick="BCR.openUnitForm(${u.id})">Edit</button>
                <button type="button" class="btn btn--soft-danger btn--sm" onclick="BCR.deleteUnit(${u.id}, '${esc(u.code)}')">Hapus</button>
              </div>
            </td>`;
        } else if (cfg.user.isSales) {
          actions = `
            <td style="text-align:end">
              ${
                String(u.status).toLowerCase() === 'tersedia'
                  ? `<button type="button" class="btn btn--primary btn--sm" onclick="BCR.openNewSubmission(${u.id})">Ajukan</button>`
                  : `<span style="color:var(--t-muted)">&mdash;</span>`
              }
            </td>`;
        }
        return `
          <tr>
            <td class="cell-name">${esc(u.code)}</td>
            <td><strong>${esc(u.cluster_name)}</strong><div style="font-size:12px;color:var(--t-muted)">Blok ${esc(u.block)}</div></td>
            <td><strong>${esc(u.unit_type)}</strong><div style="font-size:12px;color:var(--t-muted)">LB ${esc(u.building_area)} / LT ${esc(u.land_area)} m&sup2;</div></td>
            <td class="cell-price">${esc(rp(u.base_price))}</td>
            <td>${unitBadge(u.status)}</td>
            <td>${esc(u.notes || '-')}</td>
            ${actions}
          </tr>`;
      })
      .join('');
  }

  function openUnitForm(id = null, defaultBlock = 'A') {
    const u = id ? state.units.find((x) => Number(x.id) === Number(id)) : null;
    const blockVal = u?.block || defaultBlock || 'A';
    openModal(
      u ? `Edit Unit ${u.code}` : `Tambah Unit (Blok ${blockVal})`,
      `
      <form id="unit-form" onsubmit="BCR.submitUnitForm(event, ${u ? u.id : 'null'})">
        <div class="form-grid">
          <div class="field">
            <label class="field-label" for="u_code">Kode Unit</label>
            <input id="u_code" name="code" class="input" value="${esc(u?.code || '')}" placeholder="Contoh: ${esc(blockVal)}-07" required />
          </div>
          <div class="field">
            <label class="field-label" for="u_block">Blok pada Denah</label>
            <select id="u_block" name="block" class="select" required>
              ${['A1','A2','A3','B1','B2','B3','C1','C2','C3','D2','D3','D4','E']
                .map((b) => `<option value="${b}" ${blockVal === b ? 'selected' : ''}>Blok ${b}</option>`)
                .join('')}
            </select>
          </div>
          <div class="field">
            <label class="field-label" for="u_cluster">Cluster</label>
            <input id="u_cluster" name="cluster_name" class="input" value="${esc(u?.cluster_name || 'Asoka')}" required />
          </div>
          <div class="field">
            <label class="field-label" for="u_type">Tipe (LB/LT)</label>
            <input id="u_type" name="unit_type" class="input" value="${esc(u?.unit_type || '45/90')}" required />
          </div>
          <div class="field">
            <label class="field-label" for="u_lb">Luas Bangunan (m&sup2;)</label>
            <input id="u_lb" name="building_area" class="input" type="number" min="1" value="${esc(u?.building_area || 45)}" required />
          </div>
          <div class="field">
            <label class="field-label" for="u_lt">Luas Tanah (m&sup2;)</label>
            <input id="u_lt" name="land_area" class="input" type="number" min="1" value="${esc(u?.land_area || 90)}" required />
          </div>
          <div class="field">
            <label class="field-label" for="u_price">Harga Dasar (Rp)</label>
            <input id="u_price" name="base_price" class="input" type="number" min="0" value="${esc(u?.base_price || 750000000)}" required />
          </div>
          <div class="field">
            <label class="field-label" for="u_status">Status</label>
            <select id="u_status" name="status" class="select">
              <option value="Tersedia" ${(u?.status || 'Tersedia') === 'Tersedia' ? 'selected' : ''}>Tersedia</option>
              <option value="Menunggu Approval" ${u?.status === 'Menunggu Approval' ? 'selected' : ''}>Menunggu Approval</option>
              <option value="Terjual" ${u?.status === 'Terjual' ? 'selected' : ''}>Terjual</option>
            </select>
          </div>
          <div class="field span-2">
            <label class="field-label" for="u_notes">Catatan</label>
            <input id="u_notes" name="notes" class="input" value="${esc(u?.notes || '')}" placeholder="Keterangan tambahan" />
          </div>
        </div>
      </form>`,
      `
      <button type="button" class="btn btn--ghost" onclick="BCR.closeModal()">Batal</button>
      <button type="submit" form="unit-form" class="btn btn--primary">${u ? 'Simpan' : 'Tambah'}</button>`
    );
  }

  async function submitUnitForm(e, id) {
    e.preventDefault();
    const f = e.target;
    try {
      const data = await api(id ? `/api/units/${id}` : '/api/units', {
        method: id ? 'PUT' : 'POST',
        body: JSON.stringify({
          code: f.code.value.trim(),
          block: f.block.value.trim(),
          cluster_name: f.cluster_name.value.trim(),
          unit_type: f.unit_type.value.trim(),
          building_area: Number(f.building_area.value || 45),
          land_area: Number(f.land_area.value || 90),
          base_price: Number(f.base_price.value || 0),
          status: f.status.value,
          notes: f.notes.value.trim(),
        }),
      });
      closeModal();
      toast(data.message || 'Unit berhasil disimpan.');
      loadUnits();
    } catch (err) {
      toast(err.message, true);
    }
  }

  async function deleteUnit(id, code) {
    if (!confirm(`Hapus unit ${code}?`)) return;
    try {
      const data = await api(`/api/units/${id}`, { method: 'DELETE' });
      toast(data.message || 'Unit berhasil dihapus.');
      loadUnits();
    } catch (err) {
      toast(err.message, true);
    }
  }

  // ------------------------------------------------------------------
  // KELOLA DATA USER (ADMIN)
  // ------------------------------------------------------------------
  async function loadUsers() {
    try {
      const data = await api('/api/users');
      state.users = data.users || [];
      renderUsers();
    } catch (e) {
      toast(e.message, true);
    }
  }

  function onUserSearch() {
    state.userPage = 1;
    renderUsers();
  }

  function setUserFilter(filter) {
    state.userFilter = filter;
    state.userPage = 1;
    renderUsers();
  }

  function setUserPage(p) {
    state.userPage = p;
    renderUsers();
  }

  function resetUserFilter() {
    state.userFilter = 'all';
    state.userPage = 1;
    const sel = document.getElementById('user-role-select');
    const q = document.getElementById('user-search');
    if (sel) sel.value = 'all';
    if (q) q.value = '';
    renderUsers();
  }

  function renderUsers() {
    const tbody = document.getElementById('user-tbody');
    if (!tbody) return;
    const q = (document.getElementById('user-search')?.value || '').trim().toLowerCase();
    const list = state.users.filter((u) => {
      if (state.userFilter !== 'all' && u.role !== state.userFilter) return false;
      if (q) {
        const hay = `${u.name} ${u.username} ${u.role} ${u.role_label}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });

    const pg = paginate(list, state.userPage, PAGE_SIZE);
    state.userPage = pg.page;
    renderPagination('user-pagination', pg, 'setUserPage');

    if (pg.rows.length === 0) {
      tbody.innerHTML = `<tr><td colspan="5" class="bcr-empty">Tidak ada data user.</td></tr>`;
      return;
    }

    tbody.innerHTML = pg.rows
      .map((u) => {
        const shown = state.revealedPw[u.id];
        const isSelf = Number(u.id) === Number(cfg.user.id);
        return `
          <tr>
            <td class="cell-name">${esc(u.name)}</td>
            <td><span class="bcr-mono">${esc(u.username)}</span></td>
            <td>${esc(u.role_label)}</td>
            <td>
              <div class="bcr-pw-cell">
                ${
                  u.has_password
                    ? `<span class="bcr-mono">${shown ? esc(shown) : '••••••••'}</span>
                       <button type="button" class="bcr-eye-btn" onclick="BCR.toggleRevealUserPw(${u.id})" aria-label="${shown ? 'Sembunyikan password' : 'Lihat password'}" title="${shown ? 'Sembunyikan password' : 'Lihat password'}">${shown ? EYE_OFF_SVG : EYE_OPEN_SVG}</button>`
                    : `<span style="font-size:12px;color:var(--t-muted)">Belum tersimpan</span>
                       <button type="button" class="btn btn--ghost btn--sm" onclick="BCR.openUserForm(${u.id})">Atur</button>`
                }
              </div>
            </td>
            <td style="text-align:end">
              <div class="bcr-row-actions">
                <button type="button" class="btn btn--ghost btn--sm" onclick="BCR.openUserForm(${u.id})">Edit</button>
                ${
                  isSelf
                    ? ''
                    : `<button type="button" class="btn btn--soft-danger btn--sm" onclick="BCR.deleteUser(${u.id}, '${esc(u.username)}')">Hapus</button>`
                }
              </div>
            </td>
          </tr>`;
      })
      .join('');
  }

  async function toggleRevealUserPw(id) {
    if (state.revealedPw[id]) {
      delete state.revealedPw[id];
      renderUsers();
      return;
    }
    try {
      const data = await api(`/api/users/${id}/password`);
      state.revealedPw[id] = data.password;
      renderUsers();
    } catch (e) {
      toast(e.message, true);
    }
  }

  function openUserForm(id = null) {
    const u = id ? state.users.find((x) => Number(x.id) === Number(id)) : null;
    const isSelf = u && Number(u.id) === Number(cfg.user.id);
    openModal(
      u ? `Edit User @${u.username}` : 'Tambah User',
      `
      <form id="user-form" onsubmit="BCR.submitUserForm(event, ${u ? u.id : 'null'})">
        <div class="form-grid">
          <div class="field span-2">
            <label class="field-label" for="usr_name">Nama Lengkap</label>
            <input id="usr_name" name="name" class="input" value="${esc(u?.name || '')}" placeholder="Nama lengkap" required />
          </div>
          <div class="field">
            <label class="field-label" for="usr_username">Username</label>
            <input id="usr_username" name="username" class="input" value="${esc(u?.username || '')}" placeholder="huruf kecil tanpa spasi" autocapitalize="none" required />
          </div>
          <div class="field">
            <label class="field-label" for="usr_role">Role</label>
            <select id="usr_role" name="role" class="select" ${isSelf ? 'disabled' : ''}>
              <option value="Sales" ${u?.role === 'Sales' ? 'selected' : ''}>Sales</option>
              <option value="Admin" ${u?.role === 'Admin' ? 'selected' : ''}>Admin</option>
              <option value="SM" ${u?.role === 'SM' ? 'selected' : ''}>Sales Manager (SM)</option>
              <option value="GM" ${u?.role === 'GM' ? 'selected' : ''}>General Manager (GM)</option>
              <option value="DM" ${u?.role === 'DM' ? 'selected' : ''}>Direktur Marketing (DM)</option>
            </select>
          </div>
          <div class="field">
            <label class="field-label" for="usr_password">${u ? 'Password Baru (opsional)' : 'Password'}</label>
            <div class="bcr-pw-wrap">
              <input id="usr_password" name="password" class="input" type="password" placeholder="${u ? 'Kosongkan jika tetap' : 'Minimal 4 karakter'}" ${u ? '' : 'required minlength="4"'} />
              <button type="button" class="bcr-eye-btn bcr-pw-btn" onclick="BCR.toggleFieldPw('usr_password', this)" aria-label="Tampilkan password" title="Tampilkan password">${EYE_OPEN_SVG}</button>
            </div>
          </div>
          <div class="field">
            <label class="field-label" for="usr_active">Status</label>
            <select id="usr_active" name="is_active" class="select" ${isSelf ? 'disabled' : ''}>
              <option value="1" ${(u?.is_active ?? 1) === 1 ? 'selected' : ''}>Aktif</option>
              <option value="0" ${u?.is_active === 0 ? 'selected' : ''}>Nonaktif</option>
            </select>
          </div>
        </div>
      </form>`,
      `
      <button type="button" class="btn btn--ghost" onclick="BCR.closeModal()">Batal</button>
      <button type="submit" form="user-form" class="btn btn--primary">${u ? 'Simpan' : 'Tambah'}</button>`
    );
  }

  async function submitUserForm(e, id) {
    e.preventDefault();
    const f = e.target;
    const payload = {
      name: f.name.value.trim(),
      username: f.username.value.trim().toLowerCase(),
      role: f.role.value,
      is_active: Number(f.is_active.value),
    };
    const pw = f.password.value;
    if (pw !== '' || !id) payload.password = pw;
    try {
      const data = await api(id ? `/api/users/${id}` : '/api/users', {
        method: id ? 'PUT' : 'POST',
        body: JSON.stringify(payload),
      });
      if (id && pw !== '') delete state.revealedPw[id];
      closeModal();
      toast(data.message || 'Data user berhasil disimpan.');
      loadUsers();
    } catch (err) {
      toast(err.message, true);
    }
  }

  async function deleteUser(id, username) {
    if (!confirm(`Hapus user @${username}?`)) return;
    try {
      const data = await api(`/api/users/${id}`, { method: 'DELETE' });
      delete state.revealedPw[id];
      toast(data.message || 'User berhasil dihapus.');
      loadUsers();
    } catch (err) {
      toast(err.message, true);
    }
  }

  // ------------------------------------------------------------------
  // GANTI PASSWORD
  // ------------------------------------------------------------------
  async function submitChangePassword(e) {
    e.preventDefault();
    const f = e.target;
    const msgBox = document.getElementById('change-pass-msg');
    const btn = document.getElementById('change-pass-btn');
    msgBox.style.display = 'none';
    btn.disabled = true;

    try {
      const data = await api('/api/profile/password', {
        method: 'POST',
        body: JSON.stringify({
          current_password: f.current_password.value,
          new_password: f.new_password.value,
          confirm_password: f.confirm_password.value,
        }),
      });
      f.reset();
      msgBox.className = 'alert success';
      msgBox.innerHTML = `<div class="body">${esc(data.message || 'Password berhasil diperbarui.')}</div>`;
      msgBox.style.display = 'flex';
      toast('Password berhasil diperbarui.');
    } catch (err) {
      msgBox.className = 'alert danger';
      msgBox.innerHTML = `<div class="body">${esc(err.message)}</div>`;
      msgBox.style.display = 'flex';
    } finally {
      btn.disabled = false;
    }
  }

  async function printSubmission(id) {
    try {
      const data = await api(`/api/submissions/${id}`);
      const s = data.submission;
      const rows = (s.approvals || [])
        .map((l) => {
          const dec = l.decision === 'Submitted' ? 'Diajukan' : l.decision === 'Approved' ? 'Disetujui' : 'Ditolak';
          return `<tr><td>${esc(l.stage_label)}</td><td>${esc(l.actor_name)} (${esc(l.actor_role)})</td><td>${esc(dec)}</td><td>${esc(l.note || '-')}</td><td>${esc(fmtDate(l.decided_at))}</td></tr>`;
        })
        .join('');
      const stLabel = s.status === 'Approved' ? 'DISETUJUI FINAL' : s.status === 'Rejected' ? 'DITOLAK' : `DIPROSES (${s.stage_label})`;
      const w = window.open('', '_blank', 'width=860,height=680');
      if (!w) {
        toast('Popup diblokir browser. Izinkan popup untuk mencetak.', true);
        return;
      }
      w.document.write(`<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Bukti ${esc(s.submission_code)}</title>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap">
        <style>body{font-family:Inter,sans-serif;color:#11241f;padding:32px;max-width:820px;margin:auto}h1{color:#113b31;font-size:20px;margin:0 0 4px}.sub{color:#4b6059;font-size:13px;margin-bottom:20px}.grid{display:grid;grid-template-columns:1fr 1fr;gap:10px 24px;padding:16px;border:1px solid #dfe6e3;border-radius:10px;margin-bottom:22px;font-size:13px}.grid span{color:#4b6059;display:block;font-size:11.5px}.status{display:inline-block;padding:4px 10px;border-radius:6px;background:#e6f2ee;color:#113b31;font-weight:700;font-size:12px}table{width:100%;border-collapse:collapse;font-size:12.5px}th,td{border:1px solid #dfe6e3;padding:9px 10px;text-align:left}th{background:#f2f6f4;color:#113b31}.foot{margin-top:26px;font-size:11.5px;color:#647871;text-align:right}</style>
        </head><body>
        <h1>Bumi Citra Regency</h1>
        <div class="sub">Bukti Pengajuan &amp; Riwayat Approval Unit &middot; ${esc(s.submission_code)}</div>
        <div class="grid">
          <div><span>Status</span><div class="status">${esc(stLabel)}</div></div>
          <div><span>Tanggal Pengajuan</span><strong>${esc(fmtDate(s.submitted_at))}</strong></div>
          <div><span>Unit Rumah</span><strong>${esc(s.unit_code)}</strong></div>
          <div><span>Skema Pembayaran</span><strong>${esc(s.payment_method)}</strong></div>
          <div><span>Pembeli</span><strong>${esc(s.buyer_name)} (${esc(s.buyer_phone)})</strong></div>
          <div><span>Sales Pengaju</span><strong>${esc(s.sales_name)}</strong></div>
          <div><span>Harga Pengajuan</span><strong>${esc(rp(s.price))}</strong></div>
          <div><span>Booking Fee</span><strong>${esc(rp(s.booking_fee))}</strong></div>
        </div>
        <h2 style="font-size:14px;color:#113b31;margin:0 0 8px">Riwayat Approval &amp; Catatan</h2>
        <table><thead><tr><th>Tahap</th><th>Oleh</th><th>Keputusan</th><th>Catatan</th><th>Waktu</th></tr></thead><tbody>${rows}</tbody></table>
        <div class="foot">Dicetak pada ${esc(fmtDate(new Date().toISOString()))}</div>
        <script>window.onload=()=>window.print()<\/script></body></html>`);
      w.document.close();
    } catch (e) {
      toast(e.message, true);
    }
  }

  // ------------------------------------------------------------------
  // REKAP DATA PENJUALAN (ADMIN — Ringkasan + Cash In 12 Bulan + Jadwal Vertikal)
  // ------------------------------------------------------------------
  function setRekapMode(mode) {
    state.rekapMode = mode === 'matrix' ? 'matrix' : 'summary';
    document.getElementById('rk-tab-summary')?.classList.toggle('is-active', state.rekapMode === 'summary');
    document.getElementById('rk-tab-matrix')?.classList.toggle('is-active', state.rekapMode === 'matrix');
    renderRekap();
  }

  async function loadRekap() {
    const yearEl = document.getElementById('rekap-year-select');
    const year = yearEl ? yearEl.value : '2026';
    state.rekapYear = year;
    const expBtn = document.getElementById('rekap-export-btn');
    if (expBtn) expBtn.href = `${cfg.baseUrl}/api/submissions/export?year=${encodeURIComponent(year)}`;
    try {
      const data = await api(`/api/submissions/rekap?year=${encodeURIComponent(year)}`);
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

  function setRekapPage(p) {
    state.rekapPage = p;
    renderRekap();
  }

  function renderRekap() {
    const thead = document.getElementById('rekap-thead');
    const tbody = document.getElementById('rekap-tbody');
    const tfoot = document.getElementById('rekap-tfoot');
    if (!thead || !tbody || !tfoot) return;

    const tableEl = thead.closest('table');
    if (tableEl) tableEl.classList.toggle('is-matrix', state.rekapMode === 'matrix');

    const q = (document.getElementById('rekap-search')?.value || '').trim().toLowerCase();
    const list = (state.rekapRows || []).filter((r) => {
      if (state.rekapStatus !== 'all' && r.status !== state.rekapStatus) return false;
      if (q) {
        const hay = `${r.unit_code} ${r.buyer_name} ${r.sales_name} ${r.payment_method} ${r.periode}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });

    const sumPriceAll = list.reduce((a, r) => a + Number(r.price || 0), 0);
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
      const cols = ['No.', 'Blok / Unit', 'Nama Pembeli', 'Nilai Jual', 'Cara Bayar', 'Total Terbayar', 'Sisa', 'Progress'];
      thead.innerHTML = '<tr>' + cols.map((h) => `<th scope="col">${esc(h)}</th>`).join('') + '</tr>';

      if (pg.rows.length === 0) {
        tbody.innerHTML = `<tr><td colspan="${cols.length}" class="bcr-empty">Belum ada data rekap penjualan.</td></tr>`;
        tfoot.innerHTML = '';
        return;
      }

      tbody.innerHTML = pg.rows
        .map((r, i) => {
          const canEdit = r.source === 'contract' && Number(r.id) > 0;
          const pct = Math.min(100, Math.max(0, Number(r.progress_pct || 0)));
          const rowClick = canEdit
            ? `class="bcr-clickable-row" title="Klik untuk lihat & catat jadwal cicilan" onclick="BCR.openRekapSchedule(${r.id})"`
            : '';
          return `
            <tr ${rowClick}>
              <td>${startNo + i}</td>
              <td class="cell-name">${esc(r.unit_code)}</td>
              <td><strong>${esc(r.buyer_name)}</strong><div style="font-size:11.5px;color:var(--t-muted)">Sales: ${esc(r.sales_name || '-')} &middot; ${esc(r.periode || '')}</div></td>
              <td class="cell-price" style="text-align:end">${esc(fmtNum(r.price))}</td>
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
          <td></td>
          <td style="text-align:end">${esc(fmtNum(sumPaidAll))}</td>
          <td style="text-align:end">${esc(fmtNum(sumRemAll))}</td>
          <td></td>
        </tr>`;
      return;
    }

    // Matrix mode: max 12 month columns for selected year
    const months = state.rekapMonths || [];
    const baseCols = ['No.', 'Blok / Unit', 'Nama Pembeli', 'Nilai Jual', 'Sales', 'Cara Bayar'];
    thead.innerHTML =
      '<tr>' +
      baseCols.map((h) => `<th scope="col">${esc(h)}</th>`).join('') +
      months.map((m) => `<th scope="col" style="text-align:end">${esc(m.label)}</th>`).join('') +
      '</tr>';

    const totalCols = baseCols.length + months.length;
    if (pg.rows.length === 0) {
      tbody.innerHTML = `<tr><td colspan="${totalCols}" class="bcr-empty">Belum ada data rekap penjualan.</td></tr>`;
      tfoot.innerHTML = '';
      return;
    }

    tbody.innerHTML = pg.rows
      .map((r, i) => {
        const canEdit = r.source === 'contract' && Number(r.id) > 0;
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
        <td colspan="2"></td>
        ${monthTotals}
      </tr>`;
  }

  async function openRekapSchedule(id, focusYm = '') {
    try {
      const data = await api(`/api/submissions/rekap/${id}/schedule`);
      const c = data.contract;
      const scheds = data.schedules || [];
      const paidTotal = scheds.reduce((a, s) => a + Number(s.amount_paid || 0), 0);
      const rem = Math.max(0, Number(c.price || 0) - paidTotal);
      const defaultYm = focusYm || (scheds[scheds.length - 1]?.period_ym || `${state.rekapYear || '2026'}-01`);
      const existing = scheds.find((s) => s.period_ym === defaultYm);

      const schedRows =
        scheds.length === 0
          ? `<tr><td colspan="5" class="bcr-empty">Belum ada pembayaran tercatat.</td></tr>`
          : scheds
              .map(
                (s) => `
                <tr class="bcr-clickable-row" onclick="BCR.fillScheduleEdit('${esc(s.period_ym)}', ${Number(s.amount_paid || 0)}, '${esc(s.note || '')}')">
                  <td><span class="bcr-mono">${esc(s.period_ym)}</span></td>
                  <td style="text-align:end;font-weight:600">${esc(rp(s.amount_paid))}</td>
                  <td><span class="badge ${Number(s.amount_paid) > 0 ? 'success' : 'warning'} dot">${esc(s.status || 'Lunas')}</span></td>
                  <td style="font-size:12px;color:var(--t-muted)">${esc(s.note || '-')}</td>
                  <td style="text-align:end"><button type="button" class="btn btn--ghost btn--sm">Edit</button></td>
                </tr>`
              )
              .join('');

      openModal(
        `Jadwal Pembayaran — ${c.unit_code}`,
        `
        <div class="bcr-info-grid">
          <div class="bcr-info-item"><span>Blok / Unit</span><b>${esc(c.unit_code)}</b></div>
          <div class="bcr-info-item"><span>Pembeli</span><b>${esc(c.buyer_name)}</b></div>
          <div class="bcr-info-item"><span>Nilai Jual</span><b>${esc(rp(c.price))}</b></div>
          <div class="bcr-info-item"><span>Total Terbayar</span><b class="bcr-txt-ok">${esc(rp(paidTotal))}</b></div>
          <div class="bcr-info-item"><span>Sisa Piutang</span><b class="${rem > 0 ? 'bcr-txt-warn' : 'bcr-txt-done'}">${esc(rp(rem))}</b></div>
          <div class="bcr-info-item"><span>Cara Bayar</span><b>${esc(c.payment_label || '-')}</b></div>
        </div>
        <form id="rekap-pay-form" onsubmit="BCR.submitRekapPayment(event, ${c.id})" style="padding:14px;border:1px solid var(--border);border-radius:10px;background:var(--bg-hover)">
          <div style="font-weight:600;font-size:13px;margin-bottom:10px">Catat / Ubah Pembayaran Bulan</div>
          <div class="form-grid" style="grid-template-columns:1fr 1fr">
            <div class="field">
              <label class="field-label" for="rp_ym">Bulan</label>
              <input id="rp_ym" name="ym" class="input" type="month" value="${esc(defaultYm)}" required />
            </div>
            <div class="field">
              <label class="field-label" for="rp_amount">Nominal (Rp)</label>
              <input id="rp_amount" name="amount" class="input" type="number" min="0" value="${existing ? Number(existing.amount_paid || 0) : ''}" placeholder="0 untuk hapus" required />
            </div>
            <div class="field span-2">
              <label class="field-label" for="rp_note">Catatan (opsional)</label>
              <input id="rp_note" name="note" class="input" value="${esc(existing?.note || '')}" placeholder="No. transfer / keterangan" />
            </div>
          </div>
          <div class="form-actions" style="margin-top:12px">
            <button type="submit" class="btn btn--primary">Simpan Pembayaran</button>
          </div>
        </form>
        <div>
          <div style="font-weight:600;font-size:13px;margin-bottom:8px">Riwayat Jadwal (${scheds.length} bulan tercatat)</div>
          <div class="table-scroll" style="max-height:280px;overflow-y:auto">
            <table class="table">
              <thead><tr><th>Bulan</th><th style="text-align:end">Nominal</th><th>Status</th><th>Catatan</th><th style="text-align:end">Aksi</th></tr></thead>
              <tbody>${schedRows}</tbody>
            </table>
          </div>
        </div>`
      );
    } catch (e) {
      toast(e.message, true);
    }
  }

  function fillScheduleEdit(ym, amount, note) {
    const yEl = document.getElementById('rp_ym');
    const aEl = document.getElementById('rp_amount');
    const nEl = document.getElementById('rp_note');
    if (yEl) yEl.value = ym;
    if (aEl) aEl.value = amount;
    if (nEl) nEl.value = note;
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
      if (dateEl && dateEl.tagName === 'SELECT' && Array.isArray(data.dates)) {
        const cur = data.date || date;
        dateEl.innerHTML = data.dates
          .map((d) => `<option value="${esc(d)}" ${d === cur ? 'selected' : ''}>${esc(d)}</option>`)
          .join('');
      }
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

    const pg = paginate(list, state.logPage, 15);
    state.logPage = pg.page;
    renderPagination('log-pagination', pg, 'setLogPage');

    if (pg.rows.length === 0) {
      tbody.innerHTML = `<tr><td colspan="5" class="bcr-empty">Tidak ada log pada tanggal / filter ini.</td></tr>`;
      return;
    }

    tbody.innerHTML = pg.rows
      .map(
        (e) => `
        <tr>
          <td style="white-space:nowrap"><span class="bcr-mono">${esc(e.time)}</span></td>
          <td>${logLevelBadge(e.level)}</td>
          <td><strong>${esc(e.category)}</strong><div style="font-size:11.5px;color:var(--t-muted)">${esc(e.action)}</div></td>
          <td style="white-space:nowrap">${esc(e.actor)}${e.ip ? `<div style="font-size:11px;color:var(--t-muted)">${esc(e.ip)}</div>` : ''}</td>
          <td style="white-space:pre-wrap;max-width:520px;font-size:12.5px;line-height:1.45">${esc(e.message)}</td>
        </tr>`
      )
      .join('');
  }

  function refreshCurrentPage() {
    const page = cfg.activePage;
    if (page === 'dashboard') loadDashboard();
    else if (page === 'pengajuan') loadSubmissions();
    else if (page === 'stok-unit') loadUnits();
    else if (page === 'rekap-penjualan') loadRekap();
    else if (page === 'logs') loadLogs();
    else if (page === 'users') loadUsers();
  }

  window.BCR = {
    menu,
    toggleSidebar,
    toggleTheme,
    closeModal,
    toggleFieldPw,
    setDashPage,
    applyDashDateFilter,
    resetDashDateFilter,
    onSubSearch,
    setSubFilter,
    setSubPage,
    resetSubFilter,
    renderSubmissions,
    openNewSubmission,
    syncUnitPrice,
    submitNewSubmission,
    openSubmissionDetail,
    printSubmission,
    submitDecision,
    onUnitSearch,
    setUnitFilter,
    zoomMap,
    resetMapView,
    setUnitPage,
    resetUnitFilter,
    openUnitDetail,
    renderUnits,
    openUnitForm,
    submitUnitForm,
    deleteUnit,
    onUserSearch,
    setUserFilter,
    setUserPage,
    resetUserFilter,
    renderUsers,
    toggleRevealUserPw,
    openUserForm,
    submitUserForm,
    deleteUser,
    loadRekap,
    setRekapMode,
    onRekapSearch,
    setRekapStatus,
    setRekapPage,
    openRekapSchedule,
    fillScheduleEdit,
    submitRekapPayment,
    loadLogs,
    onLogSearch,
    setLogPage,
    submitChangePassword,
  };

  document.addEventListener('click', (e) => {
    const tr = e.target.closest('.table tbody tr');
    if (!tr) return;
    const tbody = tr.parentElement;
    if (!tbody) return;
    tbody.querySelectorAll('tr.is-row-selected').forEach((row) => {
      if (row !== tr) row.classList.remove('is-row-selected');
    });
    tr.classList.toggle('is-row-selected');
  });

  document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('modal')?.addEventListener('close', rescueToast);
    refreshCurrentPage();
  });
})();
