function hoursWaiting(dtStr) {
  if (!dtStr) return 0;
  const ts = Date.parse(String(dtStr).replace(" ", "T"));
  return ts ? Math.max(0, Math.floor((Date.now() - ts) / 3600000)) : 0;
}

function bookingStatusBadge(b) {
  if (b.approval_status === "Won") return tag(`Won · ${b.deal_stage}`, "mint");
  if (b.approval_status === "Rejected") return tag("Ditolak", "red");
  if (b.approval_status === "Cancelled") return tag("Batal", "red");
  const stg = approverLabels[b.approval_stage] || `Tahap ${b.approval_stage}`;
  return tag(`${stg} (${b.approval_stage}/3)`, "gold");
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
        <select onchange="tab=+this.value;pageNum=1;sales()">${opts(["Semua booking", "Pending Approval", "Won / Aktif", "Ditolak", "Batal"], tab)}</select>
      </div>
      ${canCreate ? `<button class="btn primary" onclick="createBookingModal()">${icon("plus", 16)}Tambah</button>` : ""}
    </div>
    ${table(
      ["Kode & Unit", "Customer", "Skema Deal", "Sales", "Harga Unit", "Status", "Komisi"],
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
          <td>${money(b.price)}<small>Masuk ${money(b.paid_amount)}</small></td>
          <td>${bookingStatusBadge(b)}</td>
          <td><b>${money(comm)}</b><small>${b.approval_status === "Won" ? "Resmi" : "Estimasi"}</small></td>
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

  const termRadios = terms
    .map((t, i) => `<label class="radio-opt"><input type="radio" name="payment_term" value="${esc(t)}" ${i === 0 ? "checked" : ""} onchange="pickPayTerm(this.value)"><span>${esc(t)}</span></label>`)
    .join("");

  form(
    "Tambah Booking",
    `<div class="sec-title">Customer &amp; Unit</div>` +
      sel("Customer", "lead_id", leadList.map((x) => `<option value="${x.id}" ${Number(x.id) === Number(selLead.id) ? "selected" : ""}>${esc(x.name)} (${esc(x.phone)})</option>`).join(""), 'onchange="prefillCustomerIds(this.value)"') +
      sel("Unit Available", "unit_code", availUnits.map((u) => `<option value="${esc(u.code)}" ${u.code === selUnit.code ? "selected" : ""}>${esc(u.cluster_name || "Asoka")} · ${esc(u.code)} (${esc(u.unit_type)})</option>`).join(""), 'onchange="prefillBookPrice(this.value)"') +
      `<div id="multiUnitHint" class="wide" ${prevBooks.length ? "" : "hidden"}>${prevBooks.length ? `<div class="note">Booking ke-${prevBooks.length + 1} untuk customer ini · KTP, NPWP &amp; Email terisi otomatis.</div>` : ""}</div>` +
      `<div class="sec-title">Skema &amp; Nilai Transaksi</div>` +
      `<div class="wide"><label style="margin-bottom:6px">Payment Term</label><div class="radio-group grid">${termRadios}</div></div>` +
      field("Nama Deal", "deal_name", terms[0], "text", canCustomDeal ? 'maxlength="120"' : "readonly", "wide") +
      field(`Harga Unit (${db.settings?.price_includes_ppn ? "incl. PPN " + db.settings.ppn_rate_percent + "%" : "excl. PPN"})`, "price", selUnit.base_price || "", "number", 'required min="1"') +
      field("Booking Fee (Rp)", "booking_fee", db.settings?.default_booking_fee_rp || 5000000, "number", 'min="0"') +
      `<div class="sec-title">Identitas Konsumen</div>` +
      field("No. KTP", "ktp_no", selLead.ktp_no || "", "text", 'maxlength="32" placeholder="3174..."') +
      field("NPWP", "npwp_no", selLead.npwp_no || "", "text", 'maxlength="32" placeholder="09.xxx..."') +
      field("Email Customer", "email", selLead.email || "", "email", 'maxlength="150"', "wide") +
      `<div class="note wide">Unit berubah menjadi <b>Pending</b>. Alur persetujuan: <b>GM → CMO → Management (Won)</b>.</div>`,
    async (v) => {
      const res = await api("/api/bookings", "POST", v);
      if (res.booking) (db.bookings = db.bookings || []).unshift(res.booking);
      if (res.unit) syncUnitInMemory(res.unit);
      if (res.lead) {
        const idx = data().findIndex((x) => Number(x.id) === Number(res.lead.id));
        if (idx >= 0) data()[idx] = res.lead;
      }
    },
    "Simpan",
    "lg",
  );

  window.pickPayTerm = (t) => {
    const dn = $("#edit [name=deal_name]");
    if (dn) dn.value = t;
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
    if (hint) {
      hint.hidden = !cnt;
      hint.innerHTML = cnt ? `<div class="note">Booking ke-${cnt + 1} untuk customer ini · KTP, NPWP &amp; Email terisi otomatis.</div>` : "";
    }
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
  const latestByStage = (no) => apprs.filter((a) => Number(a.stage_no) === no).slice(-1)[0] || null;
  const stepRows = [
    { no: 0, title: "Submit", rec: latestByStage(0) },
    { no: 1, title: "GM · Tahap 1", rec: latestByStage(1) },
    { no: 2, title: "CMO · Tahap 2", rec: latestByStage(2) },
    { no: 3, title: "Management · Tahap 3", rec: latestByStage(3) },
  ];
  const decisionLabel = (dec) => {
    const k = String(dec || "").toLowerCase();
    if (k === "rejected") return "Ditolak";
    if (k === "approved") return "Disetujui";
    if (k === "submitted") return "Diajukan";
    return dec || "—";
  };
  const rejectedAtRow = stepRows.find((r) => String(r.rec?.decision || "").toLowerCase() === "rejected");
  const isBookingRejected = String(b.approval_status || "").toLowerCase() === "rejected" || Boolean(rejectedAtRow);

  const stepperHtml = `<div class="stepper">${stepRows.map((st) => {
    const decKey = String(st.rec?.decision || "").toLowerCase();
    const rej = decKey === "rejected";
    const done = Boolean(st.rec && !rej);
    const active = !isBookingRejected && b.approval_status === "Pending" && Number(b.approval_stage) === st.no;
    const stopped = isBookingRejected && !st.rec;
    const dotCls = rej ? "rej" : done ? "done" : active ? "active" : "";
    const meta = st.rec
      ? `${esc(st.rec.approver_name)} · ${esc(String(st.rec.decided_at || "").slice(0, 16))}${st.rec.note ? ` · “${esc(st.rec.note)}”` : ""}`
      : active ? `Sedang ditinjau · ${waitH} jam`
      : stopped ? "Dihentikan (pengajuan ditolak)"
      : "Menunggu tahap sebelumnya";
    const badgeHtml = st.rec
      ? tag(decisionLabel(st.rec.decision), rej ? "red" : "mint")
      : active ? tag("Ditinjau", "gold")
      : "";
    return `<div class="step-row"><span class="step-dot ${dotCls}"></span><div><b>${esc(st.title)} ${badgeHtml}</b><small>${meta}</small></div></div>`;
  }).join("")}</div>`;

  const isBookingFinal =
    isBookingRejected ||
    b.approval_status === "Cancelled" ||
    (b.approval_status === "Won" && ["Sold", "Handover"].includes(b.deal_stage));
  const canDecide = !isBookingRejected && b.approval_status === "Pending" && (isSuperadmin || (isApprover && Number(approverStage) === Number(b.approval_stage)));
  const canEditDeal = !isBookingFinal && b.approval_status === "Won" && b.deal_stage === "Booked" && (isAdmin || isSuperadmin);

  const statusText = b.approval_status === "Rejected" ? "Ditolak" : b.approval_status === "Cancelled" ? "Batal" : b.approval_status;
  const topBanner = !isBookingRejected && b.approval_status === "Pending"
    ? `<div class="${waitH >= slaH ? "inline-alert error" : "note"}" style="margin-bottom:14px">Menunggu <b>${esc(approverLabels[b.approval_stage] || "Approver")} (Tahap ${b.approval_stage}/3)</b> · ${waitH} jam.</div>`
    : !isBookingRejected && b.approval_status === "Won"
      ? `<div class="inline-alert" style="margin-bottom:14px"><span><b>WON</b> · Komisi: Closing ${money(comm.closingFee)} + Bonus ${money(comm.wonBonus)} = <b>${money(comm.total)}</b></span></div>`
      : `<div class="inline-alert error" style="margin-bottom:14px"><span>Status: <b>${esc(statusText)}</b> · Unit ${esc(b.unit_code)} kembali Available.</span></div>`;

  const info = `<div class="info-grid" style="margin-bottom:14px">
    <div class="info-item"><small>Unit &amp; Kode</small><b>${esc(b.unit_code)} · ${esc(b.booking_code)}</b></div>
    <div class="info-item"><small>Customer</small><b>${esc(ld?.name || "Customer #" + b.lead_id)}</b></div>
    <div class="info-item"><small>Skema Deal</small><b>${esc(b.deal_name)}</b></div>
    <div class="info-item"><small>Harga &amp; Terbayar</small><b>${money(b.price)} (${money(b.paid_amount)})</b></div>
    <div class="info-item"><small>KTP · NPWP</small><b>${esc(maskId(b.ktp_no, "ktp"))} · ${esc(maskId(b.npwp_no, "npwp"))}</b></div>
    <div class="info-item"><small>Sales · Tahap Unit</small><b>${esc(picName(b.pic_index))} · ${esc(b.deal_stage)}</b></div>
  </div>`;

  const footBtns =
    `<button class="btn mini" type="button" onclick="$('#modal').close()">Tutup</button>` +
    (canEditDeal ? `<button class="btn mini" type="button" onclick="adminEditBookingModal(${b.id})">Edit</button>` : "") +
    (canDecide ? `<button class="btn primary mini" type="button" onclick="decideBookingModal(${b.id})">Putuskan</button>` : "");

  popup(`${b.booking_code} · ${b.unit_code}`, topBanner + info + `<h3>Progres Approval</h3>` + stepperHtml, "lg", footBtns);
}

function decideBookingModal(bookingId) {
  const b = (db.bookings || []).find((x) => Number(x.id) === Number(bookingId));
  if (!b) return;
  const ld = find(b.lead_id);
  const prevApprs = (b.approvals || []).filter((a) => Number(a.stage_no) > 0);
  const stageName = approverLabels[b.approval_stage] || `Tahap ${b.approval_stage}`;

  const prevHtml = prevApprs.length
    ? prevApprs.map((a) => {
      const isRej = String(a.decision || "").toLowerCase() === "rejected";
      const dLabel = isRej ? "Ditolak" : "Disetujui";
      return `<div class="${isRej ? "inline-alert error" : "note"}" style="margin-bottom:8px">Tahap ${a.stage_no} · <b>${esc(a.stage_label)} ${dLabel}</b> (${esc(a.approver_name)}) · “${esc(a.note || "-")}”</div>`;
    }).join("")
    : '<div class="note" style="margin-bottom:12px">Pengajuan baru dari Sales · belum ada catatan tahap sebelumnya.</div>';

  const fuCount = (ld?.logs || []).length;
  const visCount = (db.appointments || []).filter((a) => Number(a.lead_id) === Number(b.lead_id) && a.visit_status === "Visited").length;

  const body = `<div class="info-grid" style="margin-bottom:12px">
      <div class="info-item"><small>Booking &amp; Unit</small><b>${esc(b.booking_code)} · ${esc(b.unit_code)}</b></div>
      <div class="info-item"><small>Customer</small><b>${esc(ld?.name || "-")}</b></div>
      <div class="info-item"><small>Payment Term</small><b>${esc(b.deal_name)}</b></div>
      <div class="info-item"><small>Harga Unit</small><b>${money(b.price)}</b></div>
      <div class="info-item"><small>Sales</small><b>${esc(picName(b.pic_index))}</b></div>
      <div class="info-item"><small>Riwayat Customer</small><b>${fuCount} aktivitas · ${visCount} visit</b></div>
    </div>
    ${prevHtml}
    <label>Catatan Approval (wajib diisi jika menolak)<textarea id="apprNote" rows="3" maxlength="500" placeholder="Tulis catatan untuk Sales dan tahap berikutnya"></textarea></label>
    <div id="apprErr" class="error"></div>`;

  const foot = `<button class="btn danger" type="button" onclick="submitDecision(${b.id},'reject')">Tolak</button><button class="btn" type="button" onclick="$('#modal').close()">Batal</button><button class="btn primary" type="button" onclick="submitDecision(${b.id},'approve')">Setujui</button>`;

  popup(`Approval · ${stageName} (${b.approval_stage}/3)`, body, "md", foot);
}

async function submitDecision(bookingId, decision) {
  const note = ($("#apprNote")?.value || "").trim();
  const errEl = $("#apprErr");
  if (decision === "reject" && !note) {
    if (errEl) errEl.textContent = "Catatan wajib diisi saat menolak pengajuan booking.";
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
  if (b.approval_status !== "Won" || b.deal_stage !== "Booked") {
    toast("Booking ini sudah final atau masih Pending sehingga tidak dapat diedit.", true);
    return;
  }
  const loanSteps = ["", "Pemberkasan", "Diajukan", "Analisis", "SP3K", "Ditolak", "Akad"];
  form(
    `Edit Deal · ${b.booking_code}`,
    `<div class="sec-title">Status &amp; Pembayaran</div>` +
      field("Nama Deal", "deal_name", b.deal_name || "", "text", 'required maxlength="120"', "wide") +
      sel("Status Deal", "deal_stage", optText(["Booked", "Sold", "Handover", "Cancelled"], b.deal_stage === "Pending Approval" ? "Booked" : b.deal_stage)) +
      field("Tambahan Pembayaran (Rp)", "add_paid", 0, "number", `min="0" max="${Math.max(0, b.price - b.paid_amount)}"`) +
      `<div class="sec-title">Proses KPR &amp; Jatuh Tempo</div>` +
      field("Bank KPR", "bank_name", b.bank_name || "", "text", 'maxlength="60"') +
      sel("Tahap KPR", "loan_status", optText(loanSteps, b.loan_status || "")) +
      field("Jatuh Tempo Berikutnya", "due_date", b.due_date || "", "date", "", "wide"),
    async (v) => {
      const res = await api(`/api/bookings/${bookingId}`, "PUT", v);
      if (res.booking) Object.assign(b, res.booking);
      if (res.unit) syncUnitInMemory(res.unit);
    },
    "Simpan",
    "md",
  );
}

function approvalsPage() {
  const all = db.bookings || [];
  const mine = pendingApprovalsForMe();
  const pendingAll = all.filter((b) => b.approval_status === "Pending");
  const history = all.filter((b) => b.approval_status !== "Pending");
  const list = apprTab === "mine" ? mine : apprTab === "all" ? pendingAll : history;
  const paged = paginate(list, 10, pageNum, "goPage");
  const slaH = Number(db.settings?.approval_sla_hours || 18);

  $("#body").innerHTML = `<section class="card">
    <div class="card-toolbar">
      <div class="tools">
        <select aria-label="Filter antrean approval" onchange="apprTab=this.value;pageNum=1;approvalsPage()">
          <option value="mine" ${apprTab === "mine" ? "selected" : ""}>Menunggu Saya (${mine.length})</option>
          <option value="all" ${apprTab === "all" ? "selected" : ""}>Semua Pending (${pendingAll.length})</option>
          <option value="done" ${apprTab === "done" ? "selected" : ""}>Riwayat (${history.length})</option>
        </select>
      </div>
    </div>
    ${table(
      ["Kode & Unit", "Customer", "Skema Deal", "Harga Unit", "Sales", "Durasi", "Status", "Aksi"],
      paged.slice.map((b) => {
        const ld = find(b.lead_id);
        const wh = hoursWaiting(b.stage_updated_at || b.submitted_at);
        const canAct = b.approval_status === "Pending" && (isSuperadmin || (isApprover && Number(approverStage) === Number(b.approval_stage)));
        const waitText = b.approval_status === "Pending"
          ? (wh >= slaH ? `<b class="danger">${wh} jam</b>` : `${wh} jam`)
          : "—";
        return tr([
          `<b>${esc(b.unit_code)}</b><small>${esc(b.booking_code)}</small>`,
          esc(ld?.name || "Customer #" + b.lead_id),
          esc(b.deal_name),
          money(b.price),
          esc(picName(b.pic_index)),
          waitText,
          bookingStatusBadge(b),
          `<div class="row-actions"><button class="btn mini" onclick="bookingDetailModal(${b.id})">Detail</button>${canAct ? `<button class="btn mini primary" onclick="decideBookingModal(${b.id})">Putuskan</button>` : ""}</div>`,
        ]);
      }),
    )}
    ${paged.html}
  </section>`;
}
