/* Core state, API client, UI helpers, and shared domain calculators */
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

  function localIsoDate(d) {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  }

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

  function toggleResetBtn(id, active) {
    const btn = document.getElementById(id);
    if (btn) btn.hidden = !active;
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

  const fmtPct = (v) => String(Number(v ?? 1.5)).replace('.', ',');

let _refresher = () => {};
export function setPageRefresher(fn) {
  _refresher = typeof fn === 'function' ? fn : () => {};
}
export function refreshCurrentPage() {
  _refresher();
}

export {
  cfg,
  PAGE_SIZE,
  DASH_PAGE_SIZE,
  CURRENT_REKAP_YEAR,
  state,
  STAGES,
  PAYMENT_METHODS,
  esc,
  rp,
  fmtDate,
  localIsoDate,
  fmtPct,
  toast,
  rescueToast,
  api,
  menu,
  toggleSidebar,
  toggleTheme,
  openModal,
  closeModal,
  EYE_OPEN_SVG,
  EYE_OFF_SVG,
  toggleFieldPw,
  statusBadge,
  formatSlaHint,
  normalizeUnitStatus,
  unitBadge,
  renderMiniSteps,
  paginate,
  renderPagination,
  toggleResetBtn,
  getSchemeMeta,
  getSchemeBookingFee,
  getSchemeTermsLabel,
  getSchemeQuotaInfo,
  formatSchemeHint,
  calcCommissionPreview,
};
