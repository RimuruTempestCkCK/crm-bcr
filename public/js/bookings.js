function hoursWaiting(dtStr) {
  if (!dtStr) return 0;
  const ts = Date.parse(String(dtStr).replace(" ", "T"));
  return ts ? Math.max(0, Math.floor((Date.now() - ts) / 3600000)) : 0;
}

function bookingStatusBadge(b) {
  if (b.approval_status === "Won") return tag(`Won · ${b.deal_stage}`, "mint");
  if (b.approval_status === "Rejected") return tag("Rejected", "red");
  if (b.approval_status === "Cancelled") return tag("Cancelled", "red");
  const stg = approverLabels[b.approval_stage] || `Tahap ${b.approval_stage}`;
  return tag(`Menunggu ${stg} (${b.approval_stage}/3)`, "gold");
}

function sales() {
  const all = db.bookings || [];
  const filtered = all.filter((b) => {
    const ld = find(b.lead_id);
    const matchTab =
      tab === 0 ? true :
      tab === 1 ? b.approval_status === "Pending" :
      tab === 2 ? b.approval_status === "Won" :
      tab === 3 ? b.approval_status === "Rejected" :
      b.approval_status === "Cancelled";
    const matchOwner = owner === -1 || Number(b.pic_index) === owner;
    const matchQ = `${b.booking_code} ${b.unit_code} ${b.deal_name} ${ld?.name || ""}`.toLowerCase().includes(q.trim().toLowerCase());
    return matchTab && matchOwner && matchQ;
  });
  const paged = paginate(filtered, 10, pageNum, "goPage");
  const canCreate = isSales || isAdmin || isSuperadmin;

  $("#body").innerHTML = `<section class="card">
    <div class="card-toolbar">
      <div class="tools">
        <input type="search" placeholder="Cari kode BK, unit, deal, atau customer" value="${esc(q)}" oninput="q=this.value;pageNum=1;keepFocus(sales)">
        ${isSales ? "" : `<select onchange="owner=+this.value;pageNum=1;sales()">${picOpts(owner, "Semua sales")}</select>`}
        <select onchange="tab=+this.value;pageNum=1;sales()">${opts(["Semua booking", "Pending Approval", "Won / Aktif", "Rejected", "Cancelled"], tab)}</select>
      </div>
      ${canCreate ? `<button class="btn primary" onclick="createBookingModal()">${icon("plus", 18)}Create Deal / Booking</button>` : ""}
    </div>
    ${table(
      ["Kode & Unit", "Customer", "Deal / Payment Term", "Sales", "Harga Unit", "Status Approval", "Komisi (Est/Won)"],
      paged.slice.map((b) => {
        const ld = find(b.lead_id);
        const comm = b.approval_status === "Won" && (b.closing_fee_snapshot || b.won_bonus_snapshot)
          ? b.closing_fee_snapshot + b.won_bonus_snapshot
          : calcCommission(b.price).total;
        return `<tr data-open="${b.id}" onclick="bookingDetailModal(${b.id})">
          <td><b>${esc(b.unit_code)}</b><small>${esc(b.booking_code)}</small></td>
          <td><b>${esc(ld?.name || "Customer #" + b.lead_id)}</b><small>${esc(ld?.phone || "")}</small></td>
          <td>${esc(b.deal_name)}<small>${esc(b.payment_term)}</small></td>
          <td>${esc(picName(b.pic_index))}</td>
          <td>${money(b.price)}<small>Terbayar ${money(b.paid_amount)}</small></td>
          <td>${bookingStatusBadge(b)}</td>
          <td><b>${money(comm)}</b><small>${b.approval_status === "Won" ? "Resmi Won" : "Estimasi"}</small></td>
        </tr>`;
      }),
    )}
    ${paged.html}
  </section>`;
}

function createBookingModal(leadId = null, unitCode = "") {
  const leadList = data().filter((x) => !isSales || x.is_locked);
  const availUnits = (db.unitList || []).filter((u) => unitStageOf(u) === 0);
  if (!leadList.length) {
    toast("Belum ada customer untuk dibuatkan booking.", true);
    return;
  }
  if (!availUnits.length) {
    toast("Tidak ada unit berstatus Available saat ini.", true);
    return;
  }

  const terms = db.settings?.payment_terms || defaultSettings.payment_terms;
  const selLead = leadList.find((x) => Number(x.id) === Number(leadId)) || leadList[0];
  const selUnit = availUnits.find((u) => u.code === unitCode) || availUnits[0];
  const prevBooks = (db.bookings || []).filter((b) => Number(b.lead_id) === Number(selLead.id));
  const canCustomDeal = isAdmin || isSuperadmin;

  const termPills = terms
    .map((t, i) => `<button type="button" class="pill-btn${i === 0 ? " on" : ""}" data-term-pill="${esc(t)}" onclick="pickPayTerm('${esc(t)}')">${esc(t)}</button>`)
    .join("");

  form(
    "Create Deal & Form Booking",
    sel("Customer", "lead_id", leadList.map((x) => `<option value="${x.id}" ${Number(x.id) === Number(selLead.id) ? "selected" : ""}>${esc(x.name)} (${esc(x.phone)})</option>`).join(""), 'onchange="prefillCustomerIds(this.value)"', "wide") +
      `<div id="multiUnitHint" class="wide">${prevBooks.length ? `<div class="note">Booking ke-${prevBooks.length + 1} untuk customer ini · KTP, NPWP &amp; Email otomatis terisi ulang dari data sebelumnya.</div>` : ""}</div>` +
      sel("Unit Available", "unit_code", availUnits.map((u) => `<option value="${esc(u.code)}" ${u.code === selUnit.code ? "selected" : ""}>${esc(u.cluster_name || "Asoka")} · ${esc(u.code)} (${esc(u.unit_type)} · ${money(u.base_price)})</option>`).join(""), 'onchange="prefillBookPrice(this.value)"', "wide") +
      `<div class="wide"><small style="font-weight:700;margin-bottom:6px">Payment Term</small><input type="hidden" name="payment_term" value="${esc(terms[0])}"><div class="pill-group">${termPills}</div></div>` +
      field("Nama Deal (otomatis ikut payment term)", "deal_name", terms[0], "text", canCustomDeal ? 'maxlength="120"' : 'readonly style="background:#f1f5f4"', "wide") +
      field(`Harga Unit (${db.settings?.price_includes_ppn ? "termasuk PPN " + db.settings.ppn_rate_percent + "%" : "excl. PPN"})`, "price", selUnit.base_price || "", "number", 'required min="1"') +
      field("Booking Fee (Rp)", "booking_fee", db.settings?.default_booking_fee_rp || 5000000, "number", 'min="0"') +
      field("No. KTP", "ktp_no", selLead.ktp_no || "", "text", 'maxlength="32" placeholder="3174..."') +
      field("NPWP", "npwp_no", selLead.npwp_no || "", "text", 'maxlength="32" placeholder="09.xxx..."') +
      field("Email Customer", "email", selLead.email || "", "email", 'maxlength="150"', "wide") +
      `<div class="note wide">Unit otomatis menjadi <b>Pending Booking</b>. Alur Approval: <b>GM (Tahap 1) → CMO (Tahap 2) → Management (Tahap 3 / Won)</b>.</div>`,
    async (v) => {
      const res = await api("/api/bookings", "POST", v);
      if (res.booking) (db.bookings = db.bookings || []).unshift(res.booking);
      if (res.unit) syncUnitInMemory(res.unit);
      if (res.lead) {
        const idx = data().findIndex((x) => Number(x.id) === Number(res.lead.id));
        if (idx >= 0) data()[idx] = res.lead;
      }
    },
    "Submit for Approval",
  );

  window.pickPayTerm = (t) => {
    const inp = $("#edit [name=payment_term]");
    const dn = $("#edit [name=deal_name]");
    if (inp) inp.value = t;
    if (dn) dn.value = t;
    document.querySelectorAll("[data-term-pill]").forEach((b) => b.classList.toggle("on", b.dataset.termPill === t));
  };
  window.prefillBookPrice = (code) => {
    const u = (db.unitList || []).find((x) => x.code === code);
    const inp = $("#edit [name=price]");
    if (inp && u) inp.value = u.base_price || "";
  };
  window.prefillCustomerIds = (lid) => {
    const ld = find(lid);
    if (!ld) return;
    const ktp = $("#edit [name=ktp_no]"), npwp = $("#edit [name=npwp_no]"), em = $("#edit [name=email]");
    if (ktp) ktp.value = ld.ktp_no || "";
    if (npwp) npwp.value = ld.npwp_no || "";
    if (em) em.value = ld.email || "";
    const cnt = (db.bookings || []).filter((b) => Number(b.lead_id) === Number(lid)).length;
    const hint = $("#multiUnitHint");
    if (hint) hint.innerHTML = cnt ? `<div class="note">Booking ke-${cnt + 1} untuk customer ini · KTP, NPWP &amp; Email otomatis terisi ulang.</div>` : "";
  };
}

function bookingDetailModal(bookingId) {
  const b = (db.bookings || []).find((x) => Number(x.id) === Number(bookingId));
  if (!b) return;
  const ld = find(b.lead_id);
  const waitH = hoursWaiting(b.stage_updated_at || b.submitted_at);
  const slaH = Number(db.settings?.approval_sla_hours || 18);
  const comm = b.approval_status === "Won" && (b.closing_fee_snapshot || b.won_bonus_snapshot)
    ? { closingFee: b.closing_fee_snapshot, wonBonus: b.won_bonus_snapshot, total: b.closing_fee_snapshot + b.won_bonus_snapshot }
    : calcCommission(b.price);

  const apprs = b.approvals || [];
  const stepRows = [
    { no: 0, title: "Submit", rec: apprs.find((a) => Number(a.stage_no) === 0) },
    { no: 1, title: "GM · Tahap 1", rec: apprs.find((a) => Number(a.stage_no) === 1) },
    { no: 2, title: "CMO · Tahap 2", rec: apprs.find((a) => Number(a.stage_no) === 2) },
    { no: 3, title: "Management · Tahap 3 (Final)", rec: apprs.find((a) => Number(a.stage_no) === 3) },
  ];

  const stepperHtml = `<div class="stepper">${stepRows.map((st) => {
    const done = Boolean(st.rec && st.rec.decision !== "Rejected");
    const rej = Boolean(st.rec && st.rec.decision === "Rejected");
    const active = b.approval_status === "Pending" && Number(b.approval_stage) === st.no;
    const dotCls = rej ? "rej" : done ? "done" : active ? "active" : "";
    const meta = st.rec
      ? `${esc(st.rec.approver_name)} · ${esc(String(st.rec.decided_at || "").slice(0, 16))}${st.rec.note ? ` · “${esc(st.rec.note)}”` : ""}`
      : active ? `Sedang ditinjau · sudah ${waitH} jam di tahap ini` : "Menunggu tahap sebelumnya";
    return `<div class="step-row"><span class="step-dot ${dotCls}"></span><div><b>${esc(st.title)} ${st.rec ? tag(st.rec.decision, rej ? "red" : "mint") : active ? tag("Ditinjau", "gold") : ""}</b><small>${meta}</small></div></div>`;
  }).join("")}</div>`;

  const canDecide = b.approval_status === "Pending" && (isSuperadmin || (isApprover && Number(approverStage) === Number(b.approval_stage)));
  const canEditDeal = isAdmin || isSuperadmin;

  const topBanner = b.approval_status === "Pending"
    ? `<div class="${waitH >= slaH ? "inline-alert error" : "note"}" style="margin-bottom:14px">Menunggu <b>${esc(approverLabels[b.approval_stage] || "Approver")} (Tahap ${b.approval_stage}/3)</b> · Sudah <b>${waitH} jam</b> di tahap ini.</div>`
    : b.approval_status === "Won"
      ? `<div class="inline-alert" style="margin-bottom:14px"><b>WON!</b> Komisi: Closing Fee ${money(comm.closingFee)} + Won Bonus ${money(comm.wonBonus)} = <b>${money(comm.total)}</b></div>`
      : `<div class="inline-alert error" style="margin-bottom:14px">Status: <b>${esc(b.approval_status)}</b> · Unit ${esc(b.unit_code)} telah dikembalikan ke Available.</div>`;

  const info = `<div class="info-grid" style="margin-bottom:14px">
    <div class="info-item"><small>Unit &amp; Kode</small><b>${esc(b.unit_code)} · ${esc(b.booking_code)}</b></div>
    <div class="info-item"><small>Customer</small><b>${esc(ld?.name || "Customer #" + b.lead_id)}</b></div>
    <div class="info-item"><small>Payment Term &amp; Deal</small><b>${esc(b.deal_name)}</b></div>
    <div class="info-item"><small>Harga &amp; Pembayaran</small><b>${money(b.price)} (Masuk ${money(b.paid_amount)})</b></div>
    <div class="info-item"><small>KTP · NPWP (Tersamar)</small><b>${esc(maskId(b.ktp_no, "ktp"))} · ${esc(maskId(b.npwp_no, "npwp"))}</b></div>
    <div class="info-item"><small>Sales · Status Unit</small><b>${esc(picName(b.pic_index))} · ${esc(b.deal_stage)}</b></div>
  </div>`;

  const footerBtns = `<div class="actions" style="justify-content:flex-start;margin-top:16px">
    ${canDecide ? `<button class="btn primary" onclick="decideBookingModal(${b.id})">Proses Approve / Reject</button>` : ""}
    ${canEditDeal ? `<button class="btn" onclick="adminEditBookingModal(${b.id})">Edit Deal / Pembayaran &amp; KPR</button>` : ""}
  </div>`;

  popup(`${b.booking_code} · ${b.unit_code}`, topBanner + info + `<h3>Progres Approval</h3>` + stepperHtml + footerBtns);
}

function decideBookingModal(bookingId) {
  const b = (db.bookings || []).find((x) => Number(x.id) === Number(bookingId));
  if (!b) return;
  const ld = find(b.lead_id);
  const prevApprs = (b.approvals || []).filter((a) => Number(a.stage_no) > 0);
  const stageName = approverLabels[b.approval_stage] || `Tahap ${b.approval_stage}`;

  const prevHtml = prevApprs.length
    ? prevApprs.map((a) => `<div class="note wide">Tahap ${a.stage_no} · <b>${esc(a.stage_label)} ${esc(a.decision)}</b> (${esc(a.approver_name)}) · “${esc(a.note || "-")}”</div>`).join("")
    : '<div class="note wide">Pengajuan baru dari Sales · belum ada catatan tahap sebelumnya.</div>';

  const fuCount = (ld?.logs || []).length;
  const visCount = (db.appointments || []).filter((a) => Number(a.lead_id) === Number(b.lead_id) && a.visit_status === "Visited").length;

  popup(
    `Approval · ${stageName} (Tahap ${b.approval_stage}/3)`,
    `<div class="info-grid" style="margin-bottom:14px">
      <div class="info-item"><small>Booking &amp; Unit</small><b>${esc(b.booking_code)} · ${esc(b.unit_code)}</b></div>
      <div class="info-item"><small>Customer</small><b>${esc(ld?.name || "-")}</b></div>
      <div class="info-item"><small>Payment Term</small><b>${esc(b.deal_name)}</b></div>
      <div class="info-item"><small>Harga Unit</small><b>${money(b.price)}</b></div>
      <div class="info-item"><small>Sales</small><b>${esc(picName(b.pic_index))}</b></div>
      <div class="info-item"><small>Riwayat Customer</small><b>${fuCount} aktivitas · ${visCount} visit · ${esc(ld?.lead_temp || "Hot")}</b></div>
    </div>
    ${prevHtml}
    <div style="margin-top:14px"><label>Catatan Approval (wajib diisi jika Reject)<textarea id="apprNote" rows="3" maxlength="500" placeholder="Tulis catatan untuk Sales dan tahap berikutnya"></textarea></label></div>
    <div id="apprErr" class="error"></div>
    <div class="actions" style="margin-top:16px">
      <button class="btn danger" type="button" onclick="submitDecision(${b.id},'reject')">Reject (Kembalikan Unit)</button>
      <button class="btn primary" type="button" onclick="submitDecision(${b.id},'approve')">Approve ${b.approval_stage < 3 ? "→ Tahap " + (b.approval_stage + 1) : "(Final → Won)"}</button>
    </div>`,
  );
}

async function submitDecision(bookingId, decision) {
  const note = ($("#apprNote")?.value || "").trim();
  const errEl = $("#apprErr");
  if (decision === "reject" && !note) {
    if (errEl) errEl.textContent = "Catatan wajib diisi saat menolak (reject) pengajuan booking.";
    return;
  }
  try {
    const res = await api(`/api/bookings/${bookingId}/decide`, "POST", { decision, note });
    if (res.booking) {
      const idx = (db.bookings || []).findIndex((x) => Number(x.id) === Number(bookingId));
      if (idx >= 0) db.bookings[idx] = res.booking;
    }
    if (res.unit) syncUnitInMemory(res.unit);
    if (res.lead) {
      const lIdx = data().findIndex((x) => Number(x.id) === Number(res.lead.id));
      if (lIdx >= 0) data()[lIdx] = res.lead;
    }
    $("#modal").close();
    render();
    toast(decision === "approve" ? "Approval berhasil diproses." : "Booking ditolak dan unit kembali Available.");
  } catch (err) {
    if (errEl) errEl.textContent = err.message || "Gagal memproses keputusan.";
  }
}

function adminEditBookingModal(bookingId) {
  const b = (db.bookings || []).find((x) => Number(x.id) === Number(bookingId));
  if (!b) return;
  const loanSteps = ["", "Pemberkasan", "Diajukan", "Analisis", "SP3K", "Ditolak", "Akad"];
  form(
    `Kelola Deal · ${b.booking_code}`,
    field("Nama Deal (khusus Admin/Superadmin)", "deal_name", b.deal_name || "", "text", 'required maxlength="120"', "wide") +
      sel("Status Deal Pasca-Won", "deal_stage", optText(["Booked", "Sold", "Handover", "Cancelled"], b.deal_stage === "Pending Approval" ? "Booked" : b.deal_stage)) +
      field("Tambahan Pembayaran Masuk (Rp)", "add_paid", 0, "number", `min="0" max="${Math.max(0, b.price - b.paid_amount)}"`) +
      field("Bank KPR", "bank_name", b.bank_name || "", "text", 'maxlength="60"') +
      sel("Tahap KPR", "loan_status", optText(loanSteps, b.loan_status || "")) +
      field("Jatuh Tempo Berikutnya", "due_date", b.due_date || "", "date"),
    async (v) => {
      const res = await api(`/api/bookings/${bookingId}`, "PUT", v);
      if (res.booking) Object.assign(b, res.booking);
      if (res.unit) syncUnitInMemory(res.unit);
    },
    "Simpan Perubahan",
  );
}

function approvalsPage() {
  const all = db.bookings || [];
  const mine = pendingApprovalsForMe();
  const pendingAll = all.filter((b) => b.approval_status === "Pending");
  const history = all.filter((b) => b.approval_status !== "Pending");
  const list = apprTab === "mine" ? mine : apprTab === "all" ? pendingAll : history;
  const paged = paginate(list, 10, pageNum, "goPage");

  $("#body").innerHTML = `<div class="stack">
    <div class="tabs">
      <button type="button" class="${apprTab === "mine" ? "active" : ""}" onclick="apprTab='mine';pageNum=1;approvalsPage()">Menunggu Saya (${mine.length})</button>
      <button type="button" class="${apprTab === "all" ? "active" : ""}" onclick="apprTab='all';pageNum=1;approvalsPage()">Semua Pending (${pendingAll.length})</button>
      <button type="button" class="${apprTab === "done" ? "active" : ""}" onclick="apprTab='done';pageNum=1;approvalsPage()">Riwayat (${history.length})</button>
    </div>
    <section class="card">
      ${table(
        ["Kode & Unit", "Customer", "Payment Term", "Harga Unit", "Sales", "Lama Menunggu", "Status", "Aksi"],
        paged.slice.map((b) => {
          const ld = find(b.lead_id);
          const wh = hoursWaiting(b.stage_updated_at || b.submitted_at);
          const canAct = b.approval_status === "Pending" && (isSuperadmin || (isApprover && Number(approverStage) === Number(b.approval_stage)));
          return tr([
            `<b>${esc(b.unit_code)}</b><small>${esc(b.booking_code)}</small>`,
            esc(ld?.name || "Customer #" + b.lead_id),
            esc(b.deal_name),
            money(b.price),
            esc(picName(b.pic_index)),
            b.approval_status === "Pending" ? tag(`${wh} jam`, wh >= Number(db.settings?.approval_sla_hours || 18) ? "red" : "gold") : "—",
            bookingStatusBadge(b),
            `<div class="row-actions"><button class="btn mini" onclick="bookingDetailModal(${b.id})">Detail</button>${canAct ? `<button class="btn mini primary" onclick="decideBookingModal(${b.id})">Putuskan</button>` : ""}</div>`,
          ]);
        }),
      )}
      ${paged.html}
    </section>
  </div>`;
}
