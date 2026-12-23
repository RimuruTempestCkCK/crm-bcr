const unitNames = ["Tersedia", "Pending Booking", "Booking", "Terjual", "Serah terima"];
const unitLabels = ["Available", "Pending", "Booked", "Sold", "BAST"];

function activeBookingForUnit(code) {
  return (db.bookings || []).find((b) => b.unit_code === code && ["Pending", "Won"].includes(b.approval_status));
}

function occupant(u) {
  return data().find((x) => hasDeal(x) && x.unit === u);
}

function unitStageOf(uObj) {
  const bk = activeBookingForUnit(uObj.code);
  if (bk) {
    if (bk.approval_status === "Pending") return 1;
    if (bk.deal_stage === "Handover") return 4;
    if (bk.deal_stage === "Sold") return 3;
    return 2;
  }
  const idx = unitNames.indexOf(uObj.status);
  return idx >= 0 ? idx : 0;
}

function isUnitAvailable(code) {
  if (activeBookingForUnit(code)) return false;
  if (!db.unitList.length) return true;
  const uObj = db.unitList.find((u) => u.code === code);
  return uObj ? unitStageOf(uObj) === 0 : false;
}

function syncUnitInMemory(unitRow) {
  if (!unitRow || !unitRow.code) return;
  const idx = db.unitList.findIndex((u) => u.code === unitRow.code || Number(u.id) === Number(unitRow.id));
  if (idx >= 0) db.unitList[idx] = { ...db.unitList[idx], ...unitRow };
}

function inventory() {
  const canEditUnit = isAdmin || isSuperadmin;
  const rawList = db.unitList.length
    ? db.unitList
    : units.map((u, idx) => ({
        id: idx + 1, code: u, project_name: "Bumi Citra Regency", cluster_name: "Asoka",
        block: u[0], unit_type: "45/90", land_area: 90, building_area: 45,
        base_price: db.settings?.default_unit_base_price_rp || 1215000000, status: "Tersedia", notes: "",
      }));
  const all = rawList.map((uObj) => ({ ...uObj, s: unitStageOf(uObj) }));
  const clusters = [...new Set(all.map((x) => x.cluster_name || "Asoka"))].sort();
  const blocks = [...new Set(all.map((x) => x.block))].sort();
  const filtered = all.filter(
    (x) =>
      (!unitCluster || (x.cluster_name || "Asoka") === unitCluster) &&
      (!unitBlock || x.block === unitBlock) &&
      (!unitStatus || unitNames[x.s] === unitStatus) &&
      `${x.code} ${x.cluster_name || ""} ${x.unit_type} ${x.notes || ""}`.toLowerCase().includes(q.trim().toLowerCase()),
  );
  const paged = paginate(filtered, 40, pageNum, "goPage");
  const clsArr = ["st-avail", "st-pend", "st-book", "st-sold", "st-sold"];

  $("#body").innerHTML = `<div class="stack"><section class="card">
    <div class="card-toolbar">
      <div class="tools">
        <input type="search" placeholder="Cari kode unit, cluster, atau tipe" value="${esc(q)}" oninput="q=this.value;pageNum=1;keepFocus(inventory)">
        <select onchange="unitCluster=this.value;pageNum=1;inventory()"><option value="">Semua cluster</option>${clusters.map((c) => `<option value="${esc(c)}" ${unitCluster === c ? "selected" : ""}>Cluster ${esc(c)}</option>`).join("")}</select>
        <select onchange="unitBlock=this.value;pageNum=1;inventory()"><option value="">Semua blok</option>${blocks.map((b) => `<option value="${esc(b)}" ${unitBlock === b ? "selected" : ""}>Blok ${esc(b)}</option>`).join("")}</select>
        <select onchange="unitStatus=this.value;pageNum=1;inventory()"><option value="">Semua (${all.length})</option>${unitNames.map((n, i) => `<option value="${esc(n)}" ${unitStatus === n ? "selected" : ""}>${esc(unitLabels[i])} (${all.filter((x) => x.s === i).length})</option>`).join("")}</select>
      </div>
      ${canEditUnit ? `<button class="btn primary" onclick="unitForm()">${icon("plus", 16)}Tambah</button>` : ""}
    </div>
    <div class="units">${paged.slice.map((x) => `<button type="button" title="${esc(x.cluster_name || "Asoka")} · Tipe ${esc(x.unit_type)} · LT ${x.land_area || 90}m² / LB ${x.building_area || 45}m² · ${money(x.base_price)}" onclick="unitAction(${x.id},'${esc(x.code)}')" class="unit ${clsArr[x.s]}"><span>${esc(x.code)}</span><small>${esc(x.unit_type)} · ${unitLabels[x.s]}</small></button>`).join("") || '<div class="empty">Tidak ada unit untuk filter ini.</div>'}</div>
    ${paged.html}
  </section></div>`;
}

function unitAction(id, code) {
  const u = db.unitList.find((x) => Number(x.id) === Number(id) || x.code === code);
  const bk = activeBookingForUnit(code);
  const s = u ? unitStageOf(u) : 0;
  const canEditUnit = isAdmin || isSuperadmin;
  const canBook = isSales || isAdmin || isSuperadmin;

  const infoHtml = `<div class="info-grid" style="margin-bottom:14px">
    <div class="info-item"><small>Project &amp; Cluster</small><b>${esc(u?.project_name || "Bumi Citra Regency")} · ${esc(u?.cluster_name || "Asoka")}</b></div>
    <div class="info-item"><small>Blok &amp; Kode</small><b>Blok ${esc(u?.block || code[0])} · ${esc(code)}</b></div>
    <div class="info-item"><small>Tipe · LT · LB</small><b>${esc(u?.unit_type || "45/90")} · ${u?.land_area || 90} m² · ${u?.building_area || 45} m²</b></div>
    <div class="info-item"><small>Harga Master</small><b>${money(u?.base_price || 1215000000)}</b></div>
    <div class="info-item"><small>Status</small><b>${tag(unitLabels[s], ["mint", "gold", "blue", "", ""][s])}</b></div>
    <div class="info-item"><small>Catatan</small><b>${esc(u?.notes || "—")}</b></div>
  </div>`;

  let extra = "";
  if (bk) {
    const ld = find(bk.lead_id);
    extra = `<h3 style="margin-top:4px">Booking Aktif</h3><div class="list"><button class="item" onclick="bookingDetailModal(${bk.id})"><div><b>${esc(bk.booking_code)} · ${esc(ld?.name || "Customer")}</b><small>${esc(bk.deal_name)} · ${money(bk.price)}</small></div>${tag(bk.approval_status === "Pending" ? `Tahap ${bk.approval_stage}/3` : bk.approval_status, bk.approval_status === "Won" ? "mint" : "gold")}</button></div>`;
  } else if (s !== 0) {
    extra = `<p class="note">Unit berstatus <b>${esc(unitLabels[s])}</b> dan tidak tersedia untuk booking baru.</p>`;
  }

  const isLockedSold = s >= 3;
  const footBtns =
    (canEditUnit && !bk && s === 0 ? `<button class="btn danger mini" type="button" onclick="deleteUnit(${u ? u.id : id},'${esc(code)}')">Hapus</button>` : "") +
    `<button class="btn mini" type="button" onclick="$('#modal').close()">Tutup</button>` +
    (canEditUnit && !isLockedSold ? `<button class="btn mini" type="button" onclick="unitForm(${u ? u.id : id})">Edit</button>` : "") +
    (!bk && s === 0 && canBook ? `<button class="btn primary mini" type="button" onclick="createBookingModal(null,'${esc(code)}')">Booking</button>` : "");

  popup(`Unit ${code}`, infoHtml + extra, "md", footBtns);
}

function unitForm(id = null) {
  const u = id ? db.unitList.find((x) => Number(x.id) === Number(id)) : null;
  if (u && unitStageOf(u) >= 3) {
    toast("Unit yang sudah Sold tidak dapat diedit lagi.", true);
    return;
  }
  const defPrice = db.settings?.default_unit_base_price_rp || 1215000000;
  form(
    u ? `Edit Unit ${u.code}` : "Tambah Unit",
    `<div class="sec-title">Identitas Unit</div>` +
      field("Kode unit", "code", u?.code || "", "text", `required maxlength="20" ${u ? "readonly" : 'placeholder="Contoh: A-21"'}`) +
      field("Cluster", "cluster_name", u?.cluster_name || "Asoka", "text", 'required maxlength="60"') +
      field("Blok", "block", u?.block || "A", "text", 'required maxlength="10"') +
      sel("Status", "status", optText(unitNames, u?.status || "Tersedia")) +
      `<div class="sec-title">Spesifikasi &amp; Harga</div>` +
      field("Tipe unit", "unit_type", u?.unit_type || "45/90", "text", 'required maxlength="50"') +
      field("Harga jual master (Rp)", "base_price", u?.base_price ?? defPrice, "number", 'required min="0"') +
      field("Luas Tanah (m²)", "land_area", u?.land_area ?? 90, "number", 'required min="1"') +
      field("Luas Bangunan (m²)", "building_area", u?.building_area ?? 45, "number", 'required min="1"') +
      field("Catatan", "notes", u?.notes || "", "text", 'maxlength="255"', "wide"),
    async (v) => {
      if (u) {
        const res = await api(`/api/units/${u.id}`, "PUT", v);
        if (res.unit) Object.assign(u, res.unit);
      } else {
        const res = await api("/api/units", "POST", v);
        if (res.unit) {
          db.unitList.push(res.unit);
          units = db.unitList.map((x) => x.code);
        }
      }
    },
    "Simpan",
    "lg",
  );
}

function deleteUnit(id, code) {
  confirmPopup(`Hapus unit ${code}?`, `Unit ${code} akan dihapus permanen dari Master Stock.`, async () => {
    await api(`/api/units/${id}`, "DELETE");
    db.unitList = db.unitList.filter((x) => Number(x.id) !== Number(id));
    units = db.unitList.map((x) => x.code);
    inventory();
    toast(`Unit ${code} dihapus.`);
  }, "Hapus");
}
