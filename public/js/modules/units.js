/* Master Stok Rumah, block recap, booking fee modal, and interactive masterplan */
import {
  cfg,
  PAGE_SIZE,
  state,
  PAYMENT_METHODS,
  esc,
  rp,
  toast,
  api,
  openModal,
  closeModal,
  normalizeUnitStatus,
  unitBadge,
  paginate,
  renderPagination,
  getSchemeBookingFee,
  getSchemeTermsLabel,
  getSchemeQuotaInfo,
} from './core.js';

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

export {
  loadUnits,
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
};
