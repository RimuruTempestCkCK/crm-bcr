/* Dashboard KPIs, period filter, smooth area chart, and recent table */
import {
  cfg,
  DASH_PAGE_SIZE,
  state,
  esc,
  rp,
  fmtDate,
  localIsoDate,
  toast,
  api,
  formatSlaHint,
  renderMiniSteps,
  paginate,
  renderPagination,
} from './core.js';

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

export function getLastTrendPoints() {
  return lastTrendPoints;
}

export {
  loadDashboard,
  setDashPage,
  onDashPeriodChange,
  onDashManualDate,
  applyDashDateFilter,
  resetDashDateFilter,
  renderLineChart,
};
