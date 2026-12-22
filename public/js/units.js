const unitNames = ["Tersedia", "Booking", "Terjual", "Serah terima"];
function occupant(u) {
  return data().find((x) => hasDeal(x) && x.unit === u);
}
function unitStageOf(uObj) {
  const p = occupant(uObj.code);
  return p ? p.s - 5 : Math.max(0, unitNames.indexOf(uObj.status));
}
function isUnitAvailable(code) {
  if (occupant(code)) return false;
  if (!db.unitList.length) return true;
  const uObj = db.unitList.find((u) => u.code === code);
  return uObj ? unitStageOf(uObj) === 0 : false;
}
function syncUnitInMemory(unitRow) {
  if (!unitRow || !unitRow.code) return;
  const idx = db.unitList.findIndex(
    (u) => u.code === unitRow.code || Number(u.id) === Number(unitRow.id),
  );
  if (idx >= 0) db.unitList[idx] = { ...db.unitList[idx], ...unitRow };
}
function inventory() {
  const names = unitNames;
  const rawList = db.unitList.length
    ? db.unitList
    : units.map((u, idx) => ({
        id: idx + 1,
        code: u,
        block: u[0],
        unit_type: "72/66",
        base_price: 900000000,
        status: "Tersedia",
        notes: "",
      }));
  const all = rawList.map((uObj) => {
    const p = occupant(uObj.code);
    const s = unitStageOf(uObj);
    return { ...uObj, u: uObj.code, p, s };
  });
  const blocks = [...new Set(all.map((x) => x.block))].sort();
  const filtered = all.filter(
    (x) =>
      (!tab || x.s === tab - 1) &&
      (!unitBlock || x.block === unitBlock) &&
      (!unitStatus || names[x.s] === unitStatus) &&
      `${x.code} ${x.unit_type} ${x.notes || ""}`
        .toLowerCase()
        .includes(q.trim().toLowerCase()),
  );
  const paged = paginate(filtered, 40, pageNum, "goPage");
  $("#body").innerHTML =
    `<div class="stack"><section class="card"><div class="card-toolbar"><div class="tools"><input type="search" placeholder="Cari kode unit, tipe, atau catatan" aria-label="Cari unit" value="${esc(q)}" oninput="q=this.value;pageNum=1;keepFocus(inventory)"><select aria-label="Filter blok" onchange="unitBlock=this.value;pageNum=1;inventory()"><option value="">Semua blok</option>${blocks.map((b) => `<option value="${esc(b)}" ${unitBlock === b ? "selected" : ""}>Blok ${esc(b)}</option>`).join("")}</select><select aria-label="Filter status" onchange="unitStatus=this.value;pageNum=1;inventory()"><option value="">Semua (${all.length})</option>${names.map((n, i) => `<option value="${esc(n)}" ${unitStatus === n ? "selected" : ""}>${esc(n)} (${all.filter((x) => x.s === i).length})</option>`).join("")}</select></div>${isSales ? "" : `<button class="btn primary" onclick="unitForm()">${icon("plus", 18)}Tambah unit</button>`}</div><div class="units">${
      paged.slice
        .map(
          (x) =>
            `<button type="button" title="Blok ${esc(x.block)} Â· Tipe ${esc(x.unit_type)} Â· ${money(x.base_price)}${x.notes ? " Â· " + esc(x.notes) : ""}" onclick="unitAction(${x.id},'${esc(x.code)}')" class="unit ${["mint", "gold", "blue", ""][x.s]}" style="${x.s === 3 ? "background:#e8eeec" : ""}">${esc(x.code)}<small>${names[x.s]}</small></button>`,
        )
        .join("") || '<div class="empty">Tidak ada unit untuk pilihan ini.</div>'
    }</div>${paged.html}</section></div>`;
}
function unitAction(id, code) {
  const u = db.unitList.find(
    (x) => Number(x.id) === Number(id) || x.code === code,
  );
  const p = occupant(code);
  const s = u ? unitStageOf(u) : p ? p.s - 5 : 0;
  const infoHtml = `<div class="info-grid" style="margin-bottom:14px"><div class="info-item"><small>Blok &amp; Kode</small><b>Blok ${esc(u?.block || code[0])} Â· ${esc(code)}</b></div><div class="info-item"><small>Status</small><b>${tag(unitNames[s], ["mint", "gold", "blue", ""][s])}</b></div><div class="info-item"><small>Tipe Unit</small><b>${esc(u?.unit_type || "72/66")}</b></div><div class="info-item"><small>Harga Dasar</small><b>${money(u?.base_price || 900000000)}</b></div><div class="info-item wide"><small>Catatan</small><b>${esc(u?.notes || "â€”")}</b></div></div>`;
  const adminActions = isSales
    ? ""
    : `<div class="actions" style="justify-content:flex-start;margin:0 0 14px"><button class="btn mini" type="button" onclick="unitForm(${u ? u.id : id})">Edit unit</button>${!p && s === 0 ? `<button class="btn mini danger" type="button" onclick="deleteUnit(${u ? u.id : id},'${esc(code)}')">Hapus unit</button>` : ""}</div>`;
  let bodySection = "";
  if (p) {
    bodySection = `<h3 style="margin-top:8px">Transaksi terkait</h3><div class="list"><button class="item" onclick="detail(${p.id})"><div class="name">${avatar(p.name)}<div><b>${esc(p.name)}</b><small>${esc(picName(p.pic))} Â· ${esc(stages[p.s])}</small></div></div>${status(p)}</button></div>`;
  } else if (s === 0) {
    let a = data()
      .filter((x) => x.s === 5)
      .reverse();
    bodySection = `<h3 style="margin-top:8px">Pilih prospek negosiasi untuk booking</h3><div class="list">${a.map((x) => `<button class="item" onclick="detail(${x.id},'${esc(code)}')"><b>${esc(x.name)}</b> ${esc(picName(x.pic))}</button>`).join("") || '<div class="empty">Belum ada prospek dalam tahap negosiasi.</div>'}</div>`;
  } else {
    bodySection = `<p class="note" style="margin-top:8px">Unit ini sedang berstatus <b>${esc(unitNames[s])}</b> dan tidak tersedia untuk pengajuan booking baru.</p>`;
  }
  popup(`Unit ${code}`, infoHtml + adminActions + bodySection);
}
function unitForm(id = null) {
  const u = id ? db.unitList.find((x) => x.id === id) : null;
  form(
    u ? `Edit unit ${u.code}` : "Tambah unit properti",
    field(
      "Kode unit",
      "code",
      u?.code || "",
      "text",
      `required maxlength="20" ${u ? "readonly" : 'placeholder="Contoh: A-21"'}`,
    ) +
      field(
        "Blok",
        "block",
        u?.block || "A",
        "text",
        'required maxlength="10"',
      ) +
      field(
        "Tipe unit",
        "unit_type",
        u?.unit_type || "72/66",
        "text",
        'required maxlength="50"',
      ) +
      field(
        "Harga dasar (Rp)",
        "base_price",
        u?.base_price ?? 900000000,
        "number",
        'required min="0"',
      ) +
      sel(
        "Status",
        "status",
        optText(["Tersedia", "Booking", "Terjual", "Serah terima"], u?.status || "Tersedia"),
      ) +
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
    u ? "Simpan perubahan" : "Simpan unit",
  );
}
function deleteUnit(id, code) {
  confirmPopup(
    `Hapus unit ${code}?`,
    `Unit ${code} akan dihapus permanen dari database.`,
    async () => {
      await api(`/api/units/${id}`, "DELETE");
      db.unitList = db.unitList.filter((x) => x.id !== id);
      units = db.unitList.map((x) => x.code);
      inventory();
      toast(`Unit ${code} dihapus.`);
    },
  );
}
