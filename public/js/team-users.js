function salesTeamPage() {
  const allSales = db.salesList || [];
  const filtered = allSales.filter((s) => `${s.pic_name} ${s.period_month}`.toLowerCase().includes(q.trim().toLowerCase()));
  const pagedS = paginate(filtered, 10, pageNum, "goPage");
  $("#body").innerHTML = `<section class="card"><div class="card-toolbar"><div class="tools"><input type="search" placeholder="Cari nama sales" value="${esc(q)}" oninput="q=this.value;pageNum=1;keepFocus(salesTeamPage)"></div><button class="btn primary" onclick="saleForm()">${icon("plus", 18)}Tambah sales</button></div>${table(
    ["Nama Sales", "Target Unit / Bulan", "Periode", "Aksi"],
    pagedS.slice.map((s) =>
      tr([
        `<div class="name">${avatar(s.pic_name)}<b>${esc(s.pic_name)}</b></div>`,
        `${s.target_units} unit`,
        esc(s.period_month || "-"),
        `<div class="row-actions"><button class="btn mini" onclick="saleForm(${s.id})">Edit</button><button class="btn mini danger" onclick="deleteSale(${s.id},'${esc(s.pic_name)}')">Hapus</button></div>`,
      ]),
    ),
  )}${pagedS.html}</section>`;
}

function usersPage() {
  const allUsers = db.users || [];
  const managers = allUsers.filter((u) => u.role === "Manager");
  const mgrMap = Object.fromEntries(managers.map((m) => [Number(m.id), m.team_label || `Tim ${m.name}`]));

  const filtered = allUsers.filter(
    (u) =>
      (!userRoleFilter || u.role === userRoleFilter) &&
      (userStatusFilter === "" || String(u.is_active) === userStatusFilter) &&
      `${u.name} ${u.email} ${u.role} ${u.team_label || ""}`.toLowerCase().includes(q.trim().toLowerCase()),
  );
  const pagedU = paginate(filtered, 10, pageNum, "goPage");
  const head = isSuperadmin ? ["Nama", "Email", "Peran & Struktur", "Status", "Aksi"] : ["Nama", "Email", "Peran & Struktur", "Status"];
  const roleColors = { Superadmin: "gold", Admin: "blue", Manager: "blue", Approver: "red", Sales: "mint" };

  $("#body").innerHTML = `<section class="card">${!isSuperadmin ? '<p class="note" style="margin-bottom:14px">Mode lihat saja — hanya <b>Superadmin</b> yang dapat menambah user, mengubah role/tim/kata sandi, atau menonaktifkan akun.</p>' : ""}<div class="card-toolbar"><div class="tools"><input type="search" placeholder="Cari nama, email, atau tim" value="${esc(q)}" oninput="q=this.value;pageNum=1;keepFocus(usersPage)"><select onchange="userRoleFilter=this.value;pageNum=1;usersPage()"><option value="">Semua peran</option>${["Superadmin", "Admin", "Approver", "Manager", "Sales"].map((r) => `<option value="${r}" ${userRoleFilter === r ? "selected" : ""}>${r}</option>`).join("")}</select><select onchange="userStatusFilter=this.value;pageNum=1;usersPage()"><option value="">Semua status</option><option value="1" ${userStatusFilter === "1" ? "selected" : ""}>Aktif</option><option value="0" ${userStatusFilter === "0" ? "selected" : ""}>Nonaktif</option></select></div>${isSuperadmin ? `<button class="btn primary" onclick="userForm()">${icon("plus", 18)}Tambah user</button>` : ""}</div>${table(
    head,
    pagedU.slice.map((u) => {
      const isSelf = Number(u.id) === Number(cfg.user?.id || 0);
      let subInfo = "";
      if (u.role === "Approver") subInfo = `<small>Tahap ${u.approver_stage || 1} · ${approverLabels[u.approver_stage] || "GM"}</small>`;
      else if (u.role === "Manager") subInfo = `<small>${esc(u.team_label || "Tim " + u.name)}</small>`;
      else if (u.role === "Sales") subInfo = `<small>${esc(mgrMap[Number(u.manager_id)] || "Belum masuk Tim Manager")}</small>`;
      const cols = [
        `<div class="name">${avatar(u.name)}<b>${esc(u.name)}${isSelf ? ' <small style="font-weight:500;color:var(--muted)">(Anda)</small>' : ""}</b></div>`,
        esc(u.email),
        `${tag(u.role, roleColors[u.role] || "blue")}${subInfo}`,
        Number(u.is_active) === 1 ? tag("Aktif", "mint") : tag("Nonaktif", "red"),
      ];
      if (isSuperadmin) {
        cols.push(`<div class="row-actions"><button class="btn mini" onclick="userForm(${u.id})">Edit</button>${isSelf ? "" : `<button class="btn mini danger" onclick="deleteUser(${u.id},'${esc(u.name)}')">Hapus</button>`}</div>`);
      }
      return tr(cols);
    }),
  )}${pagedU.html}</section>`;
}

function saleForm(id = null) {
  const s = id ? (db.salesList || []).find((x) => Number(x.id) === Number(id)) : null;
  const curMonth = iso(today).slice(0, 7);
  const defTgt = db.settings?.default_sales_target_units || 4;
  form(
    s ? `Edit sales ${s.pic_name}` : "Tambah sales",
    field("Nama sales", "pic_name", s?.pic_name || "", "text", 'required maxlength="120"', "wide") +
      field("Target unit / bulan", "target_units", s?.target_units ?? defTgt, "number", 'required min="1" max="200"') +
      field("Periode (YYYY-MM)", "period_month", s?.period_month || curMonth, "text", 'required pattern="\\d{4}-\\d{2}" maxlength="7"'),
    async (v) => {
      const res = s ? await api(`/api/sales/${s.id}`, "PUT", v) : await api("/api/sales", "POST", v);
      if (Array.isArray(res.salesList)) db.salesList = res.salesList;
      if (Array.isArray(res.sales) && res.sales.length) team = res.sales;
      if (Array.isArray(res.target)) db.target = res.target;
    },
    s ? "Simpan perubahan" : "Simpan sales",
  );
}

function deleteSale(id, name) {
  confirmPopup(`Hapus sales ${name}?`, `Data sales "${name}" akan dihapus permanen.`, async () => {
    const res = await api(`/api/sales/${id}`, "DELETE");
    if (Array.isArray(res.salesList)) db.salesList = res.salesList;
    if (Array.isArray(res.sales) && res.sales.length) team = res.sales;
    if (Array.isArray(res.target)) db.target = res.target;
    salesTeamPage();
    toast(`Sales ${name} dihapus.`);
  });
}

function userForm(id = null) {
  if (!isSuperadmin) {
    toast("Hanya Superadmin yang dapat mengelola akun user.", true);
    return;
  }
  const u = id ? (db.users || []).find((x) => Number(x.id) === Number(id)) : null;
  const managers = (db.users || []).filter((m) => m.role === "Manager");
  const mgrOpts = `<option value="">— Pilih Tim Manager —</option>` + managers.map((m) => `<option value="${m.id}" ${Number(u?.manager_id) === Number(m.id) ? "selected" : ""}>${esc(m.team_label || m.name)} (${esc(m.name)})</option>`).join("");
  const curRole = u?.role || "Sales";

  form(
    u ? `Edit user ${u.name}` : "Tambah user",
    field("Nama lengkap", "name", u?.name || "", "text", 'required maxlength="120"') +
      field("Email", "email", u?.email || "", "email", 'required maxlength="191"') +
      sel("Peran", "role", optText(["Sales", "Manager", "Approver", "Admin", "Superadmin"], curRole), 'onchange="toggleUserRoleExtras(this.value)"') +
      sel("Status akun", "is_active", `<option value="1" ${!u || Number(u.is_active) === 1 ? "selected" : ""}>Aktif</option><option value="0" ${u && Number(u.is_active) === 0 ? "selected" : ""}>Nonaktif</option>`) +
      `<div id="roleExtraBox" class="wide fieldgrid"></div>` +
      field(u ? "Kata sandi baru (opsional)" : "Kata sandi", "password", "", "password", u ? 'minlength="4" placeholder="Kosongkan jika tidak diubah"' : 'required minlength="4"', "wide"),
    async (v) => {
      const res = u ? await api(`/api/users/${u.id}`, "PUT", v) : await api("/api/users", "POST", v);
      if (u && res.user) Object.assign(u, res.user);
      if (!u && res.user) (db.users = db.users || []).push(res.user);
      if (Array.isArray(res.salesList)) db.salesList = res.salesList;
      if (Array.isArray(res.sales) && res.sales.length) team = res.sales;
      if (Array.isArray(res.target)) db.target = res.target;
    },
    u ? "Simpan perubahan" : "Simpan user",
  );

  window.toggleUserRoleExtras = (r) => {
    const box = $("#roleExtraBox");
    if (!box) return;
    if (r === "Sales") {
      box.innerHTML = sel("Tim Manager", "manager_id", mgrOpts, "", "wide");
    } else if (r === "Manager") {
      box.innerHTML = field("Nama Tim Manager", "team_label", u?.team_label || "", "text", 'placeholder="Contoh: Tim Manager 1" maxlength="60"', "wide");
    } else if (r === "Approver") {
      const st = Number(u?.approver_stage || 1);
      box.innerHTML = sel("Tahap Approval", "approver_stage", `<option value="1" ${st === 1 ? "selected" : ""}>Tahap 1 · GM</option><option value="2" ${st === 2 ? "selected" : ""}>Tahap 2 · CMO</option><option value="3" ${st === 3 ? "selected" : ""}>Tahap 3 · Management (Final + Hak Ubah Tarif)</option>`, "", "wide");
    } else {
      box.innerHTML = "";
    }
  };
  window.toggleUserRoleExtras(curRole);
}

function deleteUser(id, name) {
  confirmPopup(`Hapus user ${name}?`, `Akun "${name}" akan dihapus permanen.`, async () => {
    const res = await api(`/api/users/${id}`, "DELETE");
    db.users = (db.users || []).filter((x) => Number(x.id) !== Number(id));
    if (Array.isArray(res.salesList)) db.salesList = res.salesList;
    if (Array.isArray(res.sales) && res.sales.length) team = res.sales;
    if (Array.isArray(res.target)) db.target = res.target;
    usersPage();
    toast(`User ${name} dihapus.`);
  });
}
