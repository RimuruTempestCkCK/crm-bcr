/* Bumi Citra Regency - Pengajuan & Approval App (Adminator 2026 UI) */
(function () {
  const cfg = window.BCR_CONFIG || {};
  const PAGE_SIZE = 50;
  const DASH_PAGE_SIZE = 5;

  const CURRENT_REKAP_YEAR = String(Math.max(2026, new Date().getFullYear()));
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
    rekapYear: CURRENT_REKAP_YEAR,
    rekapMode: 'summary',
    rekapStatus: 'all',
    rekapPage: 1,
    logEntries: [],
    logPage: 1,
    komisiRows: [],
    komisiStatus: 'all',
    komisiPage: 1,
    finKomisiRows: [],
    finKomisiStatus: 'all',
    finKomisiPage: 1,
    commissionRatePct: 1.5,
    commissionRules: [],
    komisiSopError: '',
    paymentSchemes: [],
    rekapBlok: [],
    revealedPw: {},
  };

  const STAGES = [
    { no: 1, short: 'SM', label: 'Sales Manager (SM)', color: 'var(--info)' },
    { no: 2, short: 'GM', label: 'General Manager (GM)', color: 'var(--warning)' },
    { no: 3, short: 'DM', label: 'Direktur Marketing (DM)', color: 'var(--purple)' },
    { no: 4, short: 'COO', label: 'Chief Operating Officer (COO)', color: 'var(--info)' },
    { no: 5, short: 'Direksi', label: 'Direksi', color: 'var(--success)' },
  ];

  const PAYMENT_METHODS = [
    'Cash Keras',
    'KPR',
    'Cash Bertahap 12X',
    'Cash Bertahap 24X',
    'Cash Bertahap 36X',
    'Cash Bertahap 48X',
    'Cash Bertahap 60X',
    'Cash Bertahap 72X',
    'Cash Bertahap 88X',
    'Cash Bertahap 120X',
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
    const isOpen = Boolean(open);
    document.body.classList.toggle('has-drawer-open', isOpen);
    const btn = document.getElementById('bcr-menu-btn');
    if (btn) btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
  }

  function toggleSidebar() {
    const collapsed = document.body.classList.toggle('has-sidebar-collapsed');
    const btn = document.getElementById('bcr-collapse-btn');
    if (btn) btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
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

  function statusBadge(status, stageShort = '', isExpired = false) {
    const s = String(status || '').toLowerCase();
    if (s === 'approved' || s === 'disetujui') return `<span class="badge success dot">Disetujui</span>`;
    if (s === 'rejected' || s === 'ditolak') return `<span class="badge danger dot">Ditolak</span>`;
    if (s === 'revisi') {
      return isExpired
        ? `<span class="badge bcr-badge-hold dot">Kadaluarsa (3 Hari)</span>`
        : `<span class="badge bcr-badge-hold dot">Revisi (Direksi)</span>`;
    }
    const who = String(stageShort || '').trim();
    const label = who ? `Menunggu Approval ${who}` : 'Menunggu Approval';
    return `<span class="badge warning dot">${esc(label)}</span>`;
  }

  function formatSlaHint(deadlineAt) {
    if (!deadlineAt) return '';
    const endMs = new Date(String(deadlineAt).replace(' ', 'T')).getTime();
    if (isNaN(endMs)) return '';
    const diffMs = endMs - Date.now();
    if (diffMs <= 0) return 'Melewati batas 3 hari';
    const totalHours = Math.floor(diffMs / 3600000);
    const days = Math.floor(totalHours / 24);
    const hours = totalHours % 24;
    if (days > 0) return `Sisa waktu: ${days}h ${hours}j`;
    const mins = Math.max(1, Math.floor((diffMs % 3600000) / 60000));
    return hours > 0 ? `Sisa waktu: ${hours}j ${mins}m` : `Sisa waktu: ${mins}m`;
  }

  function normalizeUnitStatus(status) {
    const s = String(status || '').trim().toLowerCase();
    if (s === 'tersedia') return 'Tersedia';
    if (s === 'belum dibuka' || s === 'tidak tersedia' || s === 'hold') return 'Belum Dibuka';
    if (s === 'menunggu approval' || s.includes('menunggu') || s.includes('pending') || s.includes('booking')) return 'Menunggu Approval';
    if (s === 'terjual') return 'Terjual';
    return 'Tersedia';
  }

  function unitBadge(status, pendingStageShort = '') {
    const st = normalizeUnitStatus(status);
    if (st === 'Tersedia') return `<span class="badge success dot">Tersedia</span>`;
    if (st === 'Belum Dibuka') return `<span class="badge bcr-badge-hold dot">Belum Dibuka</span>`;
    if (st === 'Menunggu Approval') {
      const who = String(pendingStageShort || '').trim();
      const label = who ? `Menunggu Approval ${who}` : 'Menunggu Approval';
      return `<span class="badge warning dot">${esc(label)}</span>`;
    }
    return `<span class="badge danger dot">Terjual</span>`;
  }

  function renderMiniSteps(sub) {
    const st = sub.status;
    const curr = Number(sub.current_stage || 1);
    const logs = sub.approvals || [];
    const rejStage = logs.find((l) => l.decision === 'Rejected')?.stage_no;
    const lastExp = [...logs].reverse().find((l) => String(l.decision || '').toLowerCase() === 'expired');
    const expStage = (st === 'Revisi' && sub.is_expired_revisi && lastExp) ? Number(lastExp.stage_no || 0) : 0;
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
        } else if (expStage > 0) {
          if (stg.no < expStage) cls = 'is-done';
          else if (stg.no === expStage) cls = 'is-rej';
        } else if ((st === 'Pending' || st === 'Revisi') && stg.no === curr) {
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
      const pEl = document.getElementById('dash-period');
      const dfEl = document.getElementById('dash-date-from');
      const dtEl = document.getElementById('dash-date-to');
      const period = pEl?.value || 'y';

      if (period !== 'r' && dfEl && dtEl && (!dfEl.value || !dtEl.value)) {
        const range = calculatePeriodDates(period);
        dfEl.value = range.from;
        dtEl.value = range.to;
      }

      const df = dfEl?.value || '';
      const dt = dtEl?.value || '';
      const qs = new URLSearchParams();
      if (df) qs.set('date_from', df);
      if (dt) qs.set('date_to', dt);
      const query = qs.toString() ? `?${qs.toString()}` : '';

      const data = await api(`/api/dashboard${query}`);
      const k = data.kpi || {};
      const myStage = cfg.user.approvalStage;
      const myRole = cfg.user.role || '';
      const isSales = Boolean(cfg.user.isSales);
      const isMonitor = Boolean(cfg.user.isAdmin) || myRole === 'Finance';

      const firstLabel = isSales ? 'Pengajuan Saya' : isMonitor ? 'Total Pengajuan' : `Menunggu ${myRole}`;
      const firstVal = (isSales || isMonitor) ? (k.submissions_total ?? 0) : (k.my_queue ?? 0);
      const soldLabel = isSales ? 'Disetujui' : 'Terjual';
      const soldVal = isSales ? (k.submissions_approved ?? 0) : (k.sold_total ?? k.submissions_approved ?? 0);

      const stats = [
        { label: firstLabel, val: firstVal },
        { label: 'Diproses', val: k.submissions_pending ?? 0 },
        { label: soldLabel, val: soldVal },
        { label: 'Ditolak', val: k.submissions_rejected ?? 0 },
      ];

      document.getElementById('dash-kpis').innerHTML = stats
        .map(
          (c, i) => `<div class="bcr-stat-item${i === 0 ? ' is-primary' : ''}"><span>${esc(c.label)}</span><strong>${esc(c.val)}</strong></div>`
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

  function localIsoDate(d) {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  }

  function calculatePeriodDates(period) {
    const today = new Date();
    const startWeek = (date) => {
      const r = new Date(date);
      const day = r.getDay() || 7;
      r.setDate(r.getDate() - day + 1);
      return r;
    };
    let from = new Date(today);
    let to = new Date(today);
    if (period === 'w') {
      from = startWeek(today);
      to = new Date(from);
      to.setDate(from.getDate() + 6);
    } else if (period === '2w') {
      const last = new Date(today);
      last.setDate(today.getDate() - 7);
      from = startWeek(last);
      to = new Date(from);
      to.setDate(from.getDate() + 6);
    } else if (period === 'm') {
      from = new Date(today.getFullYear(), today.getMonth(), 1);
    } else if (period === '1m') {
      from = new Date(today.getFullYear(), today.getMonth() - 1, 1);
      to = new Date(today.getFullYear(), today.getMonth(), 0);
    } else if (period === '1mnow') {
      from = new Date(today.getFullYear(), today.getMonth() - 1, 1);
    } else if (period === '3m') {
      from = new Date(today.getFullYear(), today.getMonth() - 3, 1);
    } else if (period === '6m') {
      from = new Date(today.getFullYear(), today.getMonth() - 6, 1);
    } else if (period === 'y') {
      from = new Date(today.getFullYear(), 0, 1);
    } else if (period === '1y') {
      from = new Date(today.getFullYear() - 1, 0, 1);
      to = new Date(today.getFullYear() - 1, 11, 31);
    }
    return { from: localIsoDate(from), to: localIsoDate(to) };
  }

  function onDashPeriodChange(period) {
    const customWrap = document.getElementById('dash-custom-dates');
    const df = document.getElementById('dash-date-from');
    const dt = document.getElementById('dash-date-to');
    if (customWrap) customWrap.hidden = period !== 'r';
    if (period !== 'r' && df && dt) {
      const { from, to } = calculatePeriodDates(period);
      df.value = from;
      dt.value = to;
      loadDashboard();
    } else if (df) {
      df.focus();
    }
  }

  function onDashManualDate() {
    const pEl = document.getElementById('dash-period');
    const customWrap = document.getElementById('dash-custom-dates');
    if (pEl) pEl.value = 'r';
    if (customWrap) customWrap.hidden = false;
  }

  function applyDashDateFilter(e) {
    e.preventDefault();
    const dfEl = document.getElementById('dash-date-from');
    const dtEl = document.getElementById('dash-date-to');
    if (dfEl && dtEl && (!dfEl.value || !dtEl.value)) {
      toast('Pilih tanggal awal dan akhir terlebih dahulu.', true);
      return;
    }
    if (dfEl && dtEl && dfEl.value > dtEl.value) {
      const tmp = dfEl.value;
      dfEl.value = dtEl.value;
      dtEl.value = tmp;
    }
    loadDashboard();
  }

  function resetDashDateFilter() {
    const pEl = document.getElementById('dash-period');
    const customWrap = document.getElementById('dash-custom-dates');
    const df = document.getElementById('dash-date-from');
    const dt = document.getElementById('dash-date-to');
    if (pEl) pEl.value = 'y';
    if (customWrap) customWrap.hidden = true;
    const { from, to } = calculatePeriodDates('y');
    if (df) df.value = from;
    if (dt) dt.value = to;
    loadDashboard();
  }

  let lastTrendPoints = null;
  let chartResizeTimer = null;

  function renderLineChart(points) {
    const wrap = document.getElementById('chart-line-wrap');
    if (!wrap) return;
    lastTrendPoints = points || [];
    if (!points || points.length === 0) {
      wrap.innerHTML = `<div class="bcr-empty">Belum ada pengajuan atau penjualan pada rentang tanggal ini. Coba pilih periode lain.</div>`;
      return;
    }

    const cw = Math.round(wrap.clientWidth || wrap.getBoundingClientRect().width || 1000);
    const isNarrow = cw < 520;
    const W = Math.max(320, cw);
    const H = isNarrow ? 210 : 260;
    const padL = isNarrow ? 30 : 38;
    const padR = isNarrow ? 14 : 20;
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

    // Smooth cubic bezier curve matching CakrawalaFE ApexCharts style
    const smoothPath = (coords) => {
      if (coords.length === 1) return `M${coords[0][0].toFixed(1)},${coords[0][1].toFixed(1)}`;
      let d = `M${coords[0][0].toFixed(1)},${coords[0][1].toFixed(1)}`;
      for (let i = 0; i < coords.length - 1; i++) {
        const p0 = coords[i];
        const p1 = coords[i + 1];
        const cx = ((p0[0] + p1[0]) / 2).toFixed(1);
        d += ` C${cx},${p0[1].toFixed(1)} ${cx},${p1[1].toFixed(1)} ${p1[0].toFixed(1)},${p1[1].toFixed(1)}`;
      }
      return d;
    };
    const baseLineY = (padT + plotH).toFixed(1);
    const areaPath = (coords) =>
      `${smoothPath(coords)} L${coords[coords.length - 1][0].toFixed(1)},${baseLineY} L${coords[0][0].toFixed(1)},${baseLineY} Z`;

    const gridSteps = Math.min(4, yMax);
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
      .map(
        (c, i) =>
          `<circle class="bcr-chart-dot is-sub" cx="${c[0]}" cy="${c[1]}" r="3.5"><title>${esc(points[i].label)}: ${points[i].submitted} pengajuan</title></circle>`
      )
      .join('');
    const appDots = appCoords
      .map(
        (c, i) =>
          `<circle class="bcr-chart-dot is-app" cx="${c[0]}" cy="${c[1]}" r="3.5"><title>${esc(points[i].label)}: ${points[i].approved} disetujui</title></circle>`
      )
      .join('');

    const hitZones = points
      .map((p, i) => {
        const x = xAt(i);
        const half = points.length > 1 ? stepX / 2 : plotW / 2;
        const rx = Math.max(padL, x - half);
        const rw = Math.min(W - padR, x + half) - rx;
        return `<rect class="bcr-chart-hit" x="${rx.toFixed(1)}" y="${padT}" width="${Math.max(8, rw).toFixed(1)}" height="${plotH}" fill="transparent" data-idx="${i}" />`;
      })
      .join('');

    wrap.innerHTML = `
      <div class="bcr-chart-stage">
        <svg class="bcr-line-svg" viewBox="0 0 ${W} ${H}" preserveAspectRatio="xMidYMid meet" role="img" aria-label="Grafik area pengajuan dan penjualan">
          <defs>
            <linearGradient id="bcrGradSub" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stop-color="#113B31" stop-opacity="0.38" />
              <stop offset="95%" stop-color="#113B31" stop-opacity="0.03" />
            </linearGradient>
            <linearGradient id="bcrGradApp" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stop-color="#10B981" stop-opacity="0.32" />
              <stop offset="95%" stop-color="#10B981" stop-opacity="0.02" />
            </linearGradient>
          </defs>
          ${gridHtml}
          <line id="bcr-chart-cross" x1="0" y1="${padT}" x2="0" y2="${padT + plotH}" stroke="#113B31" stroke-opacity="0.3" stroke-dasharray="3 3" style="opacity:0;pointer-events:none" />
          <path class="bcr-area-sub" d="${areaPath(subCoords)}" fill="url(#bcrGradSub)" />
          <path class="bcr-area-app" d="${areaPath(appCoords)}" fill="url(#bcrGradApp)" />
          <path class="bcr-line-sub" d="${smoothPath(subCoords)}" fill="none" stroke="#113B31" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" />
          <path class="bcr-line-app" d="${smoothPath(appCoords)}" fill="none" stroke="#10B981" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" />
          ${subDots}
          ${appDots}
          ${xLabels}
          ${hitZones}
        </svg>
        <div class="bcr-chart-tooltip" id="bcr-chart-tip" hidden></div>
      </div>`;

    const stage = wrap.querySelector('.bcr-chart-stage');
    const cross = document.getElementById('bcr-chart-cross');
    const tip = document.getElementById('bcr-chart-tip');
    if (stage && cross && tip) {
      const showTip = (idx) => {
        const p = points[idx];
        if (!p) return;
        const x = xAt(idx);
        cross.setAttribute('x1', x.toFixed(1));
        cross.setAttribute('x2', x.toFixed(1));
        cross.style.opacity = '1';

        const revHtml = Number(p.revenue || 0) > 0
          ? `<div class="bcr-tip-row"><span class="bcr-tip-lbl">Nilai Terjual</span><b>${esc(rp(p.revenue))}</b></div>`
          : '';
        tip.innerHTML = `
          <div class="bcr-tip-title">${esc(p.label)}</div>
          <div class="bcr-tip-row"><span class="bcr-tip-lbl"><i style="background:#113B31"></i>Pengajuan</span><b>${Number(p.submitted || 0)}</b></div>
          <div class="bcr-tip-row"><span class="bcr-tip-lbl"><i style="background:#10B981"></i>Terjual</span><b>${Number(p.approved || 0)} unit</b></div>
          ${revHtml}`;
        tip.hidden = false;

        const pct = (x / W) * 100;
        tip.style.left = `${pct}%`;
        tip.classList.toggle('is-right', pct > 68);
        tip.classList.toggle('is-left', pct < 18);
      };
      const hideTip = () => {
        cross.style.opacity = '0';
        tip.hidden = true;
      };
      wrap.querySelectorAll('.bcr-chart-hit').forEach((rect) => {
        const idx = Number(rect.dataset.idx);
        rect.addEventListener('pointerenter', () => showTip(idx));
        rect.addEventListener('click', () => showTip(idx));
      });
      stage.addEventListener('pointerleave', hideTip);
    }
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
      tbody.innerHTML = `<tr><td colspan="7" class="bcr-empty">Belum ada pengajuan pada periode ini. Ubah filter periode untuk melihat data lain.</td></tr>`;
      return;
    }
    tbody.innerHTML = pg.rows
      .map(
        (s) => `
        <tr>
          <td class="cell-name">${esc(s.submission_code)}<div style="font-size:12px;color:var(--t-muted)">${esc(fmtDate(s.submitted_at))}</div></td>
          <td><span class="bcr-mono">${esc(s.unit_code)}</span></td>
          <td>${esc(s.buyer_name)}<div style="font-size:12px;color:var(--t-muted)">${esc(s.buyer_phone)}</div></td>
          <td>${esc(s.sales_name)}</td>
          <td class="cell-price">${esc(rp(s.price))}</td>
          <td>${renderMiniSteps(s)}${s.approval_deadline_at ? `<div style="font-size:11px;color:var(--t-muted);margin-top:3px">${esc(formatSlaHint(s.approval_deadline_at))}</div>` : ''}</td>
          <td style="text-align:end">
            <button type="button" class="btn btn--sm ${(s.can_decide || s.can_resubmit) ? 'btn--primary' : 'btn--ghost'}" onclick="BCR.openSubmissionDetail(${s.id})">
              ${s.can_resubmit ? (s.is_expired_revisi ? 'Ajukan Ulang' : 'Revisi') : s.can_decide ? 'Proses' : 'Detail'}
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

  function getFilteredSubmissions() {
    const q = (document.getElementById('sub-search')?.value || '').trim().toLowerCase();
    return state.submissions.filter((s) => {
      if (state.subFilter === 'mine' && !s.can_decide) return false;
      if (['Pending', 'Revisi', 'Approved', 'Rejected'].includes(state.subFilter) && s.status !== state.subFilter) return false;
      if (q) {
        const hay = `${s.submission_code || ''} ${s.unit_code || ''} ${s.buyer_name || ''} ${s.buyer_phone || ''} ${s.sales_name || ''} ${s.payment_method || ''} ${s.periode_label || ''} ${s.due_date_note || ''}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });
  }

  function updateSubExportLink() {
    const expBtn = document.getElementById('sub-export-btn');
    if (!expBtn) return;
    const q = (document.getElementById('sub-search')?.value || '').trim();
    const qs = new URLSearchParams({
      scope: 'submissions',
      status: state.subFilter || 'all',
    });
    if (q) qs.set('q', q);
    expBtn.href = `${cfg.baseUrl}/api/submissions/export?${qs.toString()}`;
  }

  function printSubmissionsList() {
    const list = getFilteredSubmissions();
    const q = (document.getElementById('sub-search')?.value || '').trim();
    const stLabels = { all: 'Semua Status', mine: 'Menunggu Saya', Pending: 'Diproses', Revisi: 'Revisi / Kadaluarsa', Approved: 'Disetujui', Rejected: 'Ditolak' };
    const filterInfo = [stLabels[state.subFilter] || state.subFilter];
    if (q) filterInfo.push(`Pencarian: "${q}"`);

    const rowsHtml = list.length === 0
      ? `<tr><td colspan="9" style="text-align:center;color:#647871;padding:18px">Tidak ada data pengajuan yang sesuai dengan filter.</td></tr>`
      : list.map((s, idx) => `<tr>
          <td style="text-align:center">${idx + 1}</td>
          <td style="white-space:nowrap">${esc(s.submission_code)}<div style="font-size:10px;color:#647871">${esc(fmtDate(s.submitted_at))}</div></td>
          <td style="text-align:center">${esc(s.unit_code)}</td>
          <td>${esc(s.buyer_name)}<div style="font-size:10px;color:#647871">${esc(s.buyer_phone || '')}</div></td>
          <td>${esc(s.sales_name)}</td>
          <td>${esc(s.payment_method || '-')}</td>
          <td style="text-align:right;white-space:nowrap">${esc(rp(s.price))}</td>
          <td style="text-align:center">${esc(s.stage_short || '-')}</td>
          <td style="text-align:center">${esc(s.is_expired_revisi ? 'Kadaluarsa (3 Hari)' : (stLabels[s.status] || s.status))}</td>
        </tr>`).join('');

    const sumPrice = list.reduce((a, s) => a + Number(s.price || 0), 0);
    const w = window.open('', '_blank', 'width=1100,height=740');
    if (!w) {
      toast('Popup diblokir browser. Izinkan popup untuk mencetak.', true);
      return;
    }
    w.document.write(`<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Daftar Pengajuan - Bumi Citra Regency</title>
      <style>
        @page { size: A4 landscape; margin: 12mm; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { font-family: Arial, sans-serif; color: #11241f; margin: 0; padding: 16px; font-size: 11px; }
        h1 { margin: 0 0 4px; font-size: 16px; color: #113b31; }
        .sub { margin: 0 0 12px; color: #4b6059; font-size: 11px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; vertical-align: top; }
        th { background: #113b31; color: #fff; font-weight: 600; text-align: center; }
        tbody tr:nth-child(even) td { background: #f7faf8; }
        tfoot td { background: #e6f2ee; color: #113b31; font-weight: 400; border-top: 2px solid #113b31; }
      </style></head><body>
      <h1>Data Pengajuan &amp; Approval - Bumi Citra Regency</h1>
      <p class="sub">${esc(filterInfo.join(' · '))} &middot; ${list.length} data &middot; Dicetak ${esc(fmtDate(new Date().toISOString()))}</p>
      <table>
        <thead><tr><th>No.</th><th>Kode &amp; Tanggal</th><th>Unit</th><th>Pembeli</th><th>Sales</th><th>Cara Bayar</th><th>Harga</th><th>Tahap</th><th>Status</th></tr></thead>
        <tbody>${rowsHtml}</tbody>
        <tfoot><tr><td colspan="6">Total (${list.length} pengajuan)</td><td style="text-align:right">${esc(rp(sumPrice))}</td><td colspan="2"></td></tr></tfoot>
      </table>
      <script>window.onload = function(){ setTimeout(function(){ window.print(); }, 120); };<\/script>
      </body></html>`);
    w.document.close();
  }

  function toggleResetBtn(id, active) {
    const btn = document.getElementById(id);
    if (btn) btn.hidden = !active;
  }

  function renderSubmissions() {
    updateSubExportLink();
    const tbody = document.getElementById('sub-tbody');
    if (!tbody) return;
    const q = (document.getElementById('sub-search')?.value || '').trim();
    const isFiltered = q !== '' || state.subFilter !== 'all';
    toggleResetBtn('sub-reset-btn', isFiltered);
    const list = getFilteredSubmissions();

    const pg = paginate(list, state.subPage, PAGE_SIZE);
    state.subPage = pg.page;
    renderPagination('sub-pagination', pg, 'setSubPage');

    if (pg.rows.length === 0) {
      tbody.innerHTML = `<tr><td colspan="8" class="bcr-empty">${isFiltered ? 'Tidak ada pengajuan yang cocok dengan filter saat ini. Klik Reset untuk menampilkan semua data.' : 'Belum ada data pengajuan.'}</td></tr>`;
      return;
    }

    tbody.innerHTML = pg.rows
      .map(
        (s) => `
        <tr>
          <td class="cell-name">${esc(s.submission_code)}<div style="font-size:12px;color:var(--t-muted)">${esc(fmtDate(s.submitted_at))}</div></td>
          <td><span class="bcr-mono">${esc(s.unit_code)}</span></td>
          <td>${esc(s.buyer_name)}<div style="font-size:12px;color:var(--t-muted)">${esc(s.buyer_phone)}</div></td>
          <td>${esc(s.sales_name)}</td>
          <td class="cell-price">${esc(rp(s.price))}<div style="font-size:12px;color:var(--t-muted)">${esc(s.payment_method)}</div></td>
          <td>${renderMiniSteps(s)}${s.approval_deadline_at ? `<div style="font-size:11px;color:var(--t-muted);margin-top:3px">${esc(formatSlaHint(s.approval_deadline_at))}</div>` : ''}</td>
          <td>${statusBadge(s.status, s.stage_short, Boolean(s.is_expired_revisi))}</td>
          <td style="text-align:end">
            <button type="button" class="btn btn--sm ${(s.can_decide || s.can_resubmit) ? 'btn--primary' : 'btn--ghost'}" onclick="BCR.openSubmissionDetail(${s.id})">
              ${s.can_resubmit ? (s.is_expired_revisi ? 'Ajukan Ulang' : 'Revisi') : s.can_decide ? 'Proses' : 'Detail'}
            </button>
          </td>
        </tr>`
      )
      .join('');
  }

  function buildPeriodeOptions(selectedLabel = '') {
    const monthsId = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    const now = new Date();
    const labels = [];
    for (let i = 0; i < 24; i++) {
      const d = new Date(now.getFullYear(), now.getMonth() + i, 1);
      labels.push(`${monthsId[d.getMonth()]} ${d.getFullYear()}`);
    }
    const sel = String(selectedLabel || '').trim();
    if (sel && !labels.includes(sel)) {
      labels.unshift(sel);
    }
    return labels
      .map((label, i) => `<option value="${esc(label)}" ${(sel ? label === sel : i === 0) ? 'selected' : ''}>${esc(label)}</option>`)
      .join('');
  }

  function dueDateToIso(dueStr) {
    const s = String(dueStr || '').trim();
    if (/^\d{4}-\d{2}-\d{2}$/.test(s)) return s;
    const m = s.match(/(\d{1,2})/);
    if (!m) return '';
    const day = Math.min(31, Math.max(1, Number(m[1])));
    const now = new Date();
    const maxDay = new Date(now.getFullYear(), now.getMonth() + 1, 0).getDate();
    const safeDay = Math.min(day, maxDay);
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(safeDay).padStart(2, '0')}`;
  }

  function syncRevDueDateHint() {
    const el = document.getElementById('rev_due_date_note');
    const hint = document.getElementById('rev_due_date_hint');
    if (!hint) return;
    const label = formatDueDateNote(el?.value || '');
    hint.textContent = label ? `Format tersimpan: ${label}` : 'Pilih tanggal jatuh tempo bulanan.';
  }

  function formatDueDateNote(dateStr) {
    if (!dateStr) return '';
    const m = String(dateStr).match(/^\d{4}-\d{2}-(\d{2})$/);
    if (!m) return String(dateStr).trim();
    return `Setiap Tanggal ${Number(m[1])}`;
  }

  function syncDueDateHint() {
    const el = document.getElementById('sub_due_date_note');
    const hint = document.getElementById('sub_due_date_hint');
    if (!hint) return;
    const label = formatDueDateNote(el?.value || '');
    hint.textContent = label ? `Format tersimpan: ${label}` : 'Pilih tanggal jatuh tempo bulanan.';
  }

  function getSchemeMeta(pmName) {
    const target = String(pmName || '').trim().toLowerCase();
    return (state.paymentSchemes || []).find((s) => String(s.name || '').trim().toLowerCase() === target) || null;
  }

  function getSchemeBookingFee(pmName) {
    const m = getSchemeMeta(pmName);
    return m ? Number(m.booking_fee || 0) : 10000000;
  }

  function getSchemeTermsLabel(pmName) {
    const m = getSchemeMeta(pmName);
    if (!m || !m.notes) return '';
    return String(m.notes).replace(/\s*\(Kuota\s+\d+\s+unit\)\s*$/i, '').trim();
  }

  function getSchemeQuotaInfo(pmName) {
    const m = getSchemeMeta(pmName);
    if (!m || m.quota_units === null || m.quota_units === undefined || Number(m.quota_units) <= 0) {
      return { quota: null, used: 0, remaining: null, isFull: false };
    }
    const quota = Number(m.quota_units);
    const used = Number(m.used_units || 0);
    const remaining = m.remaining_quota !== null && m.remaining_quota !== undefined
      ? Math.max(0, Number(m.remaining_quota))
      : Math.max(0, quota - used);
    return { quota, used, remaining, isFull: remaining <= 0 };
  }

  function formatSchemeHint(pmName, adminOnlySuffix = false) {
    const terms = getSchemeTermsLabel(pmName);
    const q = getSchemeQuotaInfo(pmName);
    const parts = [];
    if (terms) parts.push(terms);
    if (q.quota !== null) {
      parts.push(q.isFull ? `Kuota penuh (0/${q.quota} unit)` : `Sisa kuota ${q.remaining}/${q.quota} unit`);
    }
    if (parts.length === 0) {
      return adminOnlySuffix
        ? 'Otomatis sesuai Cara Bayar (hanya dapat diubah oleh Admin).'
        : 'Otomatis sesuai master Cara Bayar.';
    }
    const base = parts.join(' · ');
    return adminOnlySuffix ? `${base} (hanya dapat diubah oleh Admin).` : `${base}.`;
  }

  function calcCommissionPreview(price, roleFilter = 'Sales') {
    const p = Number(price || 0);
    const rules = (state.commissionRules || []).filter((r) => Number(r.is_active ?? 1) === 1 && (!roleFilter || r.recipient_role === roleFilter));
    if (rules.length === 0) {
      const rate = Number(state.commissionRatePct ?? 1.5);
      const amt = Math.round(p * (rate / 100));
      return { total: amt, label: `Komisi ${fmtPct(rate)}%` };
    }
    let total = 0;
    const parts = [];
    rules.forEach((r) => {
      const val = Number(r.value || 0);
      const amt = r.calc_type === 'percent' ? Math.round(p * (val / 100)) : Math.round(val);
      total += amt;
      parts.push(r.calc_type === 'percent' ? `${r.name} ${fmtPct(val)}% (${rp(amt)})` : `${r.name} ${rp(amt)}`);
    });
    return { total, label: parts.join(' + ') };
  }

  function buildUnitPaymentOptions(unit, selectedPm = '') {
    const priceMap = unit && unit.prices && typeof unit.prices === 'object' ? unit.prices : {};
    const validSchemes = PAYMENT_METHODS.filter((pm) => Number(priceMap[pm] || 0) > 0);
    const list = validSchemes.length > 0 ? validSchemes : PAYMENT_METHODS;
    const sel = list.includes(selectedPm) ? selectedPm : '';
    return `<option value="" ${sel ? '' : 'selected'} disabled>-- Pilih Skema Pembayaran --</option>` +
      list.map((pm) => {
        const q = getSchemeQuotaInfo(pm);
        const isLockedFull = q.isFull && pm !== sel;
        const suffix = q.quota !== null
          ? (isLockedFull ? ' (Kuota penuh)' : ` (Sisa ${q.remaining}/${q.quota})`)
          : '';
        return `<option value="${esc(pm)}" ${pm === sel ? 'selected' : ''} ${isLockedFull ? 'disabled' : ''}>${esc(pm)}${esc(suffix)}</option>`;
      }).join('');
  }

  async function openNewSubmission(preselectUnitId = null, preselectPaymentMethod = '') {
    try {
      const [unitData, commData, schemeData] = await Promise.all([
        api('/api/units'),
        api('/api/settings/commission').catch(() => ({ rate_pct: state.commissionRatePct ?? 1.5, rules: state.commissionRules || [] })),
        api('/api/payment-schemes').catch(() => ({ schemes: state.paymentSchemes || [] })),
      ]);
      if (commData && commData.rate_pct !== undefined) {
        state.commissionRatePct = Number(commData.rate_pct);
      }
      if (commData && Array.isArray(commData.rules)) {
        state.commissionRules = commData.rules;
      }
      if (schemeData && Array.isArray(schemeData.schemes)) {
        state.paymentSchemes = schemeData.schemes;
      }
      state.units = unitData.units || [];
      const available = state.units.filter((u) => normalizeUnitStatus(u.status) === 'Tersedia' && Number(u.is_open ?? 1) === 1);
      if (available.length === 0) {
        toast('Belum ada unit rumah yang dibuka dan berstatus Tersedia.', true);
        return;
      }
      const initialUnit = available.find((u) => Number(u.id) === Number(preselectUnitId)) || available[0];
      const opts = available
        .map(
          (u) =>
            `<option value="${u.id}" data-price="${u.base_price}" ${Number(initialUnit.id) === Number(u.id) ? 'selected' : ''}>${esc(u.code)} - Blok ${esc(u.block)} (${esc(u.unit_type)})${cfg.user.isSales ? '' : ` · ${esc(rp(u.base_price))}`}</option>`
        )
        .join('');
      const selPm = String(preselectPaymentMethod || '').trim();
      const pmOpts = buildUnitPaymentOptions(initialUnit, selPm);
      const todayIso = localIsoDate(new Date());

      openModal(
        'Buat Pengajuan Unit',
        `
        <form id="new-sub-form" onsubmit="BCR.submitNewSubmission(event)">
          <div class="bcr-req-note">* Wajib diisi</div>
          <div class="form-grid">
            <div class="field span-2">
              <label class="field-label" for="sub_unit_id">Unit Rumah (Hanya unit yang sudah dibuka &amp; Tersedia)<span class="bcr-req" aria-hidden="true">*</span></label>
              <select id="sub_unit_id" name="unit_id" class="select" required onchange="BCR.onSubUnitChange()">
                ${opts}
              </select>
            </div>
            <div class="field">
              <label class="field-label" for="sub_buyer_name">Nama Pembeli<span class="bcr-req" aria-hidden="true">*</span></label>
              <input id="sub_buyer_name" name="buyer_name" class="input" placeholder="Nama lengkap pembeli" required />
            </div>
            <div class="field">
              <label class="field-label" for="sub_buyer_phone">No. HP / WhatsApp<span class="bcr-req" aria-hidden="true">*</span></label>
              <input id="sub_buyer_phone" name="buyer_phone" class="input" placeholder="08xxxxxxxxxx" required />
            </div>
            <div class="field">
              <label class="field-label" for="sub_payment_method">Cara Bayar (Pricelist)<span class="bcr-req" aria-hidden="true">*</span></label>
              <select id="sub_payment_method" name="payment_method" class="select" required onchange="BCR.syncUnitPrice()">
                ${pmOpts}
              </select>
            </div>
            <div class="field">
              <label class="field-label" for="sub_periode_label">Periode<span class="bcr-req" aria-hidden="true">*</span></label>
              <select id="sub_periode_label" name="periode_label" class="select" required>
                ${buildPeriodeOptions()}
              </select>
            </div>
            <div class="field">
              <label class="field-label" for="sub_due_date_note">Jatuh Tempo<span class="bcr-req" aria-hidden="true">*</span></label>
              <input id="sub_due_date_note" name="due_date_note" class="input" type="date" value="${esc(todayIso)}" required onchange="BCR.syncDueDateHint()" />
              <div id="sub_due_date_hint" class="bcr-field-hint"></div>
            </div>
            <div class="field">
              <label class="field-label" for="sub_price">Nilai Jual (Rp)<span class="bcr-req" aria-hidden="true">*</span></label>
              <input id="sub_price" name="price" class="input" type="number" min="0" value="0" readonly required />
              <div id="sub_price_hint" class="bcr-field-hint"></div>
            </div>
            <div class="field">
              <label class="field-label" for="sub_booking_fee">Booking Fee (Rp)</label>
              <input id="sub_booking_fee" class="input" type="text" value="-" readonly />
              <div id="sub_bf_hint" class="bcr-field-hint">Otomatis sesuai Cara Bayar (hanya dapat diubah oleh Admin).</div>
            </div>
            <div class="field">
              <label class="field-label" for="sub_komisi_est">Estimasi Komisi Sales (SOP)</label>
              <input id="sub_komisi_est" class="input" type="text" value="-" readonly />
              <div id="sub_komisi_hint" class="bcr-field-hint">Otomatis sesuai SOP Komisi Sales.</div>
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
      syncUnitPrice();
      syncDueDateHint();
    } catch (e) {
      toast(e.message, true);
    }
  }

  function onSubUnitChange() {
    const unitSel = document.getElementById('sub_unit_id');
    const pmSel = document.getElementById('sub_payment_method');
    if (!unitSel || !pmSel) return;
    const unit = state.units.find((u) => Number(u.id) === Number(unitSel.value));
    const currentPm = pmSel.value || '';
    pmSel.innerHTML = buildUnitPaymentOptions(unit, currentPm);
    syncUnitPrice();
  }

  function syncUnitPrice() {
    const unitSel = document.getElementById('sub_unit_id');
    const pmSel = document.getElementById('sub_payment_method');
    const priceInput = document.getElementById('sub_price');
    const hintEl = document.getElementById('sub_price_hint');
    const bfEl = document.getElementById('sub_booking_fee');
    const bfHint = document.getElementById('sub_bf_hint');
    const komEl = document.getElementById('sub_komisi_est');
    const komHint = document.getElementById('sub_komisi_hint');
    if (!unitSel || !priceInput) return;

    const unit = state.units.find((u) => Number(u.id) === Number(unitSel.value));
    const pm = pmSel ? pmSel.value : '';
    if (!pm) {
      priceInput.value = '';
      priceInput.readOnly = true;
      if (hintEl) hintEl.textContent = 'Pilih skema pembayaran terlebih dahulu untuk menampilkan harga.';
      if (bfEl) bfEl.value = '-';
      if (bfHint) bfHint.textContent = 'Otomatis sesuai Cara Bayar (hanya dapat diubah oleh Admin).';
      if (komEl) komEl.value = '-';
      if (komHint) komHint.textContent = 'Otomatis sesuai SOP Komisi Sales.';
      return;
    }
    const priceMap = unit && unit.prices && typeof unit.prices === 'object' ? unit.prices : {};
    const exactPrice = Number(priceMap[pm] || 0) > 0 ? Number(priceMap[pm]) : Number(unit?.base_price || 0);
    const bf = getSchemeBookingFee(pm);

    priceInput.value = exactPrice;
    priceInput.readOnly = true;
    if (hintEl) hintEl.textContent = `Otomatis sesuai pricelist ${pm}: ${rp(exactPrice)}`;
    if (bfEl) bfEl.value = rp(bf);
    if (bfHint) bfHint.textContent = formatSchemeHint(pm, true);
    const preview = calcCommissionPreview(exactPrice, 'Sales');
    if (komEl) komEl.value = exactPrice > 0 ? rp(preview.total) : '-';
    if (komHint) komHint.textContent = exactPrice > 0 ? preview.label : 'Otomatis sesuai SOP Komisi Sales.';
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
          due_date_note: formatDueDateNote(form.due_date_note.value),
          price: Number(form.price.value || 0),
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

      if (s.can_revisi || s.can_resubmit) {
        const loaders = [
          api('/api/payment-schemes').then((p) => { state.paymentSchemes = p.schemes || []; }).catch(() => {}),
        ];
        if (!state.units || state.units.length === 0) {
          loaders.push(api('/api/units').then((u) => { state.units = u.units || []; }).catch(() => {}));
        }
        if (!state.commissionRules || state.commissionRules.length === 0) {
          loaders.push(api('/api/settings/commission').then((c) => {
            if (c && c.rate_pct !== undefined) state.commissionRatePct = Number(c.rate_pct);
            if (c && Array.isArray(c.rules)) state.commissionRules = c.rules;
          }).catch(() => {}));
        }
        if (loaders.length > 0) {
          await Promise.all(loaders);
        }
      }
      const subUnit = (state.units || []).find((u) => Number(u.id) === Number(s.unit_id)) || null;
      const hasSubBf = s.booking_fee !== null && s.booking_fee !== undefined && s.booking_fee !== '';
      const subBfAttr = hasSubBf ? String(Number(s.booking_fee)) : '';
      const initialBfDisplay = hasSubBf ? rp(s.booking_fee) : rp(getSchemeBookingFee(s.payment_method));

      const timelineHtml =
        logs.length === 0
          ? `<div class="bcr-empty">Belum ada riwayat catatan.</div>`
          : logs
              .map((l) => {
                const dec = String(l.decision || '').toLowerCase();
                const decText = dec === 'submitted'
                  ? 'Diajukan'
                  : dec === 'approved'
                    ? 'Disetujui'
                    : dec === 'revisi'
                      ? 'Revisi'
                      : dec === 'expired'
                        ? 'Kadaluarsa (3 Hari)'
                        : 'Ditolak';
                return `
                  <div class="bcr-tl-item ${dec}">
                    <div class="bcr-tl-top">
                      <strong>${esc(l.stage_label)} &middot; ${esc(decText)}</strong>
                      <span style="font-size:12px;color:var(--t-muted)">${esc(fmtDate(l.decided_at))}</span>
                    </div>
                    <div style="font-size:12px;color:var(--t-muted)">Oleh: ${esc(l.actor_name)} (${esc(l.actor_role)})</div>
                    <div class="bcr-tl-note" style="white-space:pre-wrap">${esc(l.note || '-')}</div>
                  </div>`;
              })
              .join('');

      const revisiFieldsHtml = s.can_revisi
        ? `
          <div id="rev-fields-wrap" class="bcr-revisi-box" style="display:none">
            <div class="bcr-revisi-title">Penyesuaian Data (Khusus Direksi)</div>
            <div class="form-grid">
              <div class="field">
                <label class="field-label" for="rev_buyer_name">Nama Pembeli</label>
                <input id="rev_buyer_name" class="input" value="${esc(s.buyer_name || '')}" />
              </div>
              <div class="field">
                <label class="field-label" for="rev_buyer_phone">No. HP Pembeli</label>
                <input id="rev_buyer_phone" class="input" value="${esc(s.buyer_phone || '')}" />
              </div>
              <div class="field">
                <label class="field-label" for="rev_payment_method">Cara Bayar (Pricelist Unit)</label>
                <select id="rev_payment_method" class="select" data-orig-pm="${esc(s.payment_method || '')}" data-orig-bf="${esc(subBfAttr)}" onchange="BCR.syncRevisiPrice(${Number(s.unit_id || 0)})">
                  ${buildUnitPaymentOptions(subUnit, s.payment_method || '')}
                </select>
              </div>
              <div class="field">
                <label class="field-label" for="rev_price">Nilai Jual (Rp)</label>
                <input id="rev_price" class="input" type="number" min="0" value="${Number(s.price || 0)}" readonly />
                <div id="rev_price_hint" class="bcr-field-hint">Otomatis sesuai pricelist resmi unit.</div>
              </div>
              <div class="field">
                <label class="field-label" for="rev_booking_fee">Booking Fee (Rp)</label>
                <input id="rev_booking_fee" class="input" type="text" value="${esc(initialBfDisplay)}" readonly />
                <div id="rev_bf_hint" class="bcr-field-hint">Otomatis sesuai master Cara Bayar.</div>
              </div>
              <div class="field">
                <label class="field-label" for="rev_komisi_est">Estimasi Total Komisi (SOP)</label>
                <input id="rev_komisi_est" class="input" type="text" value="-" readonly />
                <div id="rev_komisi_hint" class="bcr-field-hint">Otomatis sesuai SOP Komisi.</div>
              </div>
              <div class="field">
                <label class="field-label" for="rev_periode_label">Periode</label>
                <select id="rev_periode_label" class="select">
                  ${buildPeriodeOptions(s.periode_label || '')}
                </select>
              </div>
              <div class="field span-2">
                <label class="field-label" for="rev_due_date_note">Jatuh Tempo</label>
                <input id="rev_due_date_note" class="input" type="date" value="${esc(dueDateToIso(s.due_date_note || ''))}" onchange="BCR.syncRevDueDateHint()" />
                <div id="rev_due_date_hint" class="bcr-field-hint">${s.due_date_note ? `Format tersimpan: ${esc(s.due_date_note)}` : 'Pilih tanggal jatuh tempo bulanan.'}</div>
              </div>
            </div>
            <div class="form-actions" style="margin-top:10px">
              <button type="button" class="btn btn--ghost btn--sm" onclick="BCR.toggleRevisiForm(false)">Batal</button>
              <button type="button" class="btn btn--primary btn--sm" onclick="BCR.submitDecision(${s.id}, 'revisi')">Simpan Revisi</button>
            </div>
          </div>`
        : '';

      const decisionHtml = s.can_decide
        ? `
          <div class="bcr-decision">
            <strong>Keputusan Tahap ${esc(s.current_stage)}: ${esc(s.stage_label)}</strong>
            <div class="field">
              <label class="field-label" for="dec_note">Catatan (wajib jika menolak atau revisi)</label>
              <textarea id="dec_note" class="textarea" placeholder="Tulis catatan..."></textarea>
            </div>
            <div class="form-actions" style="margin-top:0;flex-wrap:wrap;gap:8px">
              <button type="button" class="btn btn--primary" onclick="BCR.submitDecision(${s.id}, 'approve')">Setujui</button>
              ${s.can_revisi ? `<button type="button" class="btn btn--ghost" onclick="BCR.toggleRevisiForm(true)">Revisi</button>` : ''}
              <button type="button" class="btn btn--danger" onclick="BCR.submitDecision(${s.id}, 'reject')">Tolak</button>
            </div>
            ${revisiFieldsHtml}
          </div>`
        : '';

      const lastRevisi = [...logs].reverse().find((l) => String(l.decision || '').toLowerCase() === 'revisi');
      const lastExpired = [...logs].reverse().find((l) => String(l.decision || '').toLowerCase() === 'expired');
      const isExpRev = Boolean(s.is_expired_revisi);
      const returnBannerBody = isExpRev && lastExpired
        ? `<strong>Otomatis Kembali (Batas Waktu 3 Hari di Tahap ${esc(lastExpired.stage_label)}):</strong>\n${esc(lastExpired.note || 'Unit kembali Tersedia dan pengajuan perlu diajukan ulang.')}`
        : lastRevisi
          ? `<strong>Catatan Revisi Direksi (${esc(lastRevisi.actor_name)}):</strong>\n${esc(lastRevisi.note || '-')}`
          : '';
      const revisiBannerHtml = (s.status === 'Revisi' && returnBannerBody && !s.can_resubmit)
        ? `<div class="alert warning bcr-alert-compact"><div class="body">${returnBannerBody}</div></div>`
        : '';
      const resubmitHtml = s.can_resubmit
        ? `
          <div class="bcr-decision">
            <strong>${isExpRev ? 'Pengajuan Ulang (Melewati Batas 3 Hari)' : 'Perlu Revisi &amp; Kirim Ulang oleh Sales'}</strong>
            ${returnBannerBody ? `<div class="alert warning bcr-alert-compact"><div class="body">${returnBannerBody}</div></div>` : ''}
            <div id="resubmit-trigger-wrap" class="form-actions" style="margin-top:4px;justify-content:flex-start">
              <button type="button" class="btn btn--primary" onclick="BCR.toggleResubmitForm(true)">${isExpRev ? 'Ajukan Ulang Sekarang' : 'Edit &amp; Kirim Ulang'}</button>
            </div>
            <form id="resubmit-sub-form" style="display:none;margin-top:10px" onsubmit="BCR.submitResubmit(event, ${s.id})">
              <div class="form-grid">
                <div class="field">
                  <label class="field-label" for="rs_buyer_name">Nama Pembeli</label>
                  <input id="rs_buyer_name" name="buyer_name" class="input" value="${esc(s.buyer_name || '')}" required />
                </div>
                <div class="field">
                  <label class="field-label" for="rs_buyer_phone">No. HP / WhatsApp</label>
                  <input id="rs_buyer_phone" name="buyer_phone" class="input" value="${esc(s.buyer_phone || '')}" required />
                </div>
                <div class="field">
                  <label class="field-label" for="rs_payment_method">Cara Bayar (Pricelist)</label>
                  <select id="rs_payment_method" name="payment_method" class="select" data-orig-pm="${esc(s.payment_method || '')}" data-orig-bf="${esc(subBfAttr)}" required onchange="BCR.syncResubmitPrice(${Number(s.unit_id || 0)})">
                    ${buildUnitPaymentOptions(subUnit, s.payment_method || '')}
                  </select>
                </div>
                <div class="field">
                  <label class="field-label" for="rs_periode_label">Periode</label>
                  <select id="rs_periode_label" name="periode_label" class="select" required>
                    ${buildPeriodeOptions(s.periode_label || '')}
                  </select>
                </div>
                <div class="field">
                  <label class="field-label" for="rs_due_date_note">Jatuh Tempo</label>
                  <input id="rs_due_date_note" name="due_date_note" class="input" type="date" value="${esc(dueDateToIso(s.due_date_note || ''))}" required />
                </div>
                <div class="field">
                  <label class="field-label" for="rs_price">Nilai Jual (Rp)</label>
                  <input id="rs_price" name="price" class="input" type="number" min="0" value="${Number(s.price || 0)}" readonly required />
                  <div id="rs_price_hint" class="bcr-field-hint">Otomatis sesuai pricelist unit.</div>
                </div>
                <div class="field">
                  <label class="field-label" for="rs_booking_fee">Booking Fee (Rp)</label>
                  <input id="rs_booking_fee" class="input" type="text" value="-" readonly />
                  <div id="rs_bf_hint" class="bcr-field-hint">Otomatis sesuai Cara Bayar (hanya dapat diubah oleh Admin).</div>
                </div>
                <div class="field">
                  <label class="field-label" for="rs_komisi_est">Estimasi Komisi Sales (SOP)</label>
                  <input id="rs_komisi_est" class="input" type="text" value="-" readonly />
                  <div id="rs_komisi_hint" class="bcr-field-hint">Otomatis sesuai SOP Komisi Sales.</div>
                </div>
                <div class="field span-2">
                  <label class="field-label" for="rs_sales_note">Catatan Sales (${isExpRev ? 'opsional' : 'tanggapan revisi'})</label>
                  <textarea id="rs_sales_note" name="sales_note" class="textarea" placeholder="Jelaskan perbaikan atau alasan pengajuan ulang..."></textarea>
                </div>
              </div>
              <div class="form-actions" style="margin-top:10px">
                <button type="button" class="btn btn--ghost" onclick="BCR.toggleResubmitForm(false)">Batal</button>
                <button type="submit" class="btn btn--primary">Kirim Ulang ke SM</button>
              </div>
            </form>
          </div>`
        : '';

      const slaInfo = s.approval_deadline_at
        ? ` &middot; ${esc(formatSlaHint(s.approval_deadline_at))} (batas ${esc(fmtDate(s.approval_deadline_at))})`
        : '';
      const pendingInfoHtml = (s.status === 'Pending' || s.status === 'Revisi') && s.stage_label
        ? `<div style="font-size:12.5px;color:var(--t-muted);margin-top:6px">${s.status === 'Revisi' ? (isExpRev ? 'Status: Kembali ke Sales' + (s.expired_stage_label ? ' (berhenti di ' + esc(s.expired_stage_label) + ')' : '') : 'Dikembalikan ke:') : 'Tahap aktif:'} ${s.status === 'Revisi' && isExpRev ? '' : `<strong style="color:var(--t-base)">${esc(s.stage_label)}</strong>`}${slaInfo}</div>`
        : '';

      openModal(
        `Detail ${s.submission_code}`,
        `
        <div class="bcr-info-grid">
          <div class="bcr-info-item"><span>Unit</span><b>${esc(s.unit_code)}</b></div>
          <div class="bcr-info-item"><span>Status</span><div>${statusBadge(s.status, s.stage_short, isExpRev)}</div></div>
          <div class="bcr-info-item"><span>Pembeli</span><b>${esc(s.buyer_name)}</b></div>
          <div class="bcr-info-item"><span>No. HP</span><b>${esc(s.buyer_phone)}</b></div>
          <div class="bcr-info-item"><span>Sales</span><b>${esc(s.sales_name)}</b></div>
          <div class="bcr-info-item"><span>Cara Bayar</span><b>${esc(s.payment_method)}</b></div>
          <div class="bcr-info-item"><span>Periode</span><b>${esc(s.periode_label || '-')}</b></div>
          <div class="bcr-info-item"><span>Jatuh Tempo</span><b>${esc(s.due_date_note || '-')}</b></div>
          <div class="bcr-info-item"><span>Nilai Jual</span><b>${esc(rp(s.price))}</b></div>
          <div class="bcr-info-item">
            <span>Booking Fee</span>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
              <b>${esc(rp(s.booking_fee || 0))}</b>
              ${cfg.user.isAdmin ? `<button type="button" class="btn btn--ghost btn--sm" onclick="BCR.openEditSubmissionBookingFee(${s.id}, '${esc(s.submission_code)}', ${Number(s.booking_fee || 0)})">Ubah</button>` : ''}
            </div>
          </div>
        </div>
        <div>
          <div style="font-weight:600;font-size:13px;margin-bottom:6px">Progres</div>
          ${renderMiniSteps(s)}
          ${pendingInfoHtml}
        </div>
        ${revisiBannerHtml}
        ${decisionHtml}
        ${resubmitHtml}
        <div>
          <div style="font-weight:600;font-size:13px;margin-bottom:6px">Riwayat Catatan</div>
          <div class="bcr-timeline">${timelineHtml}</div>
        </div>`,
        `<button type="button" class="btn btn--ghost" onclick="BCR.printSubmission(${s.id})">Cetak Bukti</button>`
      );
      if (s.can_revisi) {
        syncRevisiPrice(s.unit_id);
      }
      if (s.can_resubmit) {
        syncResubmitPrice(s.unit_id);
      }
    } catch (e) {
      toast(e.message, true);
    }
  }

  async function syncRevisiPrice(unitId) {
    const pmSel = document.getElementById('rev_payment_method');
    const priceInput = document.getElementById('rev_price');
    const hintEl = document.getElementById('rev_price_hint');
    const bfEl = document.getElementById('rev_booking_fee');
    const bfHint = document.getElementById('rev_bf_hint');
    const komEl = document.getElementById('rev_komisi_est');
    const komHint = document.getElementById('rev_komisi_hint');
    if (!pmSel || !priceInput) return;

    const unit = (state.units || []).find((u) => Number(u.id) === Number(unitId));
    const pm = pmSel.value || '';
    priceInput.readOnly = true;
    if (!pm) {
      priceInput.value = '';
      if (hintEl) hintEl.textContent = 'Pilih skema pembayaran yang tersedia pada unit ini.';
      if (bfEl) bfEl.value = '-';
      if (bfHint) bfHint.textContent = 'Otomatis sesuai master Cara Bayar.';
      if (komEl) komEl.value = '-';
      if (komHint) komHint.textContent = 'Otomatis sesuai SOP Komisi.';
      return;
    }
    const priceMap = unit && unit.prices && typeof unit.prices === 'object' ? unit.prices : {};
    const exactPrice = Number(priceMap[pm] || 0) > 0 ? Number(priceMap[pm]) : Number(unit?.base_price || 0);
    const origPm = String(pmSel.dataset.origPm || '').trim();
    const hasOrigBf = pmSel.dataset.origBf !== undefined && pmSel.dataset.origBf !== '';
    const masterBf = getSchemeBookingFee(pm);
    const isSamePm = pm === origPm;
    const bf = isSamePm && hasOrigBf ? Number(pmSel.dataset.origBf) : masterBf;

    priceInput.value = exactPrice;
    if (hintEl) hintEl.textContent = `Otomatis sesuai pricelist ${pm}: ${rp(exactPrice)}`;
    if (bfEl) bfEl.value = rp(bf);
    if (bfHint) {
      bfHint.textContent = isSamePm && hasOrigBf && bf !== masterBf
        ? 'Sesuai Booking Fee aktual pengajuan (diatur oleh Admin).'
        : formatSchemeHint(pm, false);
    }
    const preview = calcCommissionPreview(exactPrice, null);
    if (komEl) komEl.value = exactPrice > 0 ? rp(preview.total) : '-';
    if (komHint) komHint.textContent = exactPrice > 0 ? preview.label : 'Otomatis sesuai SOP Komisi.';
  }

  async function syncResubmitPrice(unitId) {
    const pmSel = document.getElementById('rs_payment_method');
    const priceInput = document.getElementById('rs_price');
    const hintEl = document.getElementById('rs_price_hint');
    const bfEl = document.getElementById('rs_booking_fee');
    const bfHint = document.getElementById('rs_bf_hint');
    const komEl = document.getElementById('rs_komisi_est');
    const komHint = document.getElementById('rs_komisi_hint');
    if (!pmSel || !priceInput) return;
    if (!state.units || state.units.length === 0) {
      try {
        const data = await api('/api/units');
        state.units = data.units || [];
      } catch (e) {
        return;
      }
    }
    const unit = state.units.find((u) => Number(u.id) === Number(unitId));
    const pm = pmSel.value || '';
    priceInput.readOnly = true;
    if (!pm) {
      priceInput.value = '';
      if (hintEl) hintEl.textContent = 'Pilih skema pembayaran terlebih dahulu untuk menampilkan harga.';
      if (bfEl) bfEl.value = '-';
      if (bfHint) bfHint.textContent = 'Otomatis sesuai Cara Bayar (hanya dapat diubah oleh Admin).';
      if (komEl) komEl.value = '-';
      if (komHint) komHint.textContent = 'Otomatis sesuai SOP Komisi Sales.';
      return;
    }
    const priceMap = unit && unit.prices && typeof unit.prices === 'object' ? unit.prices : {};
    const exactPrice = Number(priceMap[pm] || 0) > 0 ? Number(priceMap[pm]) : Number(unit?.base_price || 0);
    const origPm = String(pmSel.dataset.origPm || '').trim();
    const hasOrigBf = pmSel.dataset.origBf !== undefined && pmSel.dataset.origBf !== '';
    const masterBf = getSchemeBookingFee(pm);
    const isSamePm = pm === origPm;
    const bf = isSamePm && hasOrigBf ? Number(pmSel.dataset.origBf) : masterBf;

    priceInput.value = exactPrice;
    if (hintEl) hintEl.textContent = `Otomatis sesuai pricelist ${pm}: ${rp(exactPrice)}`;
    if (bfEl) bfEl.value = rp(bf);
    if (bfHint) {
      bfHint.textContent = isSamePm && hasOrigBf && bf !== masterBf
        ? 'Sesuai Booking Fee pengajuan saat ini (hanya dapat diubah oleh Admin).'
        : formatSchemeHint(pm, true);
    }
    const preview = calcCommissionPreview(exactPrice, 'Sales');
    if (komEl) komEl.value = exactPrice > 0 ? rp(preview.total) : '-';
    if (komHint) komHint.textContent = exactPrice > 0 ? preview.label : 'Otomatis sesuai SOP Komisi Sales.';
  }

  async function submitResubmit(e, id) {
    e.preventDefault();
    const f = e.target;
    try {
      const data = await api(`/api/submissions/${id}/resubmit`, {
        method: 'POST',
        body: JSON.stringify({
          buyer_name: f.buyer_name.value.trim(),
          buyer_phone: f.buyer_phone.value.trim(),
          payment_method: f.payment_method.value,
          periode_label: f.periode_label.value,
          due_date_note: formatDueDateNote(f.due_date_note.value),
          price: Number(f.price.value || 0),
          sales_note: f.sales_note.value.trim(),
        }),
      });
      closeModal();
      toast(data.message || 'Revisi berhasil dikirim ulang ke SM.');
      refreshCurrentPage();
    } catch (err) {
      toast(err.message, true);
    }
  }

  function toggleRevisiForm(show) {
    const wrap = document.getElementById('rev-fields-wrap');
    if (wrap) wrap.style.display = show ? 'block' : 'none';
    if (show) document.getElementById('dec_note')?.focus();
  }

  function toggleResubmitForm(show) {
    const form = document.getElementById('resubmit-sub-form');
    const trigger = document.getElementById('resubmit-trigger-wrap');
    if (form) form.style.display = show ? 'block' : 'none';
    if (trigger) trigger.style.display = show ? 'none' : 'flex';
    if (show) document.getElementById('rs_buyer_name')?.focus();
  }

  async function submitDecision(id, decision) {
    const note = (document.getElementById('dec_note')?.value || '').trim();
    if ((decision === 'reject' || decision === 'revisi') && note === '') {
      toast(decision === 'revisi' ? 'Catatan revisi wajib diisi oleh Direksi.' : 'Catatan wajib diisi saat menolak pengajuan.', true);
      document.getElementById('dec_note')?.focus();
      return;
    }
    const payload = { decision, note };
    if (decision === 'revisi') {
      const revPm = (document.getElementById('rev_payment_method')?.value || '').trim();
      if (!revPm) {
        toast('Pilih skema Cara Bayar yang valid untuk unit ini.', true);
        document.getElementById('rev_payment_method')?.focus();
        return;
      }
      payload.buyer_name = (document.getElementById('rev_buyer_name')?.value || '').trim();
      payload.buyer_phone = (document.getElementById('rev_buyer_phone')?.value || '').trim();
      payload.payment_method = revPm;
      payload.periode_label = (document.getElementById('rev_periode_label')?.value || '').trim();
      payload.due_date_note = formatDueDateNote(document.getElementById('rev_due_date_note')?.value || '');
    }
    try {
      const data = await api(`/api/submissions/${id}/decide`, {
        method: 'POST',
        body: JSON.stringify(payload),
      });
      closeModal();
      toast(data.message || 'Keputusan berhasil disimpan.');
      refreshCurrentPage();
    } catch (e) {
      toast(e.message, true);
    }
  }

  function openEditSubmissionBookingFee(id, code, currentFee) {
    openModal(
      `Ubah Booking Fee ${code}`,
      `
      <form id="sub-bf-form" onsubmit="BCR.submitEditSubmissionBookingFee(event, ${id})">
        <div class="field">
          <label class="field-label" for="edit_sub_bf">Booking Fee (Rp)<span class="bcr-req" aria-hidden="true">*</span></label>
          <input id="edit_sub_bf" name="booking_fee" class="input" type="number" min="0" value="${Number(currentFee || 0)}" required />
          <div class="bcr-field-hint">Hanya Admin yang dapat mengubah nominal Booking Fee pengajuan.</div>
        </div>
      </form>`,
      `
      <button type="button" class="btn btn--ghost" onclick="BCR.openSubmissionDetail(${id})">Batal</button>
      <button type="submit" form="sub-bf-form" class="btn btn--primary">Simpan</button>`
    );
  }

  async function submitEditSubmissionBookingFee(e, id) {
    e.preventDefault();
    const fee = Number(e.target.booking_fee.value || 0);
    try {
      const data = await api(`/api/submissions/${id}/booking-fee`, {
        method: 'POST',
        body: JSON.stringify({ booking_fee: fee }),
      });
      toast(data.message || 'Booking Fee berhasil diperbarui.');
      await openSubmissionDetail(id);
      if (cfg.activePage === 'pengajuan') loadSubmissions();
    } catch (err) {
      toast(err.message, true);
    }
  }

  // ------------------------------------------------------------------
  // MASTER STOK RUMAH
  // ------------------------------------------------------------------
  async function loadUnits() {
    try {
      const [unitData, commData, schemeData] = await Promise.all([
        api('/api/units'),
        api('/api/settings/commission').catch(() => ({ rate_pct: state.commissionRatePct ?? 1.5, rules: state.commissionRules || [] })),
        api('/api/payment-schemes').catch(() => ({ schemes: state.paymentSchemes || [] })),
      ]);
      if (commData && commData.rate_pct !== undefined) {
        state.commissionRatePct = Number(commData.rate_pct);
      }
      if (commData && Array.isArray(commData.rules)) {
        state.commissionRules = commData.rules;
      }
      if (schemeData && Array.isArray(schemeData.schemes)) {
        state.paymentSchemes = schemeData.schemes;
      }
      state.units = unitData.units || [];
      state.rekapBlok = unitData.rekap_blok || [];
      renderUnits();
      renderRekapBlok();
    } catch (e) {
      toast(e.message, true);
    }
  }

  function renderRekapBlok() {
    const tbody = document.getElementById('rekap-blok-tbody');
    const tfoot = document.getElementById('rekap-blok-tfoot');
    const badge = document.getElementById('rekap-blok-badge');
    if (!tbody || !tfoot) return;

    const list = state.rekapBlok || [];
    if (list.length === 0) {
      tbody.innerHTML = `<tr><td colspan="11" class="bcr-empty">Data rekap blok belum tersedia.</td></tr>`;
      tfoot.innerHTML = '';
      return;
    }

    let sumStd = 0;
    let sumSdt = 0;
    let sumSp = 0;
    let sumMaster = 0;
    let sumAvail = 0;
    let sumHold = 0;
    let sumOther = 0;

    tbody.innerHTML = list
      .map((b) => {
        const other = Number(b.pending_count || 0) + Number(b.sold_count || 0);
        sumStd += Number(b.std_siteplan || 0);
        sumSdt += Number(b.sdt_siteplan || 0);
        sumSp += Number(b.total_siteplan || 0);
        sumMaster += Number(b.master_count || 0);
        sumAvail += Number(b.avail_count || 0);
        sumHold += Number(b.hold_count || 0);
        sumOther += other;
        const diff = Number(b.diff || 0);
        const diffHtml = diff === 0
          ? `<span class="badge success">0</span>`
          : `<span class="badge danger">${esc(diff)}</span>`;
        return `
          <tr class="bcr-clickable-row" onclick="BCR.filterByBlock('${esc(b.block)}')" title="Klik untuk sorot Blok ${esc(b.block)}">
            <td>${esc(b.no)}</td>
            <td>${esc(b.block)}</td>
            <td><span class="bcr-mono">${esc(b.building_type)}</span></td>
            <td style="text-align:end">${esc(b.std_siteplan)}</td>
            <td style="text-align:end">${esc(b.sdt_siteplan)}</td>
            <td style="text-align:end">${esc(b.total_siteplan)}</td>
            <td style="text-align:end">${esc(b.master_count)}</td>
            <td style="text-align:end" class="bcr-txt-ok">${esc(b.avail_count)}</td>
            <td style="text-align:end" class="bcr-txt-warn">${esc(b.hold_count)}</td>
            <td style="text-align:end">${esc(other)}</td>
            <td style="text-align:end">${diffHtml}</td>
          </tr>`;
      })
      .join('');

    const totalDiff = sumSp - sumMaster;
    tfoot.innerHTML = `
      <tr class="bcr-rekap-total">
        <td colspan="3">TOTAL (${list.length} blok)</td>
        <td style="text-align:end">${sumStd}</td>
        <td style="text-align:end">${sumSdt}</td>
        <td style="text-align:end">${sumSp}</td>
        <td style="text-align:end">${sumMaster}</td>
        <td style="text-align:end">${sumAvail}</td>
        <td style="text-align:end">${sumHold}</td>
        <td style="text-align:end">${sumOther}</td>
        <td style="text-align:end">${totalDiff === 0 ? '<span class="badge success">0</span>' : esc(totalDiff)}</td>
      </tr>`;

    if (badge) {
      badge.textContent = `Siteplan: ${sumSp} unit (${sumStd} STD + ${sumSdt} SDT) · Selisih ${totalDiff}`;
    }
  }

  function filterByBlock(block) {
    const q = document.getElementById('unit-search');
    if (!q) return;
    const cur = q.value.trim().toUpperCase();
    q.value = cur === String(block).toUpperCase() ? '' : String(block);
    onUnitSearch();
    document.getElementById('mp-viewport')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  async function openBookingFeeModal() {
    try {
      const data = await api('/api/payment-schemes');
      state.paymentSchemes = data.schemes || [];
      const rowsHtml = state.paymentSchemes
        .map((s) => {
          const terms = getSchemeTermsLabel(s.name);
          const q = getSchemeQuotaInfo(s.name);
          const quotaHtml = q.quota !== null
            ? (q.isFull
              ? `<span class="badge danger">Penuh (0/${q.quota})</span>`
              : `<span class="badge info">${q.remaining}/${q.quota}</span>`)
            : '<span style="color:var(--t-muted)">-</span>';
          return `
          <tr>
            <td>${esc(s.name)}<div class="bcr-field-hint">${esc(terms || '-')}</div></td>
            <td style="text-align:center;white-space:nowrap">${quotaHtml}</td>
            <td style="text-align:end;width:190px">
              <input type="number" min="0" step="100000" class="input bcr-bf-scheme-input" data-id="${s.id}" aria-label="Booking Fee ${esc(s.name)}" value="${Number(s.booking_fee || 0)}" required />
            </td>
          </tr>`;
        })
        .join('');

      openModal(
        'Atur Booking Fee per Cara Bayar',
        `
        <form id="bf-schemes-form" onsubmit="BCR.submitBookingFees(event)">
          <div class="bcr-field-hint" style="margin-bottom:10px">Nominal Booking Fee otomatis diterapkan saat Sales memilih skema Cara Bayar. Kuota mengikuti sheet CARA BAYAR dan dihitung live dari pengajuan aktif/disetujui.</div>
          <div class="table-scroll" style="max-height:360px;overflow-y:auto">
            <table class="table">
              <thead><tr><th>Cara Bayar &amp; Ketentuan</th><th style="text-align:center">Kuota</th><th style="text-align:end">Booking Fee (Rp)</th></tr></thead>
              <tbody>${rowsHtml || '<tr><td colspan="3" class="bcr-empty">Belum ada data Cara Bayar.</td></tr>'}</tbody>
            </table>
          </div>
        </form>`,
        `
        <button type="button" class="btn btn--ghost" onclick="BCR.closeModal()">Batal</button>
        <button type="submit" form="bf-schemes-form" class="btn btn--primary">Simpan Booking Fee</button>`
      );
    } catch (e) {
      toast(e.message, true);
    }
  }

  async function submitBookingFees(e) {
    e.preventDefault();
    const schemes = [];
    e.target.querySelectorAll('.bcr-bf-scheme-input').forEach((inp) => {
      schemes.push({ id: Number(inp.dataset.id), booking_fee: Number(inp.value || 0) });
    });
    try {
      const data = await api('/api/payment-schemes/booking-fees', {
        method: 'POST',
        body: JSON.stringify({ schemes }),
      });
      if (Array.isArray(data.schemes)) state.paymentSchemes = data.schemes;
      closeModal();
      toast(data.message || 'Booking Fee Cara Bayar berhasil diperbarui.');
    } catch (err) {
      toast(err.message, true);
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
    if (st === 'Belum Dibuka') return 'is-hold';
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
    const stTip = st === 'Menunggu Approval' && u.pending_stage_short ? `${st} ${u.pending_stage_short}` : st;
    const tip = `${u.code} · Blok ${u.block} (${u.unit_type})${cfg.user.isSales ? '' : ` · ${rp(u.base_price)}`} · ${stTip}`;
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
    let hold = 0;
    let book = 0;
    let sold = 0;
    allUnits.forEach((u) => {
      const cls = unitStatusClass(u.status);
      if (cls === 'is-avail') avail++;
      else if (cls === 'is-hold') hold++;
      else if (cls === 'is-book') book++;
      else sold++;
    });

    const setTxt = (id, val) => {
      const el = document.getElementById(id);
      if (el) el.textContent = String(val);
    };
    setTxt('cnt-avail', avail);
    setTxt('cnt-hold', hold);
    setTxt('cnt-book', book);
    setTxt('cnt-sold', sold);
    setTxt('cnt-total', allUnits.length);

    // Group all units into the EXACT 14 real blocks from Master Pricelist BCR.xlsx (236 units including D1 & RUKO)
    const keys = ['A1', 'A2', 'A3', 'B1', 'B2', 'B3', 'C1', 'C2', 'C3', 'D1', 'D2', 'D3', 'D4', 'RUKO'];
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

    // Exact lot order directly from Master Pricelist BCR.xlsx + Siteplan
    const rukoRow = ['1','2','3','4'];
    const a1Row   = ['1','2','3','4','5','6','7','8'];
    const a2Col   = ['8','7','6','5','4','3','2','1'];
    const a3Col1  = ['8','7','6','5','4','3','2','1'];
    const a3Col2  = ['16','15','14','12A','12','11','10','9'];

    const b1Top   = ['1','2','3','4','5','6','7','8','9','10','11','12','13','14','15','16'];
    const b1Bot   = ['32','31','30','29','28','27','26','25','24','23','22','21','20','19','18','17'];

    const b2Top   = ['1','2','3','4','5','6','7','8','9','10','11','12','12A','14','15'];
    const b2Bot   = ['30','29','28','27','26','25','24','23','22','21','20','19','18','17','16'];

    const b3Top   = ['32','31','30','29','28','27','26','25','24','23','22','21','20','19','18','17'];
    const b3Bot   = ['1','2','3','4','5','6','7','8','9','10','11','12','13','14','15','16'];

    const c1Row   = ['12','11','10','9','8','7','6','5','4','3','2','1'];

    const c2Top   = ['10','9','8','7','6','5','4','3','2','1'];
    const c2Bot   = ['20','19','18','17','16','15','14','12A','12','11'];

    const c3Top   = ['11','10','9','8','7','6','5','4','3','2','1'];
    const c3Bot   = ['22','21','20','19','18','17','16','15','14','12A','12'];

    const d1Top   = ['1','2'];
    const d1Vert  = ['3','4','5','6','7','8','9'];

    const d2Top   = ['1','2','3','4','5','6','7','8','8A','8B'];
    const d2Bot   = ['9','10','11','12','12A','14','15','16'];

    const d3Top   = ['1','2','3','4','5','6','7','8'];
    const d3Bot   = ['9','10','11','12','12A','14','15','16','17'];

    const d4Top   = ['1','2','3','4'];
    const d4Bot   = ['5','6','7','8'];

    const rukoItems = rukoRow.map((n) => maps.RUKO.get(n)).filter(Boolean)
      .concat(extraFor('RUKO', rukoRow).map((n) => maps.RUKO.get(n)));

    const a1Items = a1Row.map((n) => maps.A1.get(n)).filter(Boolean)
      .concat(extraFor('A1', a1Row).map((n) => maps.A1.get(n)));

    const d1TopItems  = d1Top.map((n) => maps.D1.get(n)).filter(Boolean);
    const d1VertItems = d1Vert.map((n) => maps.D1.get(n)).filter(Boolean)
      .concat(extraFor('D1', [...d1Top, ...d1Vert]).map((n) => maps.D1.get(n)));

    const rukoHeadAdd = cfg.user.isAdmin
      ? `<button type="button" class="bcr-lot-add-sm" onclick="BCR.openUnitForm(null, 'RUKO')" title="Tambah unit Ruko">+</button>`
      : '';
    const a1HeadAdd = cfg.user.isAdmin
      ? `<button type="button" class="bcr-lot-add-sm" onclick="BCR.openUnitForm(null, 'A1')" title="Tambah unit di Blok A1">+</button>`
      : '';

    board.innerHTML = `
      <div class="bcr-mp-top-road">
        <span>Jl. Betet</span>
        <span>Masterplan Bumi Citra Regency &middot; Total ${allUnits.length} Unit (14 Blok)</span>
      </div>

      <div class="bcr-mp-grid">
        <!-- Upper-right wing: [Ruko (1-4) + A1 (1-8 horiz) + A2 (8->1 vert) | ROW 6.5 | A3 (8->1 & 16->9 vert)] -->
        <div class="bcr-mp-empty"></div>
        <div class="bcr-mp-empty"></div>
        <div class="bcr-mp-road-fill is-v"><span>Akses</span></div>
        <div class="bcr-mp-wing-row">
          <div class="bcr-mp-wing-left">
            <div class="bcr-mp-gate-strip">
              <div class="bcr-ruko-box">
                <div class="bcr-mp-parcel-head"><strong>Ruko (1-4)</strong>${rukoHeadAdd}</div>
                <div class="bcr-ruko-tiles">
                  ${rukoItems.map((u) => lotTileHtml(u, 'RUKO', filteredIds)).join('')}
                </div>
              </div>
              <div class="bcr-a1-wrap">
                <div class="bcr-mp-parcel-head"><strong>Blok A1 (1-8)</strong>${a1HeadAdd}</div>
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

        <!-- Lower Tail: left = SARANA 2 + D1 (1-2 horiz, 3-9 vert) + SARANA 3 | ROW 9 | right = D2 / D3 / D4 -->
        <div class="bcr-mp-empty"></div>
        <div class="bcr-c4-area">
          <div class="bcr-c4-side">
            <div class="bcr-park-chip is-s2">SARANA 2</div>
          </div>
          <div class="bcr-c4-strip">
            <div class="bcr-mp-parcel-head" style="width:100%;justify-content:flex-end;gap:6px"><strong>Blok D1</strong><span>${buckets.D1.length}</span></div>
            <div class="bcr-lot-row">${d1TopItems.map((u) => lotTileHtml(u, 'D1', filteredIds)).join('')}</div>
            <div class="bcr-lot-col" style="width:30px">${d1VertItems.map((u) => lotTileHtml(u, 'D1', filteredIds)).join('')}${renderAddTile('D1')}</div>
            <div class="bcr-park-chip is-s3">SARANA 3</div>
          </div>
        </div>
        <div class="bcr-mp-road-fill is-v"><span>ROW 9</span></div>
        <div class="bcr-mp-tail-stack">
          <div class="bcr-mp-tail-s1">${renderHorizontalByList('D2', 'Blok D2 (1-8B / 9-16)', maps.D2, d2Top, d2Bot, filteredIds, extraFor('D2', [...d2Top, ...d2Bot]))}</div>
          <div class="bcr-mp-road-h bcr-mp-tail-s1">ROW 6.5</div>
          <div class="bcr-mp-tail-s2">${renderHorizontalByList('D3', 'Blok D3 (1-8 / 9-17)', maps.D3, d3Top, d3Bot, filteredIds, extraFor('D3', [...d3Top, ...d3Bot]))}</div>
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
    const normStat = normalizeUnitStatus(u.status);
    const isAvail = normStat === 'Tersedia' && Number(u.is_open ?? 1) === 1;
    const isHold = normStat === 'Belum Dibuka' || Number(u.is_open ?? 1) === 0;

    let foot = '';
    if (cfg.user.isAdmin) {
      foot = `
        <button type="button" class="btn btn--soft-danger" onclick="BCR.closeModal();BCR.deleteUnit(${u.id})">Hapus</button>
        <span class="spacer" style="flex:1"></span>
        <button type="button" class="btn btn--primary" onclick="BCR.openUnitForm(${u.id})">Edit Unit</button>`;
    } else if (cfg.user.isSales && isAvail) {
      foot = `
        <button type="button" class="btn btn--primary" onclick="BCR.openNewSubmission(${u.id})">Ajukan Unit Ini</button>`;
    }

    const holdNotice = isHold
      ? `<div class="alert warning bcr-alert-compact"><div class="body">Unit ini <strong>belum dibuka (Tidak Tersedia)</strong> dan belum dapat diajukan.</div></div>`
      : '';

    const pendingRow = u.pending_submission_id
      ? `<div class="bcr-info-item" style="grid-column:1 / -1"><span>Pengajuan Aktif</span><b>${esc(u.pending_submission_code || '-')} (${esc(u.pending_stage_label ? 'Menunggu Approval ' + u.pending_stage_label : 'Menunggu Approval')})</b></div>`
      : '';

    const canPickPrice = Boolean(cfg.user.isSales && isAvail);
    const priceEntries = u.prices && typeof u.prices === 'object' ? Object.entries(u.prices).filter(([, v]) => Number(v) > 0) : [];
    const availableSchemeCount = priceEntries.filter(([k]) => !getSchemeQuotaInfo(k).isFull).length;
    const schemeCountLabel = availableSchemeCount === priceEntries.length
      ? `${priceEntries.length} skema tersedia`
      : `${availableSchemeCount}/${priceEntries.length} skema tersedia`;
    const pricelistHtml = priceEntries.length > 0
      ? `<div style="margin-top:4px">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px">
            <div style="font-weight:600;font-size:12.5px">Daftar Harga Pricelist${canPickPrice ? ' (klik untuk pilih skema)' : ''}</div>
            <span style="font-size:11.5px;color:var(--t-muted)">${esc(schemeCountLabel)}</span>
          </div>
          <div class="table-scroll" style="border:1px solid var(--border);border-radius:10px">
            <table class="table" style="font-size:12px;margin:0">
              <thead>
                <tr>
                  <th>Skema Pembayaran</th>
                  <th style="text-align:center">Kuota</th>
                  <th style="text-align:end">Booking Fee</th>
                  <th style="text-align:end">Harga</th>
                  ${canPickPrice ? '<th style="text-align:end">Aksi</th>' : ''}
                </tr>
              </thead>
              <tbody>${priceEntries.map(([k, v]) => {
                const terms = getSchemeTermsLabel(k);
                const q = getSchemeQuotaInfo(k);
                const quotaHtml = q.quota !== null
                  ? (q.isFull
                    ? `<span class="badge danger">Penuh (0/${q.quota})</span>`
                    : `<span class="badge info">${q.remaining}/${q.quota}</span>`)
                  : '<span style="color:var(--t-muted)">-</span>';
                const rowPickable = canPickPrice && !q.isFull;
                return `
                <tr${rowPickable ? ` class="bcr-clickable-row" data-unit-id="${u.id}" data-pm="${esc(k)}" onclick="BCR.openNewSubmission(Number(this.dataset.unitId), this.dataset.pm)"` : ''}>
                  <td>${esc(k)}${terms ? `<div class="bcr-field-hint" style="margin-top:2px">${esc(terms)}</div>` : ''}</td>
                  <td style="text-align:center;white-space:nowrap">${quotaHtml}</td>
                  <td style="text-align:end;color:var(--t-muted);white-space:nowrap">${esc(rp(getSchemeBookingFee(k)))}</td>
                  <td style="text-align:end;font-variant-numeric:tabular-nums;white-space:nowrap">${esc(rp(v))}</td>
                  ${canPickPrice ? `<td style="text-align:end;white-space:nowrap">${q.isFull ? '<button type="button" class="btn btn--ghost btn--sm" disabled>Penuh</button>' : `<button type="button" class="btn btn--primary btn--sm" data-unit-id="${u.id}" data-pm="${esc(k)}" onclick="event.stopPropagation();BCR.openNewSubmission(Number(this.dataset.unitId), this.dataset.pm)">Pilih</button>`}</td>` : ''}
                </tr>`;
              }).join('')}</tbody>
            </table>
          </div>
        </div>`
      : '';

    openModal(
      `Unit ${u.code}`,
      `
      <div class="bcr-info-grid">
        <div class="bcr-info-item"><span>Kode Unit</span><b>${esc(u.code)}</b></div>
        <div class="bcr-info-item"><span>Status</span><div>${unitBadge(u.status, u.pending_stage_short)}</div></div>
        <div class="bcr-info-item"><span>Blok</span><b>${esc(u.block)}</b></div>
        <div class="bcr-info-item"><span>Kategori</span><b>${esc(u.category || '-')}</b></div>
        <div class="bcr-info-item"><span>Tipe (LB/LT)</span><b>${esc(u.unit_type)} (${esc(u.building_area)} / ${esc(u.land_area)} m&sup2;)</b></div>
        ${cfg.user.isSales ? '' : `<div class="bcr-info-item"><span>Harga Dasar</span><b>${esc(rp(u.base_price))}</b></div>`}
        ${pendingRow}
        <div class="bcr-info-item" style="grid-column:1 / -1"><span>Catatan</span><b>${esc(u.notes || '-')}</b></div>
      </div>
      ${holdNotice}
      ${pricelistHtml}`,
      foot
    );
  }

  function renderUnits() {
    const q = (document.getElementById('unit-search')?.value || '').trim().toLowerCase();
    const list = state.units.filter((u) => {
      if (state.unitFilter !== 'all' && normalizeUnitStatus(u.status) !== state.unitFilter) return false;
      if (q) {
        const hay = `${u.code} ${u.block} ${u.unit_type} ${u.category || ''} ${u.notes || ''}`.toLowerCase();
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
                <button type="button" class="btn btn--soft-danger btn--sm" onclick="BCR.deleteUnit(${u.id})">Hapus</button>
              </div>
            </td>`;
        } else if (cfg.user.isSales) {
          actions = `
            <td style="text-align:end">
              ${
                String(u.status).toLowerCase() === 'tersedia'
                  ? `<button type="button" class="btn btn--primary btn--sm" onclick="BCR.openNewSubmission(${u.id})">Ajukan</button>`
                  : `<span style="color:var(--t-muted)">-</span>`
              }
            </td>`;
        }
        return `
          <tr>
            <td class="cell-name">${esc(u.code)}</td>
            <td>Blok ${esc(u.block)}${u.category ? `<div style="font-size:12px;color:var(--t-muted)">${esc(u.category)}</div>` : ''}</td>
            <td>${esc(u.unit_type)}<div style="font-size:12px;color:var(--t-muted)">LB ${esc(u.building_area)} / LT ${esc(u.land_area)} m&sup2;</div></td>
            <td class="cell-price">${esc(rp(u.base_price))}</td>
            <td>${unitBadge(u.status, u.pending_stage_short)}</td>
            <td>${esc(u.notes || '-')}</td>
            ${actions}
          </tr>`;
      })
      .join('');
  }

  function openUnitForm(id = null, defaultBlock = 'A1') {
    const u = id ? state.units.find((x) => Number(x.id) === Number(id)) : null;
    const blockVal = u?.block || defaultBlock || 'A1';
    const priceMap = u && u.prices && typeof u.prices === 'object' ? u.prices : {};
    const priceInputsHtml = PAYMENT_METHODS.map((pm, idx) => `
      <div class="field">
        <label class="field-label" for="u_pm_${idx}">${esc(pm)} (Rp)</label>
        <input id="u_pm_${idx}" name="pm_price_${idx}" data-pm="${esc(pm)}" class="input bcr-unit-pm-input" type="number" min="0" value="${Number(priceMap[pm] || 0) > 0 ? Number(priceMap[pm]) : ''}" placeholder="Kosong = belum diatur" />
      </div>`).join('');

    openModal(
      u ? `Edit Unit ${u.code}` : `Tambah Unit (Blok ${blockVal})`,
      `
      <form id="unit-form" onsubmit="BCR.submitUnitForm(event, ${u ? u.id : 'null'})">
        <div class="bcr-req-note">* Wajib diisi</div>
        <div class="form-grid">
          <div class="field">
            <label class="field-label" for="u_code">Kode Unit<span class="bcr-req" aria-hidden="true">*</span></label>
            <input id="u_code" name="code" class="input" value="${esc(u?.code || '')}" placeholder="Contoh: ${esc(blockVal)}-07" required />
          </div>
          <div class="field">
            <label class="field-label" for="u_block">Blok pada Denah<span class="bcr-req" aria-hidden="true">*</span></label>
            <select id="u_block" name="block" class="select" required>
              ${['D1','D2','D3','D4','C1','C2','C3','B1','B2','B3','A1','A2','A3','RUKO']
                .map((b) => `<option value="${b}" ${blockVal === b ? 'selected' : ''}>${b === 'RUKO' ? 'Ruko' : 'Blok ' + b}</option>`)
                .join('')}
            </select>
          </div>
          <div class="field">
            <label class="field-label" for="u_type">Tipe (LB/LT)<span class="bcr-req" aria-hidden="true">*</span></label>
            <input id="u_type" name="unit_type" class="input" value="${esc(u?.unit_type || '45/90')}" required />
          </div>
          <div class="field">
            <label class="field-label" for="u_category">Kategori</label>
            <input id="u_category" name="category" class="input" value="${esc(u?.category || '')}" placeholder="STD / SDT / SDT+" />
          </div>
          <div class="field">
            <label class="field-label" for="u_lb">Luas Bangunan (m&sup2;)<span class="bcr-req" aria-hidden="true">*</span></label>
            <input id="u_lb" name="building_area" class="input" type="number" min="1" value="${esc(u?.building_area || 45)}" required />
          </div>
          <div class="field">
            <label class="field-label" for="u_lt">Luas Tanah (m&sup2;)<span class="bcr-req" aria-hidden="true">*</span></label>
            <input id="u_lt" name="land_area" class="input" type="number" min="1" value="${esc(u?.land_area || 90)}" required />
          </div>
          <div class="field">
            <label class="field-label" for="u_price">Harga Dasar (Rp)<span class="bcr-req" aria-hidden="true">*</span></label>
            <input id="u_price" name="base_price" class="input" type="number" min="0" value="${u?.base_price ? esc(u.base_price) : ''}" placeholder="Masukkan harga dasar" required />
          </div>
          <div class="field">
            <label class="field-label" for="u_status">Status<span class="bcr-req" aria-hidden="true">*</span></label>
            <select id="u_status" name="status" class="select" required>
              <option value="Tersedia" ${(u?.status || 'Tersedia') === 'Tersedia' ? 'selected' : ''}>Tersedia</option>
              <option value="Belum Dibuka" ${u?.status === 'Belum Dibuka' ? 'selected' : ''}>Belum Dibuka</option>
              <option value="Menunggu Approval" ${u?.status === 'Menunggu Approval' ? 'selected' : ''}>Menunggu Approval</option>
              <option value="Terjual" ${u?.status === 'Terjual' ? 'selected' : ''}>Terjual</option>
            </select>
          </div>
          <div class="field span-2">
            <label class="field-label" for="u_notes">Catatan</label>
            <input id="u_notes" name="notes" class="input" value="${esc(u?.notes || '')}" placeholder="Keterangan tambahan" />
          </div>
          <div class="field span-2">
            <div class="bcr-revisi-box">
              <div class="bcr-revisi-title">Harga Pricelist per Skema Pembayaran</div>
              <div class="bcr-field-hint" style="margin:-6px 0 10px"><span class="bcr-req" style="margin-left:0;margin-right:3px" aria-hidden="true">*</span>Kosongkan kolom skema jika unit ini tidak menggunakan skema pembayaran tersebut.</div>
              <div class="form-grid">
                ${priceInputsHtml}
              </div>
            </div>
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
    const prices = {};
    f.querySelectorAll('.bcr-unit-pm-input').forEach((inp) => {
      const pm = inp.dataset.pm;
      const val = Number(inp.value || 0);
      if (pm && val > 0) prices[pm] = val;
    });
    try {
      const data = await api(id ? `/api/units/${id}` : '/api/units', {
        method: id ? 'PUT' : 'POST',
        body: JSON.stringify({
          code: f.code.value.trim(),
          block: f.block.value.trim(),
          unit_type: f.unit_type.value.trim(),
          category: f.category.value.trim(),
          building_area: Number(f.building_area.value || 45),
          land_area: Number(f.land_area.value || 90),
          base_price: Number(f.base_price.value || 0),
          status: f.status.value,
          notes: f.notes.value.trim(),
          prices,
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
    const unit = state.units.find((x) => Number(x.id) === Number(id));
    const label = code || unit?.code || `#${id}`;
    if (!confirm(`Hapus unit ${label}?`)) return;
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
    const isFiltered = q !== '' || state.userFilter !== 'all';
    toggleResetBtn('user-reset-btn', isFiltered);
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
      tbody.innerHTML = `<tr><td colspan="5" class="bcr-empty">${isFiltered ? 'Tidak ada user yang cocok dengan pencarian atau filter role. Klik Reset untuk melihat semua user.' : 'Belum ada data user.'}</td></tr>`;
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
                    : `<button type="button" class="btn btn--soft-danger btn--sm" onclick="BCR.deleteUser(${u.id})">Hapus</button>`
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
        <div class="bcr-req-note">* Wajib diisi</div>
        <div class="form-grid">
          <div class="field span-2">
            <label class="field-label" for="usr_name">Nama Lengkap<span class="bcr-req" aria-hidden="true">*</span></label>
            <input id="usr_name" name="name" class="input" value="${esc(u?.name || '')}" placeholder="Nama lengkap" required />
          </div>
          <div class="field">
            <label class="field-label" for="usr_username">Username<span class="bcr-req" aria-hidden="true">*</span></label>
            <input id="usr_username" name="username" class="input" value="${esc(u?.username || '')}" placeholder="huruf kecil tanpa spasi" autocapitalize="none" required />
          </div>
          <div class="field">
            <label class="field-label" for="usr_role">Role<span class="bcr-req" aria-hidden="true">*</span></label>
            <select id="usr_role" name="role" class="select" ${isSelf ? 'disabled' : ''}>
              <option value="Sales" ${u?.role === 'Sales' ? 'selected' : ''}>Sales</option>
              <option value="Admin" ${u?.role === 'Admin' ? 'selected' : ''}>Admin</option>
              <option value="SM" ${u?.role === 'SM' ? 'selected' : ''}>Sales Manager (SM)</option>
              <option value="GM" ${u?.role === 'GM' ? 'selected' : ''}>General Manager (GM)</option>
              <option value="DM" ${u?.role === 'DM' ? 'selected' : ''}>Direktur Marketing (DM)</option>
              <option value="COO" ${u?.role === 'COO' ? 'selected' : ''}>Chief Operating Officer (COO)</option>
              <option value="Direksi" ${u?.role === 'Direksi' ? 'selected' : ''}>Direksi</option>
              <option value="Finance" ${u?.role === 'Finance' ? 'selected' : ''}>Finance</option>
            </select>
          </div>
          <div class="field">
            <label class="field-label" for="usr_password">${u ? 'Password Baru (opsional)' : 'Password<span class="bcr-req" aria-hidden="true">*</span>'}</label>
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
    const user = state.users.find((x) => Number(x.id) === Number(id));
    const label = username || user?.username || `#${id}`;
    if (!confirm(`Hapus user @${label}?`)) return;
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
      msgBox.setAttribute('role', 'status');
      msgBox.innerHTML = `<span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg></span><div class="body">${esc(data.message || 'Password berhasil diperbarui.')}</div>`;
      msgBox.style.display = 'flex';
      toast('Password berhasil diperbarui.');
    } catch (err) {
      msgBox.className = 'alert danger';
      msgBox.setAttribute('role', 'alert');
      msgBox.innerHTML = `<span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 8v5M12 16h.01"/></svg></span><div class="body">${esc(err.message)}</div>`;
      msgBox.style.display = 'flex';
    } finally {
      btn.disabled = false;
    }
  }

  async function printSubmission(id) {
    try {
      const data = await api(`/api/submissions/${id}`);
      const s = data.submission;
      const logs = s.approvals || [];
      const rows =
        logs.length === 0
          ? `<tr><td colspan="6" style="text-align:center;color:#647871">Belum ada riwayat keputusan.</td></tr>`
          : logs
              .map((l, idx) => {
                const decKey = String(l.decision || '').toLowerCase();
                const dec = decKey === 'submitted'
                  ? 'Diajukan'
                  : decKey === 'approved'
                    ? 'Disetujui'
                    : decKey === 'revisi'
                      ? 'Revisi'
                      : decKey === 'expired'
                        ? 'Kadaluarsa (3 Hari)'
                        : 'Ditolak';
                const decCls = decKey === 'rejected' ? 'dec-rej' : decKey === 'approved' ? 'dec-ok' : (decKey === 'revisi' || decKey === 'expired') ? 'dec-rev' : 'dec-sub';
                return `<tr>
                  <td style="text-align:center">${idx + 1}</td>
                  <td>${esc(l.stage_label)}</td>
                  <td>${esc(l.actor_name)}<div style="font-size:10.5px;color:#647871">${esc(l.actor_role)}</div></td>
                  <td><span class="pill ${decCls}">${esc(dec)}</span></td>
                  <td style="white-space:pre-wrap">${esc(l.note || '-')}</td>
                  <td style="white-space:nowrap">${esc(fmtDate(l.decided_at))}</td>
                </tr>`;
              })
              .join('');

      const stKey = String(s.status || '').toLowerCase();
      const stLabel = stKey === 'approved' ? 'DISETUJUI FINAL' : stKey === 'rejected' ? 'DITOLAK' : stKey === 'revisi' ? (s.is_expired_revisi ? 'KADALUARSA (3 HARI)' : 'REVISI (DIREKSI)') : `MENUNGGU APPROVAL ${String(s.stage_short || s.stage_label || '').toUpperCase()}`;
      const stCls = stKey === 'approved' ? 'st-ok' : stKey === 'rejected' ? 'st-rej' : 'st-proc';
      const logoUrl = `${cfg.baseUrl || window.location.origin}/img/logo-bcr.png`;
      const printedAt = fmtDate(new Date().toISOString());

      const sigMap = {};
      logs.forEach((l) => {
        const r = String(l.actor_role || '').toUpperCase();
        if (l.decision === 'Submitted') sigMap.SALES = l.actor_name;
        else if (r === 'SM') sigMap.SM = l.actor_name;
        else if (r === 'GM') sigMap.GM = l.actor_name;
        else if (r === 'DM') sigMap.DM = l.actor_name;
        else if (r === 'COO') sigMap.COO = l.actor_name;
        else if (r === 'DIREKSI') sigMap.DIREKSI = l.actor_name;
      });
      const sigCols = [
        ['Sales', sigMap.SALES || s.sales_name || ''],
        ['Sales Manager', sigMap.SM || ''],
        ['General Manager', sigMap.GM || ''],
        ['Direktur Marketing', sigMap.DM || ''],
        ['COO', sigMap.COO || ''],
        ['Direksi', sigMap.DIREKSI || ''],
      ]
        .map(
          ([role, name]) => `
          <div class="sig-box">
            <div class="sig-role">${esc(role)}</div>
            <div class="sig-line"></div>
            <div class="sig-name">${esc(name || '( ........................ )')}</div>
          </div>`
        )
        .join('');

      const w = window.open('', '_blank', 'width=900,height=720');
      if (!w) {
        toast('Popup diblokir browser. Izinkan popup untuk mencetak.', true);
        return;
      }
      w.document.write(`<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Bukti ${esc(s.submission_code)} - Bumi Citra Regency</title>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
        <style>
          @page { size: A4; margin: 14mm; }
          * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
          body { font-family: 'Inter', Arial, sans-serif; color: #11241f; background: #f5f7f6; margin: 0; padding: 20px; }
          .sheet { max-width: 790px; margin: 0 auto; background: #ffffff; border: 1px solid #d7e1dd; border-radius: 10px; padding: 28px 32px; }
          .letterhead { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding-bottom: 16px; border-bottom: 3px solid #113b31; margin-bottom: 20px; }
          .lh-left { display: flex; align-items: center; gap: 14px; }
          .lh-logo { width: 64px; height: 64px; object-fit: contain; }
          .lh-brand h1 { margin: 0; font-size: 20px; font-weight: 800; letter-spacing: 0.04em; color: #113b31; text-transform: uppercase; }
          .lh-brand p { margin: 3px 0 0; font-size: 12px; color: #4b6059; font-weight: 500; }
          .lh-right { text-align: right; }
          .doc-code { font-size: 13px; font-weight: 700; color: #113b31; margin-bottom: 6px; }
          .st-pill { display: inline-block; padding: 4px 10px; border-radius: 6px; font-size: 10.5px; font-weight: 700; letter-spacing: 0.03em; }
          .st-ok { background: #e6f2ee; color: #113b31; border: 1px solid #b5d6ca; }
          .st-proc { background: #f8f1e4; color: #7a5216; border: 1px solid #e5d2af; }
          .st-rej { background: #fbecec; color: #8f2323; border: 1px solid #eac0c0; }
          .section-title { font-size: 12px; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: #113b31; margin: 18px 0 8px; }
          .info-table { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
          .info-table td { border: 1px solid #dce5e1; padding: 8px 12px; font-size: 12.5px; vertical-align: top; width: 25%; }
          .info-table td.lbl { background: #f4f7f6; color: #4b6059; font-weight: 500; width: 19%; }
          .info-table td.val { font-weight: 600; color: #11241f; width: 31%; }
          .hist-table { width: 100%; border-collapse: collapse; font-size: 11.5px; margin-bottom: 24px; }
          .hist-table th { background: #113b31; color: #ffffff; font-weight: 600; padding: 8px 10px; text-align: left; border: 1px solid #113b31; }
          .hist-table td { border: 1px solid #dce5e1; padding: 8px 10px; vertical-align: top; line-height: 1.4; }
          .hist-table tbody tr:nth-child(even) td { background: #f8fbfa; }
          .pill { display: inline-block; padding: 2px 7px; border-radius: 5px; font-size: 10.5px; font-weight: 700; }
          .dec-ok { background: #e6f2ee; color: #113b31; }
          .dec-sub { background: #edf2f0; color: #27443c; }
          .dec-rev { background: #fef9c3; color: #713f12; }
          .dec-rej { background: #fbecec; color: #8f2323; }
          .sig-grid { display: grid; grid-template-columns: repeat(6, 1fr); gap: 8px; margin-top: 26px; padding-top: 8px; page-break-inside: avoid; }
          .sig-box { text-align: center; }
          .sig-role { font-size: 10.5px; font-weight: 600; color: #4b6059; margin-bottom: 48px; }
          .sig-line { border-bottom: 1px solid #647871; margin: 0 6px 6px; }
          .sig-name { font-size: 10.5px; font-weight: 600; color: #11241f; }
          .doc-foot { margin-top: 22px; padding-top: 10px; border-top: 1px dashed #cbd7d2; display: flex; justify-content: space-between; font-size: 10.5px; color: #647871; }
          @media print {
            body { background: #ffffff; padding: 0; }
            .sheet { border: 0; border-radius: 0; padding: 0; max-width: none; }
          }
        </style>
        </head><body>
        <div class="sheet">
          <div class="letterhead">
            <div class="lh-left">
              <img src="${esc(logoUrl)}" alt="Logo Bumi Citra Regency" class="lh-logo" />
              <div class="lh-brand">
                <h1>Bumi Citra Regency</h1>
                <p>Bukti Pengajuan &amp; Persetujuan Unit Rumah</p>
              </div>
            </div>
            <div class="lh-right">
              <div class="doc-code">${esc(s.submission_code)}</div>
              <div class="st-pill ${stCls}">${esc(stLabel)}</div>
            </div>
          </div>

          <div class="section-title">Informasi Pengajuan</div>
          <table class="info-table">
            <tr>
              <td class="lbl">Blok / Unit</td><td class="val">${esc(s.unit_code)}</td>
              <td class="lbl">Tanggal Pengajuan</td><td class="val">${esc(fmtDate(s.submitted_at))}</td>
            </tr>
            <tr>
              <td class="lbl">Nama Pembeli</td><td class="val">${esc(s.buyer_name)}</td>
              <td class="lbl">No. Telepon</td><td class="val">${esc(s.buyer_phone)}</td>
            </tr>
            <tr>
              <td class="lbl">Sales Pengaju</td><td class="val">${esc(s.sales_name)}</td>
              <td class="lbl">Cara Bayar</td><td class="val">${esc(s.payment_method)}</td>
            </tr>
            <tr>
              <td class="lbl">Periode</td><td class="val">${esc(s.periode_label || '-')}</td>
              <td class="lbl">Jatuh Tempo</td><td class="val">${esc(s.due_date_note || '-')}</td>
            </tr>
            <tr>
              <td class="lbl">Nilai Jual</td><td class="val">${esc(rp(s.price))}</td>
              <td class="lbl">Booking Fee</td><td class="val">${esc(rp(s.booking_fee || 0))}</td>
            </tr>
          </table>

          <div class="section-title">Riwayat Persetujuan &amp; Catatan</div>
          <table class="hist-table">
            <thead>
              <tr>
                <th style="width:36px;text-align:center">No.</th>
                <th style="width:120px">Tahap</th>
                <th style="width:140px">Oleh</th>
                <th style="width:86px">Keputusan</th>
                <th>Catatan</th>
                <th style="width:125px">Waktu</th>
              </tr>
            </thead>
            <tbody>${rows}</tbody>
          </table>

          <div class="section-title">Pengesahan</div>
          <div class="sig-grid">${sigCols}</div>

          <div class="doc-foot">
            <span>Dokumen resmi sistem CRM Bumi Citra Regency</span>
            <span>Dicetak pada: ${esc(printedAt)}</span>
          </div>
        </div>
        <script>
          window.onload = function () {
            var img = document.querySelector('.lh-logo');
            if (img && !img.complete) {
              img.onload = img.onerror = function () { setTimeout(function () { window.print(); }, 150); };
            } else {
              setTimeout(function () { window.print(); }, 150);
            }
          };
        <\/script></body></html>`);
      w.document.close();
    } catch (e) {
      toast(e.message, true);
    }
  }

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

  const fmtPct = (v) => String(Number(v ?? 1.5)).replace('.', ',');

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

  function openCommissionModal() {
    window.location.href = `${cfg.baseUrl}/admin/komisi/sop`;
  }

  function onCommissionTypeChange(calcType) {
    const lbl = document.getElementById('cr_value_label');
    const inp = document.getElementById('cr_value');
    const isPct = calcType === 'percent';
    if (lbl) {
      lbl.innerHTML = `${isPct ? 'Persentase (%)' : 'Nominal (Rp)'}<span class="bcr-req" aria-hidden="true">*</span>`;
    }
    if (inp) {
      inp.placeholder = isPct ? 'Contoh: 1.5' : 'Contoh: 3000000';
      inp.step = isPct ? '0.01' : '1';
    }
  }

  async function loadKomisiSop() {
    const tbody = document.getElementById('komisi-sop-tbody');
    const countEl = document.getElementById('komisi-sop-count');
    if (tbody && !state.commissionRules.length) {
      tbody.innerHTML = '<tr><td colspan="4" class="bcr-empty">Memuat daftar komponen komisi...</td></tr>';
    }
    if (countEl && !state.commissionRules.length) {
      countEl.textContent = 'Memuat...';
    }
    try {
      const data = await api('/api/settings/commission');
      state.commissionRules = data.rules || [];
      if (data.rate_pct !== undefined) state.commissionRatePct = Number(data.rate_pct);
      state.komisiSopError = '';
    } catch (e) {
      state.komisiSopError = e.message || 'Gagal memuat komponen komisi.';
      toast(state.komisiSopError, true);
    }
    renderKomisiSop();
  }

  function renderKomisiSop() {
    const tbody = document.getElementById('komisi-sop-tbody');
    const countEl = document.getElementById('komisi-sop-count');
    if (!tbody) return;

    const rules = state.commissionRules || [];
    if (countEl) {
      countEl.textContent = state.komisiSopError ? 'Gagal memuat' : `${rules.length} komponen`;
    }

    if (state.komisiSopError) {
      tbody.innerHTML = `<tr><td colspan="4" class="bcr-empty bcr-txt-err">${esc(state.komisiSopError)} <button type="button" class="btn btn--ghost btn--sm" style="margin-left:8px" onclick="BCR.loadKomisiSop()">Coba lagi</button></td></tr>`;
      return;
    }

    if (rules.length === 0) {
      tbody.innerHTML = '<tr><td colspan="4" class="bcr-empty">Belum ada komponen komisi. Klik <strong>Tambah Komponen</strong> untuk menambahkan.</td></tr>';
      return;
    }

    tbody.innerHTML = rules
      .map((r) => {
        const valLabel = r.calc_type === 'percent' ? `${fmtPct(r.value)}%` : rp(r.value);
        return `
          <tr>
            <td>${esc(r.name)}</td>
            <td><span class="badge info">${esc(r.recipient_role)}</span></td>
            <td class="bcr-comm-val">${esc(valLabel)}</td>
            <td style="text-align:end">
              <div class="bcr-row-actions">
                <button type="button" class="btn btn--ghost btn--sm" onclick="BCR.openKomisiSopForm(${r.id})">Edit</button>
                <button type="button" class="btn btn--soft-danger btn--sm" onclick="BCR.deleteKomisiSopRule(${r.id}, '${esc(r.name)}')">Hapus</button>
              </div>
            </td>
          </tr>`;
      })
      .join('');
  }

  function openKomisiSopForm(id = null) {
    const rule = id ? (state.commissionRules || []).find((r) => Number(r.id) === Number(id)) : null;
    const isPct = rule?.calc_type === 'percent';
    openModal(
      rule ? `Edit Komponen: ${rule.name}` : 'Tambah Komponen Komisi Baru',
      `
      <form id="komisi-sop-form" onsubmit="BCR.submitKomisiSopRule(event, ${rule ? rule.id : 'null'})">
        <div class="bcr-req-note"><span class="bcr-req" style="margin-left:0;margin-right:3px" aria-hidden="true">*</span>Wajib diisi.</div>
        <div class="form-grid">
          <div class="field span-2">
            <label class="field-label" for="cr_name">Nama Komponen<span class="bcr-req" aria-hidden="true">*</span></label>
            <input id="cr_name" name="name" class="input" value="${esc(rule?.name || '')}" placeholder="Contoh: Reward Bulanan / Closing Fee Sales" required />
          </div>
          <div class="field">
            <label class="field-label" for="cr_role">Penerima<span class="bcr-req" aria-hidden="true">*</span></label>
            <select id="cr_role" name="recipient_role" class="select" required>
              <option value="Sales" ${(rule?.recipient_role || 'Sales') === 'Sales' ? 'selected' : ''}>Sales</option>
              <option value="SM" ${rule?.recipient_role === 'SM' ? 'selected' : ''}>Sales Manager (SM)</option>
            </select>
          </div>
          <div class="field">
            <label class="field-label" for="cr_type">Tipe Hitung<span class="bcr-req" aria-hidden="true">*</span></label>
            <select id="cr_type" name="calc_type" class="select" required onchange="BCR.onCommissionTypeChange(this.value)">
              <option value="fixed" ${(rule?.calc_type || 'fixed') === 'fixed' ? 'selected' : ''}>Nominal Tetap (Rp)</option>
              <option value="percent" ${rule?.calc_type === 'percent' ? 'selected' : ''}>Persentase Harga (%)</option>
            </select>
          </div>
          <div class="field span-2">
            <label class="field-label" for="cr_value" id="cr_value_label">${isPct ? 'Persentase (%)' : 'Nominal (Rp)'}<span class="bcr-req" aria-hidden="true">*</span></label>
            <input id="cr_value" name="value" class="input" type="number" step="${isPct ? '0.01' : '1'}" min="0" value="${rule ? Number(rule.value || 0) : ''}" placeholder="${isPct ? 'Contoh: 1.5' : 'Contoh: 3000000'}" required />
          </div>
        </div>
      </form>`,
      `
      <button type="button" class="btn btn--ghost" onclick="BCR.closeModal()">Batal</button>
      <button type="submit" form="komisi-sop-form" class="btn btn--primary" id="komisi-sop-submit-btn">${rule ? 'Simpan' : 'Tambah'}</button>`
    );
    document.getElementById('cr_name')?.focus();
  }

  async function submitKomisiSopRule(e, id = null) {
    e.preventDefault();
    const f = e.target;
    const submitBtn = document.getElementById('komisi-sop-submit-btn');
    const prevText = submitBtn ? submitBtn.textContent : '';
    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.textContent = 'Menyimpan...';
    }
    try {
      const data = await api(id ? `/api/settings/commission/rules/${id}` : '/api/settings/commission/rules', {
        method: id ? 'PUT' : 'POST',
        body: JSON.stringify({
          name: f.name.value.trim(),
          recipient_role: f.recipient_role.value,
          calc_type: f.calc_type.value,
          value: Number(f.value.value || 0),
        }),
      });
      state.commissionRules = data.rules || [];
      state.komisiSopError = '';
      closeModal();
      toast(data.message || 'Komponen komisi berhasil disimpan.');
      renderKomisiSop();
    } catch (err) {
      toast(err.message, true);
    } finally {
      if (submitBtn && submitBtn.isConnected) {
        submitBtn.disabled = false;
        submitBtn.textContent = prevText || (id ? 'Simpan' : 'Tambah');
      }
    }
  }

  async function deleteKomisiSopRule(id, name) {
    if (!confirm(`Hapus komponen komisi "${name}"?`)) return;
    try {
      const data = await api(`/api/settings/commission/rules/${id}`, { method: 'DELETE' });
      state.commissionRules = data.rules || [];
      toast(data.message || 'Komponen komisi berhasil dihapus.');
      renderKomisiSop();
    } catch (err) {
      toast(err.message, true);
    }
  }

  async function submitCommissionRule(e, id = null) {
    return submitKomisiSopRule(e, id);
  }

  async function deleteCommissionRule(id, name) {
    return deleteKomisiSopRule(id, name);
  }

  function openCustomKomisiModal(subId) {
    const r = (state.finKomisiRows || []).find((x) => Number(x.id) === Number(subId));
    if (!r) return;
    const items = r.komisi_items || [];
    const rowsHtml = items.length === 0
      ? `<tr><td colspan="4" class="bcr-empty">Belum ada rincian komisi.</td></tr>`
      : items
          .map((it, idx) => `
            <tr>
              <td>${esc(it.name)}${it.calc_type === 'percent' ? ` (${esc(fmtPct(it.value))}%)` : ''}</td>
              <td><span class="badge">${esc(it.recipient_role || 'Sales')}</span></td>
              <td style="text-align:end">${esc(rp(it.amount))}</td>
              <td style="text-align:end">
                <button type="button" class="btn btn--soft-danger btn--sm" onclick="BCR.deleteCustomKomisiItem(${r.id}, ${idx})">Hapus</button>
              </td>
            </tr>`)
          .join('');

    openModal(
      `Atur Item & Reward Komisi: ${r.submission_code}`,
      `
      <div class="bcr-info-grid" style="margin-bottom:12px">
        <div class="bcr-info-item"><span>Sales</span><b>${esc(r.sales_name)}</b></div>
        <div class="bcr-info-item"><span>Unit</span><b>${esc(r.unit_code)}</b></div>
        <div class="bcr-info-item"><span>Nilai Jual</span><b>${esc(rp(r.price))}</b></div>
        <div class="bcr-info-item"><span>Total Komisi</span><b class="bcr-txt-ok">${esc(rp(r.komisi))}</b></div>
      </div>
      <div class="bcr-sched-head">
        <span class="bcr-sched-title">Daftar Item &amp; Reward (${items.length})</span>
        <button type="button" class="btn btn--primary btn--sm" id="ck-add-btn" onclick="BCR.toggleCustomKomisiForm(true)">Tambah Item</button>
      </div>
      <form id="custom-komisi-form" style="display:none;padding:12px;border:1px solid var(--border);border-radius:10px;background:var(--bg-hover);margin-bottom:12px" onsubmit="BCR.submitCustomKomisiItem(event, ${r.id})">
        <div style="font-weight:600;font-size:13px;margin-bottom:8px">Tambah Item / Reward Custom</div>
        <div class="form-grid">
          <div class="field span-2">
            <label class="field-label" for="ck_name">Nama Item / Reward<span class="bcr-req" aria-hidden="true">*</span></label>
            <input id="ck_name" name="name" class="input" placeholder="Contoh: Reward Bulanan" required />
          </div>
          <div class="field">
            <label class="field-label" for="ck_role">Penerima</label>
            <select id="ck_role" name="recipient_role" class="select">
              <option value="Sales">Sales</option>
              <option value="SM">Sales Manager (SM)</option>
            </select>
          </div>
          <div class="field">
            <label class="field-label" for="ck_type">Tipe</label>
            <select id="ck_type" name="calc_type" class="select">
              <option value="fixed">Nominal Tetap (Rp)</option>
              <option value="percent">Persentase (%)</option>
            </select>
          </div>
          <div class="field span-2">
            <label class="field-label" for="ck_value">Nilai<span class="bcr-req" aria-hidden="true">*</span></label>
            <input id="ck_value" name="value" class="input" type="number" step="0.01" min="0" placeholder="Nominal Rp atau %" required />
          </div>
        </div>
        <div class="form-actions" style="margin-top:10px">
          <button type="button" class="btn btn--ghost btn--sm" onclick="BCR.toggleCustomKomisiForm(false)">Batal</button>
          <button type="submit" class="btn btn--primary btn--sm">Simpan Item</button>
        </div>
      </form>
      <div class="table-scroll" style="max-height:240px;overflow-y:auto">
        <table class="table">
          <thead><tr><th>Item Komisi / Reward</th><th>Penerima</th><th style="text-align:end">Nominal</th><th style="text-align:end">Aksi</th></tr></thead>
          <tbody>${rowsHtml}</tbody>
        </table>
      </div>`,
      `<button type="button" class="btn btn--ghost" onclick="BCR.closeModal()">Tutup</button>`
    );
  }

  async function submitCustomKomisiItem(e, subId) {
    e.preventDefault();
    const f = e.target;
    try {
      const data = await api(`/api/komisi/${subId}/items`, {
        method: 'POST',
        body: JSON.stringify({
          name: f.name.value.trim(),
          recipient_role: f.recipient_role.value,
          calc_type: f.calc_type.value,
          value: Number(f.value.value || 0),
        }),
      });
      toast(data.message || 'Item komisi berhasil ditambahkan.');
      await loadFinKomisi();
      openCustomKomisiModal(subId);
    } catch (err) {
      toast(err.message, true);
    }
  }

  async function deleteCustomKomisiItem(subId, idx) {
    if (!confirm('Hapus item komisi ini dari transaksi?')) return;
    try {
      const data = await api(`/api/komisi/${subId}/items/${idx}`, { method: 'DELETE' });
      toast(data.message || 'Item komisi berhasil dihapus.');
      await loadFinKomisi();
      openCustomKomisiModal(subId);
    } catch (err) {
      toast(err.message, true);
    }
  }

  async function submitCommissionRate(e) {
    e.preventDefault();
    return submitCommissionRule(e, null);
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

  function toggleCustomKomisiForm(show) {
    const form = document.getElementById('custom-komisi-form');
    const trigger = document.getElementById('ck-add-btn');
    if (form) form.style.display = show ? 'block' : 'none';
    if (trigger) trigger.style.display = show ? 'none' : '';
    if (show) document.getElementById('ck_name')?.focus();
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
              const badgeCls = isPaid ? 'success' : 'warning';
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
              const badgeCls = isPaid ? 'success' : 'warning';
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

  // ------------------------------------------------------------------
  // KOMISI SALES (1.5% dari harga skema pembayaran)
  // ------------------------------------------------------------------
  async function loadKomisi() {
    try {
      const data = await api('/api/komisi');
      if (data.rate_pct !== undefined) {
        state.commissionRatePct = Number(data.rate_pct);
      }
      if (Array.isArray(data.rules)) {
        state.commissionRules = data.rules;
      }
      const salesRuleDesc = (data.rules || [])
        .map((r) => (r.calc_type === 'percent' ? `${r.name} ${fmtPct(r.value)}%` : `${r.name} ${rp(r.value)}`))
        .join(' + ');
      const subEl = document.getElementById('sales-komisi-sub') || document.querySelector('.bcr-page-sub');
      if (subEl) subEl.textContent = salesRuleDesc ? `SOP Komisi Sales aktif: ${salesRuleDesc}.` : 'Perhitungan komisi sesuai SOP Komisi Sales.';
      const thKom = document.getElementById('sales-komisi-th') || document.querySelector('table thead tr th:nth-child(6)');
      if (thKom) thKom.textContent = 'Komisi Sales';
      const s = data.summary || {};
      const kpiEl = document.getElementById('komisi-kpis');
      if (kpiEl) {
        const stats = [
          { label: 'Komisi Sudah Dicairkan', val: rp(s.total_dicairkan || 0) },
          { label: 'Komisi Bisa Dicairkan', val: rp(s.total_cair || 0) },
          { label: 'Estimasi Komisi', val: rp(s.total_estimasi || 0) },
          { label: 'Unit Disetujui', val: String(s.total_unit_ok || 0) },
        ];
        kpiEl.innerHTML = stats
          .map((c, i) => `<div class="bcr-stat-item${i === 0 ? ' is-primary' : ''}"><span>${esc(c.label)}</span><strong>${esc(c.val)}</strong></div>`)
          .join('');
      }
      state.komisiRows = data.rows || [];
      state.komisiPage = 1;
      renderKomisi();
    } catch (e) {
      toast(e.message, true);
    }
  }

  function onKomisiSearch() {
    state.komisiPage = 1;
    renderKomisi();
  }

  function setKomisiStatus(val) {
    state.komisiStatus = val;
    state.komisiPage = 1;
    renderKomisi();
  }

  function resetKomisiFilter() {
    state.komisiStatus = 'all';
    state.komisiPage = 1;
    const qEl = document.getElementById('komisi-search');
    const sEl = document.getElementById('komisi-status-select');
    if (qEl) qEl.value = '';
    if (sEl) sEl.value = 'all';
    renderKomisi();
  }

  function setKomisiPage(p) {
    state.komisiPage = p;
    renderKomisi();
  }

  function renderKomisi() {
    const tbody = document.getElementById('komisi-tbody');
    const tfoot = document.getElementById('komisi-tfoot');
    if (!tbody || !tfoot) return;

    const q = (document.getElementById('komisi-search')?.value || '').trim().toLowerCase();
    const isFiltered = q !== '' || state.komisiStatus !== 'all';
    toggleResetBtn('komisi-reset-btn', isFiltered);
    const list = (state.komisiRows || []).filter((r) => {
      if (state.komisiStatus !== 'all' && r.status !== state.komisiStatus) return false;
      if (q) {
        const hay = `${r.submission_code || ''} ${r.unit_code || ''} ${r.buyer_name || ''} ${r.payment_method || ''}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });

    const pg = paginate(list, state.komisiPage, PAGE_SIZE);
    state.komisiPage = pg.page;
    renderPagination('komisi-pagination', pg, 'setKomisiPage');

    if (pg.rows.length === 0) {
      tbody.innerHTML = `<tr><td colspan="7" class="bcr-empty">${isFiltered ? 'Tidak ada data komisi yang sesuai dengan filter. Klik Reset untuk menampilkan semua data.' : 'Belum ada data komisi.'}</td></tr>`;
      tfoot.innerHTML = '';
      return;
    }

    tbody.innerHTML = pg.rows
      .map((r) => {
        const isOk = r.status === 'Approved';
        const isPaid = isOk && Number(r.commission_paid || 0) === 1;
        const isEst = r.status === 'Pending' || r.status === 'Revisi';
        const komCls = isPaid ? 'bcr-txt-done' : isOk ? 'bcr-txt-ok' : isEst ? 'bcr-txt-warn' : '';
        const komSub = isPaid
          ? `Sudah dicairkan${r.commission_paid_at ? ' · ' + fmtDate(r.commission_paid_at) : ''}${r.commission_paid_note ? ' · ' + r.commission_paid_note : ''}`
          : isOk
            ? 'Menunggu Finance'
            : isEst
              ? 'Estimasi'
              : 'Tidak cair';
        const itemHint = (r.komisi_items || [])
          .map((it) => (it.calc_type === 'percent' ? `${it.name} ${fmtPct(it.value)}%` : `${it.name} ${rp(it.amount)}`))
          .join(' + ');
        return `
          <tr>
            <td class="cell-name">${esc(r.submission_code)}<div style="font-weight:400;font-size:12px;color:var(--t-muted)">${esc(fmtDate(r.submitted_at))}</div></td>
            <td><span class="bcr-mono">${esc(r.unit_code)}</span></td>
            <td>${esc(r.buyer_name)}</td>
            <td>${esc(r.payment_method || '-')}</td>
            <td class="cell-price" style="text-align:end">${esc(rp(r.price))}</td>
            <td class="cell-price ${komCls}" style="text-align:end">${esc(rp(r.komisi))}${itemHint ? `<div style="font-weight:400;font-size:11px;color:var(--t-muted)">${esc(itemHint)}</div>` : ''}<div style="font-weight:400;font-size:11.5px;color:var(--t-muted)">${esc(komSub)}</div></td>
            <td>${statusBadge(r.status, r.stage_short, Boolean(r.is_expired_revisi))}</td>
          </tr>`;
      })
      .join('');

    const sumPrice = list.reduce((a, r) => a + Number(r.price || 0), 0);
    const sumKomisi = list.reduce((a, r) => a + Number(r.komisi || 0), 0);
    tfoot.innerHTML = `
      <tr class="bcr-rekap-total">
        <td colspan="4">Total (${list.length} pengajuan)</td>
        <td style="text-align:end">${esc(rp(sumPrice))}</td>
        <td style="text-align:end">${esc(rp(sumKomisi))}</td>
        <td></td>
      </tr>`;
  }

  // ------------------------------------------------------------------
  // PENCAIRAN KOMISI SALES (ROLE: FINANCE)
  // ------------------------------------------------------------------
  async function loadFinKomisi() {
    try {
      const data = await api('/api/komisi/finance');
      if (data.rate_pct !== undefined) {
        state.commissionRatePct = Number(data.rate_pct);
      }
      if (Array.isArray(data.rules)) {
        state.commissionRules = data.rules;
      }
      const ruleCount = (state.commissionRules || []).length;
      const lbl = document.getElementById('rekap-commission-label');
      if (lbl) lbl.textContent = `${ruleCount} komponen`;
      const subEl = document.getElementById('fin-komisi-sub');
      if (subEl) {
        subEl.innerHTML = cfg.user.isAdmin
          ? `Daftar komisi SOP (Sales &amp; SM) seluruh transaksi. Pengaturan aturan ada di <a href="${esc(cfg.baseUrl + '/admin/komisi/sop')}" class="bcr-inline-link">Komponen Komisi (SOP)</a>.`
          : 'Proses pencairan komisi SOP (Sales &amp; SM) untuk pengajuan yang sudah disetujui Direksi.';
      }
      const thEl = document.getElementById('fin-komisi-th');
      if (thEl) thEl.textContent = 'Total Komisi (SOP)';

      const s = data.summary || {};
      const kpiEl = document.getElementById('fin-komisi-kpis');
      if (kpiEl) {
        const stats = [
          { label: 'Menunggu Pencairan', val: rp(s.total_unpaid || 0) },
          { label: 'Sudah Dicairkan', val: rp(s.total_paid || 0) },
          { label: 'Unit Belum Cair', val: String(s.count_unpaid || 0) },
          { label: 'Unit Sudah Cair', val: String(s.count_paid || 0) },
        ];
        kpiEl.innerHTML = stats
          .map((c, i) => `<div class="bcr-stat-item${i === 0 ? ' is-primary' : ''}"><span>${esc(c.label)}</span><strong>${esc(c.val)}</strong></div>`)
          .join('');
      }
      state.finKomisiRows = data.rows || [];
      state.finKomisiPage = 1;
      renderFinKomisi();
    } catch (e) {
      toast(e.message, true);
    }
  }

  function onFinKomisiSearch() {
    state.finKomisiPage = 1;
    renderFinKomisi();
  }

  function setFinKomisiStatus(val) {
    state.finKomisiStatus = val;
    state.finKomisiPage = 1;
    renderFinKomisi();
  }

  function resetFinKomisiFilter() {
    state.finKomisiStatus = 'all';
    state.finKomisiPage = 1;
    const qEl = document.getElementById('fin-komisi-search');
    const sEl = document.getElementById('fin-komisi-status');
    if (qEl) qEl.value = '';
    if (sEl) sEl.value = 'all';
    renderFinKomisi();
  }

  function setFinKomisiPage(p) {
    state.finKomisiPage = p;
    renderFinKomisi();
  }

  function renderFinKomisi() {
    const tbody = document.getElementById('fin-komisi-tbody');
    const tfoot = document.getElementById('fin-komisi-tfoot');
    if (!tbody || !tfoot) return;

    const q = (document.getElementById('fin-komisi-search')?.value || '').trim().toLowerCase();
    const isFiltered = q !== '' || state.finKomisiStatus !== 'all';
    toggleResetBtn('fin-komisi-reset-btn', isFiltered);
    const list = (state.finKomisiRows || []).filter((r) => {
      const isPaid = Number(r.commission_paid || 0) === 1;
      if (state.finKomisiStatus === 'paid' && !isPaid) return false;
      if (state.finKomisiStatus === 'unpaid' && isPaid) return false;
      if (q) {
        const hay = `${r.submission_code || ''} ${r.unit_code || ''} ${r.sales_name || ''} ${r.buyer_name || ''} ${r.payment_method || ''}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });

    const pg = paginate(list, state.finKomisiPage, PAGE_SIZE);
    state.finKomisiPage = pg.page;
    renderPagination('fin-komisi-pagination', pg, 'setFinKomisiPage');

    if (pg.rows.length === 0) {
      tbody.innerHTML = `<tr><td colspan="8" class="bcr-empty">${isFiltered ? 'Tidak ada data komisi yang sesuai dengan filter. Klik Reset untuk menampilkan semua data.' : 'Belum ada data komisi.'}</td></tr>`;
      tfoot.innerHTML = '';
      return;
    }

    tbody.innerHTML = pg.rows
      .map((r) => {
        const isPaid = Number(r.commission_paid || 0) === 1;
        const badge = isPaid
          ? `<span class="badge success dot">Sudah Dicairkan</span>${r.commission_paid_at ? `<div class="bcr-field-hint">${esc(fmtDate(r.commission_paid_at))}</div>` : ''}`
          : `<span class="badge warning dot">Menunggu Pencairan</span>`;
        const canDisburse = cfg.user.role === 'Finance';
        const aksi = isPaid
          ? `<span style="font-size:12px;color:var(--t-muted)">${esc(r.commission_paid_note || 'Selesai')}</span>`
          : canDisburse
            ? `<button type="button" class="btn btn--primary btn--sm" onclick="BCR.openDisburseModal(${r.id})">Cairkan</button>`
            : cfg.user.isAdmin
              ? `<button type="button" class="btn btn--ghost btn--sm" onclick="BCR.openCustomKomisiModal(${r.id})">Atur Item</button>`
              : `<span style="font-size:12px;color:var(--t-muted)">Menunggu Finance</span>`;
        const splitHint = `Sales: ${rp(r.sales_komisi || 0)} · SM: ${rp(r.sm_komisi || 0)}${Number(r.other_komisi || 0) > 0 ? ' · Lain: ' + rp(r.other_komisi) : ''}`;
        return `
          <tr>
            <td class="cell-name">${esc(r.submission_code)}<div class="bcr-field-hint">${esc(fmtDate(r.decided_at || r.submitted_at))}</div></td>
            <td>${esc(r.sales_name)}</td>
            <td><span class="bcr-mono">${esc(r.unit_code)}</span><div class="bcr-field-hint">${esc(r.buyer_name)}</div></td>
            <td>${esc(r.payment_method || '-')}</td>
            <td class="cell-price" style="text-align:end">${esc(rp(r.price))}</td>
            <td class="cell-price bcr-txt-ok" style="text-align:end">${esc(rp(r.komisi))}<div class="bcr-field-hint">${esc(splitHint)}</div></td>
            <td>${badge}</td>
            <td style="text-align:end">${aksi}</td>
          </tr>`;
      })
      .join('');

    const sumPrice = list.reduce((a, r) => a + Number(r.price || 0), 0);
    const sumKomisi = list.reduce((a, r) => a + Number(r.komisi || 0), 0);
    tfoot.innerHTML = `
      <tr class="bcr-rekap-total">
        <td colspan="4">Total (${list.length} unit)</td>
        <td style="text-align:end">${esc(rp(sumPrice))}</td>
        <td style="text-align:end">${esc(rp(sumKomisi))}</td>
        <td colspan="2"></td>
      </tr>`;
  }

  function openDisburseModal(id) {
    const r = (state.finKomisiRows || []).find((x) => Number(x.id) === Number(id));
    if (!r) return;
    const itemsHtml = (r.komisi_items || []).length > 0
      ? `<div style="margin-bottom:12px"><div style="font-weight:600;font-size:12.5px;margin-bottom:6px">Rincian Komisi SOP</div><table class="table" style="font-size:12px"><tbody>${(r.komisi_items || []).map((it) => `<tr><td>${esc(it.name)} (${esc(it.recipient_role || 'Sales')})</td><td style="text-align:end">${esc(rp(it.amount))}</td></tr>`).join('')}</tbody></table></div>`
      : '';
    openModal(
      `Cairkan Komisi ${r.submission_code}`,
      `
      <div class="bcr-info-grid">
        <div class="bcr-info-item"><span>Sales</span><b>${esc(r.sales_name)}</b></div>
        <div class="bcr-info-item"><span>Unit</span><b>${esc(r.unit_code)}</b></div>
        <div class="bcr-info-item"><span>Nilai Jual</span><b>${esc(rp(r.price))}</b></div>
        <div class="bcr-info-item"><span>Total Komisi SOP</span><b class="bcr-txt-ok">${esc(rp(r.komisi))}</b></div>
      </div>
      ${itemsHtml}
      <form id="disburse-form" onsubmit="BCR.submitDisburse(event, ${r.id})">
        <div class="field">
          <label class="field-label" for="disb_note">Catatan / No. Referensi Transfer (opsional)</label>
          <input id="disb_note" name="note" class="input" placeholder="No. referensi / keterangan transfer" />
        </div>
      </form>`,
      `
      <button type="button" class="btn btn--ghost" onclick="BCR.closeModal()">Batal</button>
      <button type="submit" form="disburse-form" class="btn btn--primary">Konfirmasi Cairkan</button>`
    );
  }

  async function submitDisburse(e, id) {
    e.preventDefault();
    const note = (e.target.note?.value || '').trim();
    try {
      const data = await api(`/api/komisi/${id}/disburse`, {
        method: 'POST',
        body: JSON.stringify({ note }),
      });
      closeModal();
      toast(data.message || 'Komisi berhasil dicairkan.');
      loadFinKomisi();
    } catch (err) {
      toast(err.message, true);
    }
  }

  function refreshCurrentPage() {
    const page = cfg.activePage;
    if (page === 'dashboard') loadDashboard();
    else if (page === 'pengajuan') loadSubmissions();
    else if (page === 'stok-unit') loadUnits();
    else if (page === 'komisi') {
      if (cfg.user.role === 'Finance' || cfg.user.isAdmin) loadFinKomisi();
      else loadKomisi();
    }
    else if (page === 'komisi-sop') loadKomisiSop();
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
    onDashPeriodChange,
    onDashManualDate,
    applyDashDateFilter,
    resetDashDateFilter,
    onSubSearch,
    setSubFilter,
    setSubPage,
    resetSubFilter,
    renderSubmissions,
    openNewSubmission,
    onSubUnitChange,
    syncUnitPrice,
    syncDueDateHint,
    syncRevDueDateHint,
    submitNewSubmission,
    openSubmissionDetail,
    openEditSubmissionBookingFee,
    submitEditSubmissionBookingFee,
    printSubmission,
    printSubmissionsList,
    toggleRevisiForm,
    toggleResubmitForm,
    syncRevisiPrice,
    syncResubmitPrice,
    submitDecision,
    submitResubmit,
    onUnitSearch,
    setUnitFilter,
    filterByBlock,
    openBookingFeeModal,
    submitBookingFees,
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
    resetRekapFilter,
    printRekap,
    setRekapPage,
    openRekapSchedule,
    setScheduleYear,
    onScheduleYearKeydown,
    toggleScheduleForm,
    toggleCustomKomisiForm,
    fillScheduleEdit,
    submitRekapPayment,
    loadLogs,
    onLogSearch,
    setLogPage,
    loadKomisi,
    openCommissionModal,
    loadKomisiSop,
    openKomisiSopForm,
    submitKomisiSopRule,
    deleteKomisiSopRule,
    onCommissionTypeChange,
    submitCommissionRule,
    deleteCommissionRule,
    openCustomKomisiModal,
    submitCustomKomisiItem,
    deleteCustomKomisiItem,
    submitCommissionRate,
    onKomisiSearch,
    setKomisiStatus,
    resetKomisiFilter,
    setKomisiPage,
    loadFinKomisi,
    onFinKomisiSearch,
    setFinKomisiStatus,
    resetFinKomisiFilter,
    setFinKomisiPage,
    openDisburseModal,
    submitDisburse,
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
    window.addEventListener('resize', () => {
      if (!lastTrendPoints || !document.getElementById('chart-line-wrap')) return;
      clearTimeout(chartResizeTimer);
      chartResizeTimer = setTimeout(() => renderLineChart(lastTrendPoints), 120);
    });
    refreshCurrentPage();
    if (cfg.flashToast) {
      toast(cfg.flashToast);
    }
  });
})();
