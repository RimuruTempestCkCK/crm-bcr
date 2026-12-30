/* Submissions list, creation, multi-stage approval, resubmit, and print views */
import {
  cfg,
  PAGE_SIZE,
  state,
  PAYMENT_METHODS,
  esc,
  rp,
  fmtDate,
  localIsoDate,
  toast,
  api,
  openModal,
  closeModal,
  statusBadge,
  formatSlaHint,
  normalizeUnitStatus,
  renderMiniSteps,
  paginate,
  renderPagination,
  toggleResetBtn,
  getSchemeBookingFee,
  getSchemeQuotaInfo,
  formatSchemeHint,
  calcCommissionPreview,
  refreshCurrentPage,
} from './core.js';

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

export {
  loadSubmissions,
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
};
