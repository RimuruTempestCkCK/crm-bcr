function settingsPage() {
  const s = db.settings || defaultSettings;
  const dis = canEditSettings ? "" : "disabled";
  const convModes = [
    ["won_per_database", "Won / Total Database Customer (%)"],
    ["won_per_hot", "Won / Hot Leads (%)"],
    ["booking_per_database", "Total Booking / Total Database (%)"],
  ];

  $("#body").innerHTML = `<div class="stack">
    ${!canEditSettings ? '<p class="note">Mode lihat saja — hanya <b>Superadmin</b> atau <b>Management (Approver Tahap 3)</b> yang memiliki kewenangan mengubah tarif &amp; rumus perhitungan.</p>' : ""}
    <div class="grid">
      <section class="card">
        <h2>Pengaturan Tarif, Komisi &amp; Rumus Sistem</h2>
        <div class="sub">Seluruh perubahan langsung berlaku pada perhitungan komisi Home Sales, alert otomatis, form booking, dan laporan.</div>
        <form id="settingsForm" style="margin-top:18px">
          <div class="fieldgrid">
            <div class="sec-title">Pajak (PPN) &amp; Rumus Komisi Sales</div>
            ${field("Tarif PPN (%)", "ppn_rate_percent", s.ppn_rate_percent, "number", `${dis} step="0.1" min="0" max="100" required oninput="updateSettingsPreview()"`)}
            ${sel("Basis Harga Unit", "price_includes_ppn", `<option value="1" ${s.price_includes_ppn ? "selected" : ""}>Harga sudah termasuk PPN</option><option value="0" ${!s.price_includes_ppn ? "selected" : ""}>Harga belum termasuk PPN</option>`, `${dis} onchange="updateSettingsPreview()"`)}
            ${field("Closing Fee Tetap per Won (Rp)", "closing_fee_rp", s.closing_fee_rp, "number", `${dis} min="0" required oninput="updateSettingsPreview()"`)}
            ${field("Persentase Won Bonus (% dari Excl. PPN)", "won_bonus_percent", s.won_bonus_percent, "number", `${dis} step="0.1" min="0" max="100" required oninput="updateSettingsPreview()"`)}

            <div class="sec-title">Standar Booking, Harga Unit &amp; Target</div>
            ${field("Default Booking Fee (Rp)", "default_booking_fee_rp", s.default_booking_fee_rp, "number", `${dis} min="0" required`)}
            ${field("Default Harga Master Unit (Rp)", "default_unit_base_price_rp", s.default_unit_base_price_rp, "number", `${dis} min="0" required`)}
            ${field("Default Target Sales (Unit / Bulan)", "default_sales_target_units", s.default_sales_target_units, "number", `${dis} min="1" max="200" required`)}
            ${sel("Rumus Conversion Rate", "conversion_formula_mode", convModes.map(([k, l]) => `<option value="${k}" ${s.conversion_formula_mode === k ? "selected" : ""}>${esc(l)}</option>`).join(""), dis)}

            <div class="sec-title">Threshold Alert, Lead Aging &amp; SLA Approval</div>
            ${field("Reminder Belum Follow-up (Hari)", "followup_reminder_days", s.followup_reminder_days, "number", `${dis} min="1" max="60" required`)}
            ${field("Batas Masuk Lead Aging List (Hari)", "lead_aging_days", s.lead_aging_days, "number", `${dis} min="1" max="90" required`)}
            ${field("Batas Peringatan SLA Approval (Jam)", "approval_sla_hours", s.approval_sla_hours, "number", `${dis} min="1" max="168" required`, "wide")}

            <div class="sec-title">Daftar Pilihan Payment Term &amp; Data Source (1 baris = 1 pilihan)</div>
            <label class="wide">Daftar Payment Term Resmi<textarea name="payment_terms" rows="5" ${dis} required>${esc((s.payment_terms || []).join("\n"))}</textarea></label>
            <label class="wide">Daftar Data Source Customer<textarea name="data_sources" rows="4" ${dis} required>${esc((s.data_sources || []).join("\n"))}</textarea></label>
          </div>
          <div id="settingsErr" class="error"></div>
          ${canEditSettings ? `<div class="actions"><button class="btn primary" type="submit" id="saveSettingsBtn">Simpan Semua Pengaturan</button></div>` : ""}
        </form>
      </section>

      <section class="card" style="align-self:start">
        <h2>Simulasi Perhitungan Komisi</h2>
        <div class="sub">Uji rumus komisi dengan contoh harga unit secara real-time.</div>
        <div style="margin-top:14px">
          ${field("Contoh Harga Unit (Rp)", "sim_price", 1248000000, "number", 'min="0" oninput="updateSettingsPreview()"')}
        </div>
        <div id="commPreviewBox" style="margin-top:16px"></div>
      </section>
    </div>
  </div>`;

  const fEl = $("#settingsForm");
  if (fEl && canEditSettings) {
    fEl.onsubmit = async (e) => {
      e.preventDefault();
      const btn = $("#saveSettingsBtn");
      const errEl = $("#settingsErr");
      if (errEl) errEl.textContent = "";
      if (btn) { btn.disabled = true; btn.textContent = "Menyimpan..."; }
      try {
        const raw = Object.fromEntries(new FormData(e.target));
        const res = await api("/api/settings", "PUT", raw);
        if (res.settings) {
          db.settings = { ...defaultSettings, ...res.settings };
          if (Array.isArray(db.settings.data_sources) && db.settings.data_sources.length) {
            channels = db.settings.data_sources;
          }
        }
        toast("Tarif & parameter perhitungan berhasil diperbarui.");
        updateSettingsPreview();
      } catch (ex) {
        if (errEl) errEl.textContent = ex.message || "Gagal menyimpan pengaturan.";
      } finally {
        if (btn) { btn.disabled = false; btn.textContent = "Simpan Semua Pengaturan"; }
      }
    };
  }
  updateSettingsPreview();
}

function updateSettingsPreview() {
  const box = $("#commPreviewBox");
  if (!box) return;
  const fEl = $("#settingsForm");
  const simPrice = Number(document.querySelector('[name="sim_price"]')?.value || 1248000000);
  const mockSettings = fEl
    ? {
        ppn_rate_percent: Number(fEl.querySelector('[name="ppn_rate_percent"]')?.value ?? db.settings.ppn_rate_percent),
        price_includes_ppn: fEl.querySelector('[name="price_includes_ppn"]')?.value === "1",
        closing_fee_rp: Number(fEl.querySelector('[name="closing_fee_rp"]')?.value ?? db.settings.closing_fee_rp),
        won_bonus_percent: Number(fEl.querySelector('[name="won_bonus_percent"]')?.value ?? db.settings.won_bonus_percent),
      }
    : db.settings;
  const c = calcCommission(simPrice, mockSettings);
  box.innerHTML = `<div class="comm-card" style="padding:18px">
    <div class="comm-sub">Total Komisi Sales (per 1 Unit Won)</div>
    <div class="comm-amount" style="font-size:1.75rem">${money(c.total)}</div>
    <div class="comm-detail">Harga Excl. PPN (${c.ppnRate}%): <b>${money(c.exclPpn)}</b></div>
    <div class="comm-detail">Closing Fee: <b>${money(c.closingFee)}</b> · Won Bonus (${mockSettings.won_bonus_percent}%): <b>${money(c.wonBonus)}</b></div>
  </div>`;
}
