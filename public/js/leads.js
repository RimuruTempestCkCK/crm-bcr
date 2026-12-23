const searchBar = () =>
  `<div class="tools"><input type="search" placeholder="Cari nama, kontak, atau unit" aria-label="Cari customer" value="${esc(q)}" oninput="q=this.value;pageNum=1;rows()">${isSales ? "" : `<select aria-label="Sales" onchange="owner=+this.value;pageNum=1;rows()">${picOpts(owner, "Semua sales")}</select>`}<select aria-label="Status suhu" onchange="tempFilter=this.value;pageNum=1;rows()"><option value="">Semua status</option>${["Cold", "Warm", "Hot"].map((t) => `<option value="${t}" ${tempFilter === t ? "selected" : ""}>${t}</option>`).join("")}</select><select aria-label="Filter kepemilikan" onchange="lockFilter=this.value;pageNum=1;rows()"><option value="">Semua kepemilikan</option><option value="locked" ${lockFilter === "locked" ? "selected" : ""}>Terkunci</option><option value="unlocked" ${lockFilter === "unlocked" ? "selected" : ""}>Terbuka</option><option value="overdue" ${lockFilter === "overdue" ? "selected" : ""}>Belum FU &gt; ${db.settings?.followup_reminder_days || 2} hari</option><option value="aging" ${lockFilter === "aging" ? "selected" : ""}>Lead Aging (&ge; ${db.settings?.lead_aging_days || 7} hari)</option></select><select aria-label="Sumber" onchange="srcFilter=+this.value;pageNum=1;rows()">${opts(["Semua sumber", ...channels], srcFilter, -1)}</select></div>`;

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
  $("#body").innerHTML = `<section class="card"><div class="card-toolbar">${searchBar()}${canAdd ? `<button class="btn primary" onclick="add()">${icon("plus", 16)}Tambah</button>` : ""}</div><div id="rows"></div></section>`;
  rows();
}

function rows() {
  if (pg !== 1) return;
  let a = filterLeads(data().slice().reverse());
  const paged = paginate(a, 10, pageNum, "goPage");
  $("#rows").innerHTML =
    `<div class="sub summary">${a.length} customer · Klik baris untuk melihat detail &amp; riwayat.</div>` +
    table(
      ["Customer", "Status", "Pemilik", "Booking", "Aktivitas", "Aksi"],
      paged.slice.map((x) => {
        const bCount = (db.bookings || []).filter((b) => Number(b.lead_id) === Number(x.id)).length;
        const days = daysSinceActivity(x);
        const ownerCell = !x.is_locked
          ? `<span class="rise">Terbuka</span>`
          : `${esc(picName(x.pic))}${isLeadAging(x) ? `<small class="danger">Aging ${days} hari</small>` : ""}`;
        const quickBtn = !x.is_locked && isSales
          ? `<button class="btn mini primary" onclick="event.stopPropagation();claimLead(${x.id})">Ambil</button>`
          : isAdmin || isSuperadmin
            ? `<button class="btn mini" onclick="event.stopPropagation();ownershipModal(${x.id})">Lock</button>`
            : `<button class="btn mini" onclick="event.stopPropagation();followupModal(${x.id})">Follow-up</button>`;
        return tr([
          nm(x),
          tempTag(x.lead_temp || "Cold"),
          ownerCell,
          bCount ? `<b>${bCount} unit</b>` : "—",
          `${days === 0 ? "Hari ini" : days + " hari lalu"}<small>${esc(channels[x.src] || "Ads")}</small>`,
          `<div class="row-actions">${quickBtn}</div>`,
        ], x.id);
      }),
    ) + paged.html;
}

let phoneCheckTimer = null;
function add() {
  const srcRadios = channels.map((c, i) => `<label class="radio-opt"><input type="radio" name="src" value="${i}" ${i === 0 ? "checked" : ""}><span>${esc(c)}</span></label>`).join("");
  const autoBox = `<div class="wide info-grid"><div class="info-item"><small>Sales Penanggung Jawab</small><b>${isSales ? esc(cfg.user?.name || "Sales") : "Dipilih di bawah"}</b></div><div class="info-item"><small>Tanggal Input</small><b>${fmt(today, true)}</b></div></div>`;

  form(
    "Tambah Customer",
    `<div class="sec-title">Data Utama</div>` +
      field("Nama customer", "name", "", "text", 'required maxlength="80"') +
      `<label>Nomor WhatsApp<input name="phone" type="tel" required placeholder="0812 3456 7890" maxlength="20" oninput="liveCheckPhone(this.value)"></label>` +
      `<div id="phoneCheckBox" class="wide" hidden></div>` +
      `<div class="wide"><label style="margin-bottom:6px">Sumber Data</label><div class="radio-group grid">${srcRadios}</div></div>` +
      (isSales ? autoBox : `<div class="sec-title">Penugasan &amp; Catatan</div>` + sel("Sales PIC", "pic", picOpts(null)) + field("Anggaran (Rp)", "budget", "", "number", 'min="0" placeholder="Opsional"')) +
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
    "Simpan",
    "md",
  );
}

window.liveCheckPhone = (val) => {
  clearTimeout(phoneCheckTimer);
  const box = $("#phoneCheckBox");
  const btn = $("#edit button.primary");
  const clean = String(val || "").replace(/[\s()+-]/g, "").replace(/^0/, "62");
  if (!/^628\d{7,12}$/.test(clean)) {
    if (box) { box.innerHTML = ""; box.hidden = true; }
    if (btn) btn.disabled = false;
    return;
  }
  phoneCheckTimer = setTimeout(async () => {
    try {
      const res = await api(`/api/leads/check-phone?phone=${encodeURIComponent(clean)}`);
      if (!box) return;
      if (res.exists) {
        if (btn) btn.disabled = true;
        box.hidden = false;
        if (!res.is_locked && res.can_claim) {
          box.innerHTML = `<div class="note">Nomor terdaftar atas nama <b>${esc(res.lead_name)}</b> (status Terbuka). <button type="button" class="link" onclick="$('#modal').close();claimLead(${res.lead_id})">Ambil</button></div>`;
        } else {
          const tim = res.team_label ? ` (${esc(res.team_label)})` : "";
          box.innerHTML = `<div class="inline-alert error" style="margin:0"><span class="inline-alert-msg">Nomor sudah terkunci ke <b>${esc(res.owner_name)}</b>${tim} sejak ${esc(res.locked_since)}.</span></div>`;
        }
      } else {
        box.innerHTML = "";
        box.hidden = true;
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

  const headerInfo = `<div class="info-grid" style="margin-bottom:14px">
    <div class="info-item"><small>Kontak &amp; Sumber</small><b>${esc(x.phone)} · ${esc(channels[x.src] || "Ads")}</b></div>
    <div class="info-item"><small>Status &amp; Pemilik</small><b>${tempTag(x.lead_temp || "Cold")} &nbsp;${x.is_locked ? esc(picName(x.pic)) : "Terbuka"}</b></div>
    <div class="info-item"><small>Identitas (Tersamar)</small><b>KTP: ${esc(maskId(x.ktp_no, "ktp"))} · NPWP: ${esc(maskId(x.npwp_no, "npwp"))}</b></div>
    <div class="info-item"><small>Email · Masuk</small><b>${esc(x.email || "—")} · ${fmt(x.c, true)}</b></div>
  </div>`;

  const bookList = `<h3 style="margin-bottom:6px">Booking (${cBookings.length} unit)</h3><div class="list" style="margin-top:0;margin-bottom:14px">${
    cBookings.length
      ? cBookings.map((b) => {
          const stBadge = b.approval_status === "Won" ? tag("Won", "mint") : b.approval_status === "Rejected" ? tag("Ditolak", "red") : tag(`Tahap ${b.approval_stage}/3`, "gold");
          return `<button class="item" onclick="bookingDetailModal(${b.id})"><div class="name"><div><b>${esc(b.unit_code)} · ${esc(b.deal_name)}</b><small>${esc(b.booking_code)} · ${money(b.price)}</small></div></div>${stBadge}</button>`;
        }).join("")
      : '<div class="empty" style="padding:16px">Belum ada pengajuan booking.</div>'
  }</div>`;

  const logHtml = `<div class="log"><h3>Riwayat Aktivitas</h3><div class="log-list">${(x.logs || [])
    .slice()
    .reverse()
    .map((l) => {
      const att = l.attachment ? `<div><button type="button" class="link" onclick="previewAttachment('${esc(baseUrl + "/" + l.attachment)}','Lampiran Follow-up · ${esc(x.name)}','detail(${x.id})')">Lihat lampiran</button></div>` : "";
      return `<div class="log-item"><small>${fmt(l.d, true)}${l.actor ? " · " + esc(l.actor) : ""}</small>${esc(l.t)}${att}</div>`;
    })
    .join("")}</div></div>`;

  const hasActiveOrSoldBook = cBookings.some((b) => ["Pending", "Won"].includes(b.approval_status)) || (x.s >= 6 && x.s <= 8);
  const isOpenPoolSales = !x.is_locked && isSales;
  const footBtns = canAct
    ? isOpenPoolSales
      ? `<button class="btn" type="button" onclick="$('#modal').close()">Tutup</button><button class="btn primary mini" type="button" onclick="claimLead(${x.id});$('#modal').close()">Ambil Customer</button>`
      : `${(isAdmin || isSuperadmin) && !hasActiveOrSoldBook ? `<button class="btn danger mini" type="button" onclick="removeLead(${x.id})">Hapus</button>` : ""}${isAdmin || isSuperadmin ? `<button class="btn mini" type="button" onclick="ownershipModal(${x.id})">Lock</button>` : ""}<button class="btn mini" type="button" onclick="appointmentModal(${x.id})">Jadwal</button><button class="btn mini" type="button" onclick="followupModal(${x.id})">Follow-up</button><button class="btn primary mini" type="button" onclick="createBookingModal(${x.id})">Booking</button>`
    : `<button class="btn" type="button" onclick="$('#modal').close()">Tutup</button>`;

  popup(x.name, headerInfo + bookList + logHtml, "lg", footBtns);
}

function followupModal(leadId) {
  const x = find(leadId);
  if (!x) return;
  const curTemp = x.lead_temp || "Cold";
  const tempRadios = ["Cold", "Warm", "Hot"]
    .map((t) => `<label class="radio-opt"><input type="radio" name="lead_temp" value="${t}" ${curTemp === t ? "checked" : ""} onchange="selectTempPill(this.value)"><span>${t}</span></label>`)
    .join("");
  const hasAppt = leadHasAppointment(leadId);

  form(
    `Follow-up · ${x.name}`,
    `<div class="wide"><label style="margin-bottom:6px">Status Customer</label><div class="radio-group grid">${tempRadios}</div></div>` +
      area("Catatan follow-up", "note", "required") +
      `<label class="wide">Lampiran Screenshot WA / Foto (opsional)<input type="file" name="attachment" accept="image/*"></label>` +
      `<div id="hotApptHint" class="wide" ${curTemp === "Hot" && !hasAppt ? "" : "hidden"}>${curTemp === "Hot" && !hasAppt ? '<div class="note">Customer Hot belum punya jadwal. Anda akan diarahkan membuat jadwal setelah simpan.</div>' : ""}</div>` +
      `<div class="sub wide">Tercatat sebagai riwayat permanen oleh <b>${esc(cfg.user?.name || "User")}</b>.</div>`,
    async (v, formEl) => {
      const fd = new FormData(formEl);
      const res = await api(`/api/leads/${leadId}/followup`, "POST", fd);
      if (res.lead) Object.assign(x, res.lead);
      if (v.lead_temp === "Hot" && !leadHasAppointment(leadId)) {
        setTimeout(() => appointmentModal(leadId), 200);
      }
    },
    "Simpan",
    "md",
  );
  window.selectTempPill = (t) => {
    const hint = $("#hotApptHint");
    if (hint) {
      const show = t === "Hot" && !hasAppt;
      hint.hidden = !show;
      hint.innerHTML = show ? '<div class="note">Customer Hot belum punya jadwal. Anda akan diarahkan membuat jadwal setelah simpan.</div>' : "";
    }
  };
}

function ownershipModal(leadId) {
  const x = find(leadId);
  if (!x) return;
  const dupLog = (db.lockLogs || []).find((l) => Number(l.lead_id) === Number(leadId) && l.event_type === "duplicate_attempt");
  const days = daysSinceActivity(x);
  const ctx = `<div class="wide info-grid">
    <div class="info-item"><small>Pemilik Saat Ini</small><b>${x.is_locked ? esc(picName(x.pic)) : "Terbuka"}</b></div>
    <div class="info-item"><small>Terkunci Sejak</small><b>${esc(String(x.locked_at || iso(x.c)).slice(0, 10))}</b></div>
    <div class="info-item"><small>Aktivitas Terakhir</small><b>${days} hari lalu ${isLeadAging(x) ? "· Aging" : ""}</b></div>
    <div class="info-item"><small>Percobaan Duplikat</small><b>${dupLog ? `${esc(dupLog.attempted_by_name)} · ${esc(String(dupLog.created_at || "").slice(0, 10))}` : "Belum ada"}</b></div>
  </div>`;

  form(
    `Kelola Lock · ${x.name}`,
    ctx +
      sel(
        "Tindakan",
        "action",
        x.is_locked
          ? `<option value="transfer">Pindahkan ke Sales lain</option><option value="unlock">Buka lock (bebas diambil Sales)</option>`
          : `<option value="transfer">Kunci / Tetapkan ke Sales</option>`,
        'onchange="toggleTransferPic(this.value)"',
        "wide",
      ) +
      `<div id="transferPicWrap" class="wide">${sel("Sales Tujuan", "pic_index", picOpts(x.pic))}</div>` +
      area("Alasan (wajib tercatat di audit)", "reason", "required"),
    async (v) => {
      const res = await api(`/api/leads/${leadId}/ownership`, "POST", {
        action: v.action,
        pic_index: v.pic_index != null ? +v.pic_index : x.pic,
        reason: (v.reason || "").trim(),
      });
      if (res.lead) Object.assign(x, res.lead);
      if (Array.isArray(res.lockLogs)) db.lockLogs = res.lockLogs;
    },
    "Simpan",
    "md",
  );
  window.toggleTransferPic = (val) => {
    const el = $("#transferPicWrap");
    if (el) el.hidden = val !== "transfer";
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
  }, "Hapus");
}
