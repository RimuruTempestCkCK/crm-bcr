const searchBar = () =>
  `<div class="tools"><input type="search" placeholder="Cari nama, kontak, atau unit" aria-label="Cari customer" value="${esc(q)}" oninput="q=this.value;pageNum=1;rows()">${isSales ? "" : `<select aria-label="Sales" onchange="owner=+this.value;pageNum=1;rows()">${picOpts(owner, "Semua sales")}</select>`}<select aria-label="Status suhu" onchange="tempFilter=this.value;pageNum=1;rows()"><option value="">Semua status</option>${["Cold", "Warm", "Hot"].map((t) => `<option value="${t}" ${tempFilter === t ? "selected" : ""}>${t}</option>`).join("")}</select><select aria-label="Filter lock/aging" onchange="lockFilter=this.value;pageNum=1;rows()"><option value="">Semua kepemilikan</option><option value="locked" ${lockFilter === "locked" ? "selected" : ""}>Terkunci</option><option value="unlocked" ${lockFilter === "unlocked" ? "selected" : ""}>Terbuka (Unassigned)</option><option value="overdue" ${lockFilter === "overdue" ? "selected" : ""}>Belum FU &gt; ${db.settings?.followup_reminder_days || 2} hari</option><option value="aging" ${lockFilter === "aging" ? "selected" : ""}>Lead Aging (&ge; ${db.settings?.lead_aging_days || 7} hari)</option></select><select aria-label="Sumber" onchange="srcFilter=+this.value;pageNum=1;rows()">${opts(["Semua sumber", ...channels], srcFilter, -1)}</select></div>`;

function filterLeads(a) {
  return a.filter(
    (x) =>
      (owner === -1 || x.pic === owner) &&
      (!tempFilter || (x.lead_temp || "Cold") === tempFilter) &&
      (!lockFilter ||
        (lockFilter === "locked" ? x.is_locked :
         lockFilter === "unlocked" ? !x.is_locked :
         lockFilter === "overdue" ? isFollowupOverdue(x) :
         lockFilter === "aging" ? isLeadAging(x) : true)) &&
      (srcFilter === -1 || srcFilter === x.src) &&
      `${x.phone} ${x.unit || ""} ${x.name}`.toLowerCase().includes(q.trim().toLowerCase()),
  );
}

const nm = (x) =>
  `<button class="link" onclick="event.stopPropagation();detail(${x.id})">${esc(x.name)}</button><small>${esc(x.phone)}</small>`;

function prospects() {
  const canAdd = isSales || isAdmin || isSuperadmin;
  $("#body").innerHTML = `<section class="card"><div class="card-toolbar">${searchBar()}${canAdd ? `<button class="btn primary" onclick="add()">${icon("plus", 18)}Input Customer</button>` : ""}</div><div id="rows"></div></section>`;
  rows();
}

function rows() {
  if (pg !== 1) return;
  let a = filterLeads(data().slice().reverse());
  const paged = paginate(a, 10, pageNum, "goPage");
  $("#rows").innerHTML =
    `<div class="sub summary">${a.length} customer · Klik nama untuk membuka detail, multi-unit booking, &amp; riwayat.</div>` +
    table(
      ["Customer", "Status", "Kepemilikan / Lock", "Booking", "Aktivitas Terakhir", "Aksi"],
      paged.slice.map((x) => {
        const bCount = (db.bookings || []).filter((b) => Number(b.lead_id) === Number(x.id)).length;
        const days = daysSinceActivity(x);
        const lockBadge = !x.is_locked
          ? tag("Terbuka", "mint")
          : `${esc(picName(x.pic))} ${isLeadAging(x) ? tag(`${days}h Aging`, "red") : ""}`;
        const quickBtn = !x.is_locked && isSales
          ? `<button class="btn mini primary" onclick="event.stopPropagation();claimLead(${x.id})">Ambil</button>`
          : isAdmin || isSuperadmin
            ? `<button class="btn mini" onclick="event.stopPropagation();ownershipModal(${x.id})">Lock</button>`
            : `<button class="btn mini" onclick="event.stopPropagation();followupModal(${x.id})">+ FU</button>`;
        return tr([
          nm(x),
          tempTag(x.lead_temp || "Cold"),
          lockBadge,
          bCount ? tag(`${bCount} unit`, "gold") : "—",
          `${days === 0 ? "Hari ini" : days + " hari lalu"}<small>${esc(channels[x.src] || "Ads")}</small>`,
          `<div class="row-actions">${quickBtn}</div>`,
        ], x.id);
      }),
    ) + paged.html;
}

let phoneCheckTimer = null;
function add() {
  const srcPills = channels.map((c, i) => `<button type="button" class="pill-btn${i === 0 ? " on" : ""}" data-src-pill="${i}" onclick="selectSrcPill(${i})">${esc(c)}</button>`).join("");
  const autoBox = `<div class="wide info-grid"><div class="info-item"><small>Assigned Sales</small><b>${isSales ? esc(cfg.user?.name || "Sales") : "Dipilih di bawah"}</b></div><div class="info-item"><small>Waktu Input</small><b>${fmt(today, true)}</b></div></div>`;

  form(
    "Input Customer Baru",
    field("Nama customer", "name", "", "text", 'required maxlength="80"', "wide") +
      `<label class="wide">Nomor HP / WhatsApp<input name="phone" type="tel" required placeholder="0812 3456 7890" maxlength="20" oninput="liveCheckPhone(this.value)"></label>` +
      `<div id="phoneCheckBox" class="wide"></div>` +
      `<div class="wide"><small style="font-weight:700;margin-bottom:6px">Data source</small><input type="hidden" name="src" value="0"><div class="pill-group">${srcPills}</div></div>` +
      (isSales ? autoBox : sel("Sales Penanggung Jawab", "pic", picOpts(null)) + field("Anggaran (Rp)", "budget", "", "number", 'min="0" placeholder="Opsional"')) +
      area("Catatan awal (opsional)", "note"),
    async (v) => {
      let phone = v.phone.replace(/[\s()+-]/g, "").replace(/^0/, "62");
      if (!/^628\d{7,12}$/.test(phone)) return "Isi nomor seluler dengan awalan 08 atau +628.";
      if (!v.name.trim()) return "Nama customer wajib diisi.";
      const res = await api("/api/leads", "POST", {
        name: v.name.trim(),
        phone,
        src: +v.src,
        pic: isSales ? (salesPicIndex ?? 0) : +v.pic,
        budget: +v.budget || 0,
        note: (v.note || "").trim(),
      });
      if (res.lead) data().push(res.lead);
    },
    "Simpan Customer",
  );
}

window.selectSrcPill = (idx) => {
  const inp = $("#edit [name=src]");
  if (inp) inp.value = String(idx);
  document.querySelectorAll("[data-src-pill]").forEach((b) => b.classList.toggle("on", Number(b.dataset.srcPill) === idx));
};

window.liveCheckPhone = (val) => {
  clearTimeout(phoneCheckTimer);
  const box = $("#phoneCheckBox");
  const btn = $("#edit button.primary");
  const clean = String(val || "").replace(/[\s()+-]/g, "").replace(/^0/, "62");
  if (!/^628\d{7,12}$/.test(clean)) {
    if (box) box.innerHTML = "";
    if (btn) btn.disabled = false;
    return;
  }
  phoneCheckTimer = setTimeout(async () => {
    try {
      const res = await api(`/api/leads/check-phone?phone=${encodeURIComponent(clean)}`);
      if (!box) return;
      if (res.exists) {
        if (btn) btn.disabled = true;
        if (!res.is_locked && res.can_claim) {
          box.innerHTML = `<div class="note">Nomor sudah terdaftar atas nama <b>${esc(res.lead_name)}</b> dan statusnya <b>Terbuka (Unlocked)</b>. <button type="button" class="link" onclick="$('#modal').close();claimLead(${res.lead_id})">Ambil Customer Ini</button></div>`;
        } else {
          const tim = res.team_label ? ` (${esc(res.team_label)})` : "";
          box.innerHTML = `<div class="inline-alert error" style="margin:0"><span class="inline-alert-msg">Nomor sudah terdaftar. Terkunci ke <b>${esc(res.owner_name)}</b>${tim} sejak ${esc(res.locked_since)}. Kamu tidak bisa mengambil alih customer ini.</span></div>`;
        }
      } else {
        box.innerHTML = "";
        if (btn) btn.disabled = false;
      }
    } catch {}
  }, 320);
};

async function claimLead(id) {
  try {
    const res = await api(`/api/leads/${id}/ownership`, "POST", { action: "claim" });
    if (res.lead) {
      const idx = data().findIndex((x) => Number(x.id) === Number(id));
      if (idx >= 0) data()[idx] = res.lead;
    }
    render();
    toast("Customer berhasil diambil dan dikunci ke akun Anda.");
  } catch (err) {
    toast(err.message || "Gagal mengambil customer.", true);
  }
}

function detail(id, uid = "") {
  const x = find(id);
  if (!x) return;
  if (uid) {
    createBookingModal(id, uid);
    return;
  }
  const cBookings = (db.bookings || []).filter((b) => Number(b.lead_id) === Number(x.id));
  const canAct = isSales || isAdmin || isSuperadmin;
  const actionBtns = canAct
    ? `<div class="actions" style="justify-content:flex-start;margin:0 0 16px">
        ${!x.is_locked && isSales ? `<button class="btn primary mini" onclick="claimLead(${x.id});$('#modal').close()">Ambil Customer</button>` : ""}
        <button class="btn mini" onclick="followupModal(${x.id})">Follow-up</button>
        <button class="btn mini" onclick="appointmentModal(${x.id})">Appointment</button>
        <button class="btn primary mini" onclick="createBookingModal(${x.id})">Create Deal</button>
        ${isAdmin || isSuperadmin ? `<button class="btn mini" onclick="ownershipModal(${x.id})">Kelola Lock</button>` : ""}
        ${isAdmin || isSuperadmin ? `<button class="btn danger mini" onclick="removeLead(${x.id})">Hapus</button>` : ""}
      </div>`
    : "";

  const headerInfo = `<div class="info-grid" style="margin-bottom:14px">
    <div class="info-item"><small>Kontak &amp; Sumber</small><b>${esc(x.phone)} · ${esc(channels[x.src] || "Ads")}</b></div>
    <div class="info-item"><small>Status &amp; Lock</small><b>${tempTag(x.lead_temp || "Cold")} ${x.is_locked ? tag("Terkunci: " + picName(x.pic), "mint") : tag("Terbuka", "gold")}</b></div>
    <div class="info-item"><small>Identitas (Tersamar)</small><b>KTP: ${esc(maskId(x.ktp_no, "ktp"))} · NPWP: ${esc(maskId(x.npwp_no, "npwp"))}</b></div>
    <div class="info-item"><small>Email · Masuk</small><b>${esc(x.email || "—")} · ${fmt(x.c, true)}</b></div>
  </div>`;

  const bookList = `<h3 style="margin-bottom:8px">Booking · ${cBookings.length} unit</h3><div class="list" style="margin-top:0;margin-bottom:16px">${
    cBookings.length
      ? cBookings.map((b) => {
          const stBadge = b.approval_status === "Won" ? tag("Won", "mint") : b.approval_status === "Rejected" ? tag("Rejected", "red") : tag(`Tahap ${b.approval_stage}/3`, "gold");
          return `<button class="item" onclick="bookingDetailModal(${b.id})"><div class="name"><div><b>${esc(b.unit_code)} · ${esc(b.deal_name)}</b><small>${esc(b.booking_code)} · ${money(b.price)}</small></div></div>${stBadge}</button>`;
        }).join("")
      : '<div class="empty" style="padding:18px">Belum ada pengajuan booking untuk customer ini.</div>'
  }</div>`;

  const logHtml = `<div class="log"><h3>Riwayat Aktivitas (Immutable)</h3><div class="log-list">${(x.logs || [])
    .slice()
    .reverse()
    .map((l) => {
      const att = l.attachment ? `<div><a class="link" target="_blank" href="${esc(baseUrl + "/" + l.attachment)}">Lihat lampiran foto/SS</a></div>` : "";
      return `<div class="log-item"><small>${fmt(l.d, true)}${l.actor ? " · oleh " + esc(l.actor) : ""}</small>${esc(l.t)}${att}</div>`;
    })
    .join("")}</div></div>`;

  popup(x.name, headerInfo + actionBtns + bookList + logHtml);
}

function followupModal(leadId) {
  const x = find(leadId);
  if (!x) return;
  const curTemp = x.lead_temp || "Cold";
  const tempPills = ["Cold", "Warm", "Hot"]
    .map((t) => `<button type="button" class="pill-btn${curTemp === t ? " on" : ""}" data-temp-pill="${t}" onclick="selectTempPill('${t}')">${t}</button>`)
    .join("");
  const hasAppt = leadHasAppointment(leadId);

  form(
    `Follow-up · ${x.name}`,
    `<div class="wide"><small style="font-weight:700;margin-bottom:6px">Status Customer</small><input type="hidden" name="lead_temp" value="${esc(curTemp)}"><div class="pill-group">${tempPills}</div></div>` +
      area("Catatan follow-up", "note", "required") +
      `<label class="wide">Lampiran Screenshot WA / Foto (opsional)<input type="file" name="attachment" accept="image/*"></label>` +
      `<div id="hotApptHint" class="wide">${curTemp === "Hot" && !hasAppt ? '<div class="note">Customer Hot belum punya appointment. Anda akan diarahkan membuat appointment setelah simpan.</div>' : ""}</div>` +
      `<div class="sub wide">Disimpan sebagai history baru oleh <b>${esc(cfg.user?.name || "User")}</b>. Riwayat sebelumnya tidak berubah.</div>`,
    async (v, formEl) => {
      const fd = new FormData(formEl);
      const res = await api(`/api/leads/${leadId}/followup`, "POST", fd);
      if (res.lead) Object.assign(x, res.lead);
      if (v.lead_temp === "Hot" && !leadHasAppointment(leadId)) {
        setTimeout(() => appointmentModal(leadId), 200);
      }
    },
    "Simpan Follow-up",
  );
  window.selectTempPill = (t) => {
    const inp = $("#edit [name=lead_temp]");
    if (inp) inp.value = t;
    document.querySelectorAll("[data-temp-pill]").forEach((b) => b.classList.toggle("on", b.dataset.tempPill === t));
    const hint = $("#hotApptHint");
    if (hint) hint.innerHTML = t === "Hot" && !hasAppt ? '<div class="note">Customer Hot belum punya appointment. Anda akan diarahkan membuat appointment setelah simpan.</div>' : "";
  };
}

function ownershipModal(leadId) {
  const x = find(leadId);
  if (!x) return;
  const dupLog = (db.lockLogs || []).find((l) => Number(l.lead_id) === Number(leadId) && l.event_type === "duplicate_attempt");
  const days = daysSinceActivity(x);
  const ctx = `<div class="wide info-grid">
    <div class="info-item"><small>Pemilik Saat Ini</small><b>${x.is_locked ? esc(picName(x.pic)) : "Terbuka (Tanpa pemilik)"}</b></div>
    <div class="info-item"><small>Terkunci Sejak</small><b>${esc(String(x.locked_at || iso(x.c)).slice(0, 10))}</b></div>
    <div class="info-item"><small>Aktivitas Terakhir</small><b>${days} hari lalu ${isLeadAging(x) ? "· Lead Aging" : ""}</b></div>
    <div class="info-item"><small>Percobaan Input Lain</small><b>${dupLog ? `${esc(dupLog.attempted_by_name)} · ${esc(String(dupLog.created_at || "").slice(0, 10))}` : "Belum ada"}</b></div>
  </div>`;

  form(
    `Ownership Lead · ${x.name}`,
    ctx +
      sel("Tindakan Admin", "action", `<option value="transfer">Pindahkan ke Sales lain</option><option value="unlock">Buka lock (bebas diambil Sales)</option>`, 'onchange="toggleTransferPic(this.value)"', "wide") +
      `<div id="transferPicWrap" class="wide">${sel("Sales Tujuan", "pic_index", picOpts(x.pic))}</div>` +
      area("Alasan (wajib dicatat di audit trail)", "reason", "required"),
    async (v) => {
      const res = await api(`/api/leads/${leadId}/ownership`, "POST", {
        action: v.action,
        pic_index: v.pic_index != null ? +v.pic_index : x.pic,
        reason: (v.reason || "").trim(),
      });
      if (res.lead) Object.assign(x, res.lead);
      if (Array.isArray(res.lockLogs)) db.lockLogs = res.lockLogs;
    },
    "Simpan Perubahan",
  );
  window.toggleTransferPic = (val) => {
    const el = $("#transferPicWrap");
    if (el) el.style.display = val === "transfer" ? "block" : "none";
  };
}

function removeLead(id) {
  const lead = find(id);
  confirmPopup("Hapus customer?", `Customer "${lead?.name || ""}" beserta riwayat aktivitasnya akan dihapus permanen.`, async () => {
    const res = await api(`/api/leads/${id}`, "DELETE");
    db.leads = db.leads.filter((x) => Number(x.id) !== Number(id));
    if (res.unit) syncUnitInMemory(res.unit);
    render();
    toast("Customer dihapus.");
  });
}
