/* SOP commission rules, custom reward items, Sales commission, and Finance disbursement */
import {
  cfg,
  PAGE_SIZE,
  state,
  esc,
  rp,
  fmtDate,
  fmtPct,
  toast,
  api,
  openModal,
  closeModal,
  statusBadge,
  paginate,
  renderPagination,
  toggleResetBtn,
} from './core.js';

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

  function toggleCustomKomisiForm(show) {
    const form = document.getElementById('custom-komisi-form');
    const trigger = document.getElementById('ck-add-btn');
    if (form) form.style.display = show ? 'block' : 'none';
    if (trigger) trigger.style.display = show ? 'none' : '';
    if (show) document.getElementById('ck_name')?.focus();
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

export {
  openCommissionModal,
  loadKomisiSop,
  openKomisiSopForm,
  submitKomisiSopRule,
  deleteKomisiSopRule,
  onCommissionTypeChange,
  submitCommissionRule,
  deleteCommissionRule,
  openCustomKomisiModal,
  toggleCustomKomisiForm,
  submitCustomKomisiItem,
  deleteCustomKomisiItem,
  submitCommissionRate,
  loadKomisi,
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
};
