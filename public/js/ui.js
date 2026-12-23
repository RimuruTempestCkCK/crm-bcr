function menu(v) {
  document.body.classList.toggle("open", v);
}
function toggleSidebar() {
  if (window.innerWidth <= 1120) {
    document.body.classList.toggle("open");
  } else {
    const collapsed = document.body.classList.toggle("collapsed");
    try {
      localStorage.setItem("bcr-sidebar-collapsed", collapsed ? "1" : "0");
    } catch {}
    setTimeout(() => {
      if (typeof trend === "function") trend();
    }, 220);
  }
}
function paginate(arr, perPage, cur, onPageFn) {
  const total = arr.length;
  const pagesCount = Math.max(1, Math.ceil(total / perPage));
  const safePage = Math.max(1, Math.min(cur, pagesCount));
  const start = (safePage - 1) * perPage;
  const slice = arr.slice(start, start + perPage);
  if (!total || pagesCount <= 1) return { slice, html: "" };
  const from = start + 1,
    to = Math.min(start + perPage, total),
    nums = [];
  for (let i = 1; i <= pagesCount; i++) {
    if (i === 1 || i === pagesCount || Math.abs(i - safePage) <= 1) {
      nums.push(`<button type="button" class="${i === safePage ? "on" : ""}" onclick="${onPageFn}(${i})">${i}</button>`);
    } else if (nums[nums.length - 1] !== "<span>…</span>") {
      nums.push("<span>…</span>");
    }
  }
  return {
    slice,
    html: `<div class="pager"><span>Menampilkan ${from}–${to} dari ${total} data</span><div class="pager-btns"><button type="button" ${safePage <= 1 ? "disabled" : ""} onclick="${onPageFn}(${safePage - 1})">Prev</button>${nums.join("")}<button type="button" ${safePage >= pagesCount ? "disabled" : ""} onclick="${onPageFn}(${safePage + 1})">Next</button></div></div>`,
  };
}
function confirmPopup(title, message, onConfirm, okLabel = "") {
  const label = okLabel || (String(title).toLowerCase().startsWith("hapus") ? "Hapus" : "Lanjutkan");
  popup(
    title,
    `<p class="note">${esc(message)}</p>`,
    "sm",
    `<button class="btn" type="button" onclick="$('#modal').close()">Batal</button><button class="btn danger" type="button" id="confirmBtn">${esc(label)}</button>`,
  );
  $("#confirmBtn").onclick = async () => {
    const btn = $("#confirmBtn");
    btn.disabled = true;
    btn.textContent = "Memproses...";
    try {
      await onConfirm();
      $("#modal").close();
    } catch (err) {
      btn.disabled = false;
      btn.textContent = label;
      toast(err.message || "Gagal memproses.", true);
    }
  };
}
function roleAllowedPages() {
  if (isSuperadmin) return [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10];
  if (isAdmin) return [0, 1, 2, 3, 4, 5, 6, 7, 8, 10];
  if (isApprover) {
    return Number(approverStage) >= 2 ? [0, 3, 4, 5, 6, 9, 10] : [0, 3, 4, 6, 9, 10];
  }
  if (isManager || isSales) return [0, 1, 2, 3, 4];
  return [0];
}
function go(n, t = 0, who = -1, st = -1, push = true) {
  if (!roleAllowedPages().includes(n)) {
    n = isApprover ? 9 : 0;
    t = 0;
    toast("Halaman tersebut tidak tersedia untuk peran Anda.", true);
  }
  pg = n;
  tab = t;
  owner = who;
  q = "";
  limit = 20;
  pageNum = 1;
  stage = st;
  srcFilter = -1;
  modeFilter = -1;
  contentStatus = "";
  followupCat = -1;
  if (push) {
    let p = new URLSearchParams();
    if (t) p.set("tab", t);
    if (who !== -1) p.set("owner", who);
    if (st !== -1) p.set("stage", st);
    const nextUrl = pages[n] + (p.toString() ? "?" + p.toString() : "");
    history.pushState({ pg: n, tab: t, owner: who, stage: st }, "", nextUrl);
  }
  document.title = `BCR | ${titles[pg] || "CRM"} - CRM & Penjualan`;
  menu(false);
  render();
  const appEl = $("#app");
  if (appEl) appEl.scrollTo(0, 0);
  window.scrollTo(0, 0);
}
window.addEventListener("popstate", (e) => {
  const st = e.state;
  if (st && typeof st.pg === "number") {
    go(st.pg, st.tab || 0, st.owner ?? -1, st.stage ?? -1, false);
    return;
  }
  const path = location.pathname.replace(/\/+$/, "");
  const found = pages.findIndex((u) => {
    try {
      return new URL(u, location.origin).pathname.replace(/\/+$/, "") === path;
    } catch {
      return false;
    }
  });
  const p = new URLSearchParams(location.search);
  go(found >= 0 ? found : 0, Number(p.get("tab") ?? 0), Number(p.get("owner") ?? -1), Number(p.get("stage") ?? -1), false);
});
function toast(t, isError = false) {
  clearTimeout(tm);
  const old = $("#inlineAlert");
  if (old) old.remove();
  const body = $("#body");
  if (!body) return;
  const target = body.querySelector(".tablebox") || body.querySelector(".units") || body.querySelector("#rows") || body.firstElementChild;
  const el = document.createElement("div");
  el.id = "inlineAlert";
  el.className = `inline-alert${isError ? " error" : ""}`;
  el.setAttribute("role", "status");
  el.innerHTML = `<span class="inline-alert-msg">${icon(isError ? "x" : "book", 17)}<span>${esc(t)}</span></span><button type="button" class="inline-alert-close" aria-label="Tutup" onclick="this.parentElement.remove()">${icon("x", 15)}</button>`;
  if (target && target.parentElement) target.parentElement.insertBefore(el, target);
  else body.prepend(el);
  tm = setTimeout(() => {
    el.classList.add("hide");
    setTimeout(() => el.remove(), 260);
  }, 3600);
}
function roleBadgeLabel() {
  const role = cfg.user?.role || "";
  if (isApprover) return `Approver (${approverLabels[approverStage] || "Tahap " + approverStage})`;
  if (isManager && cfg.user?.teamLabel) return `Manager · ${cfg.user.teamLabel}`;
  return role || "CRM";
}
function roleMenuGroups() {
  const pendingCount = pendingApprovalsForMe().length;
  const badge = pendingCount ? `<span class="nav-badge">${pendingCount}</span>` : "";
  if (isSales) {
    return [
      {
        group: "ALUR SALES",
        items: [
          { pg: 0, label: "Home Sales", ic: "home" },
          { pg: 1, label: "Customer Saya", ic: "contact" },
          { pg: 2, label: "Jadwal & Visit", ic: "calendar" },
          { pg: 3, label: "Stok Unit", ic: "units" },
          { pg: 4, label: "Booking Saya", ic: "booking" },
        ],
      },
    ];
  }
  if (isManager) {
    return [
      {
        group: "TIM MANAGER",
        items: [
          { pg: 0, label: "Dashboard Manager", ic: "dash" },
          { pg: 1, label: "Customer Tim", ic: "contact" },
          { pg: 2, label: "Jadwal & Visit Tim", ic: "calendar" },
          { pg: 4, label: "Booking Tim", ic: "booking" },
          { pg: 3, label: "Stok Unit", ic: "units" },
        ],
      },
    ];
  }
  if (isApprover) {
    const items = [
      { pg: 0, label: "Dashboard Eksekutif", ic: "dash" },
      { pg: 9, label: "Antrean Approval", ic: "approval", badge },
      { pg: 4, label: "Semua Booking", ic: "booking" },
      { pg: 3, label: "Stok Unit", ic: "units" },
    ];
    if (Number(approverStage) >= 2) items.push({ pg: 5, label: "Marketing", ic: "ads", drop: "mkt" });
    return [
      { group: "APPROVAL & EKSEKUTIF", items },
      {
        group: "LAPORAN & TARIF",
        items: [
          { pg: 6, label: "Laporan", ic: "chart", drop: "lap" },
          { pg: 10, label: "Pengaturan Tarif", ic: "sliders" },
        ],
      },
    ];
  }
  const utama = [
    { pg: 0, label: "Dashboard CRM", ic: "dash" },
    ...(isSuperadmin ? [{ pg: 9, label: "Antrean Approval", ic: "approval", badge }] : []),
    { pg: 1, label: "Customer & Lead Lock", ic: "contact" },
    { pg: 2, label: "Jadwal & Visit", ic: "calendar" },
    { pg: 3, label: "Master Stok Unit", ic: "units" },
    { pg: 4, label: "Booking & KPR", ic: "booking" },
  ];
  const master = [
    { pg: 5, label: "Marketing", ic: "ads", drop: "mkt" },
    { pg: 8, label: "Tim & Target Sales", ic: "target" },
    { pg: 7, label: isSuperadmin ? "Kelola User & Role" : "Daftar User", ic: "userCog" },
    { pg: 10, label: "Pengaturan Tarif", ic: "sliders" },
  ];
  return [
    { group: "OPERASIONAL", items: utama },
    { group: "MASTER & PENGATURAN", items: master },
    { group: "LAPORAN", items: [{ pg: 6, label: "Laporan", ic: "chart", drop: "lap" }] },
  ];
}
function buildShell() {
  const userName = cfg.user?.name || "Pengguna",
    logoutHref = cfg.logoutUrl || `${baseUrl}/logout`;
  const mktSubs = [{ t: 0, label: "Kanal & Kampanye" }, { t: 1, label: "Konten ASTA" }];
  const reportSubs = [{ t: 0, label: "Lap. Penjualan" }, { t: 1, label: "Lap. Transaksi" }, { t: 2, label: "Lap. Tindak Lanjut" }];
  $("#topbar").innerHTML =
    `<div class="topbar-left"><button class="icon-btn" onclick="toggleSidebar()" aria-label="Buka/Tutup Sidebar">${icon("menu", 20)}</button><span class="topbar-title">${esc(titles[pg] || "CRM")}</span></div><div class="topbar-right"><span class="topbar-name">${esc(userName)} · ${esc(roleBadgeLabel())}</span><span class="topbar-sep" aria-hidden="true"></span><a href="${esc(logoutHref)}" class="logout-top" title="Keluar dari CRM">${icon("logout", 16)}<span>Keluar</span></a></div>`;

  const navHtml = roleMenuGroups()
    .map((grp) => {
      const links = grp.items
        .map((it) => {
          if (it.drop === "mkt") {
            return `<div class="nav-drop${pg === 5 ? " open" : ""}" id="navMkt"><button type="button" class="nav-parent${pg === 5 ? " on" : ""}" data-drop="navMkt" data-default-pg="5" data-tip="Marketing"><span class="nav-parent-left">${icon("ads")}<span class="nav-label">Marketing</span></span><span class="chev">${icon("chev", 16)}</span></button><div class="nav-sub">${mktSubs.map((m) => `<a href="${pages[5]}?tab=${m.t}" data-nav="5" data-tab="${m.t}" class="${pg === 5 && tab === m.t ? "on" : ""}"><span class="nav-label">${m.label}</span></a>`).join("")}</div></div>`;
          }
          if (it.drop === "lap") {
            return `<div class="nav-drop${pg === 6 ? " open" : ""}" id="navLap"><button type="button" class="nav-parent${pg === 6 ? " on" : ""}" data-drop="navLap" data-default-pg="6" data-tip="Laporan"><span class="nav-parent-left">${icon("chart")}<span class="nav-label">Laporan</span></span><span class="chev">${icon("chev", 16)}</span></button><div class="nav-sub">${reportSubs.map((r) => `<a href="${pages[6]}?tab=${r.t}" data-nav="6" data-tab="${r.t}" class="${pg === 6 && tab === r.t ? "on" : ""}"><span class="nav-label">${r.label}</span></a>`).join("")}</div></div>`;
          }
          return `<a href="${pages[it.pg]}" data-nav="${it.pg}" data-tip="${esc(it.label)}" title="${esc(it.label)}" class="${pg === it.pg ? "on" : ""}">${icon(it.ic)}<span class="nav-label">${esc(it.label)}</span>${it.badge || ""}</a>`;
        })
        .join("");
      return `<div class="group">${esc(grp.group)}</div>${links}`;
    })
    .join("");

  $("#nav").innerHTML = `<div class="brand">${logo}<div><b>Bumi Citra</b><span>Regency</span></div></div>${navHtml}`;
  $("#foot").innerHTML = `<span><b>Bumi Citra Regency</b> · Sistem CRM &amp; Alur Sales</span><span>© ${new Date().getFullYear()}</span>`;

  if (!$("#nav").dataset.bound) {
    $("#nav").addEventListener("click", (e) => {
      const dropBtn = e.target.closest("button[data-drop]");
      if (dropBtn) {
        if (document.body.classList.contains("collapsed") && window.innerWidth > 1120) {
          go(Number(dropBtn.dataset.defaultPg || 5), 0);
          return;
        }
        $("#" + dropBtn.dataset.drop)?.classList.toggle("open");
        return;
      }
      const link = e.target.closest("a[data-nav]");
      if (!link || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      e.preventDefault();
      go(Number(link.dataset.nav), link.dataset.tab != null ? Number(link.dataset.tab) : 0);
    });
    $("#nav").dataset.bound = "1";
  }
  shellBuilt = true;
}
function setPeriod(v) {
  period = +v;
  if (period < 4) {
    dateFrom = iso(base());
    dateTo = iso(endDay());
  }
  pageNum = 1;
  render();
}
function setDateRange(from, to) {
  if (from) dateFrom = from;
  if (to) dateTo = to;
  period = 4;
  pageNum = 1;
  render();
}
function render() {
  buildShell();
  const reportTitles = ["Laporan penjualan tim", "Laporan transaksi & prospek", "Laporan tindak lanjut"];
  const mktTitles = ["Marketing — Kanal & kampanye", "Marketing — Konten ASTA"];
  const pageTitle =
    pg === 0 && isSales
      ? `Selamat datang, ${(cfg.user?.name || "Sales").split(" ")[0]}`
      : pg === 0 && isManager
        ? `Dashboard ${cfg.user?.teamLabel || "Manager"}`
        : pg === 6
          ? reportTitles[tab] || titles[6]
          : pg === 5
            ? mktTitles[tab] || titles[5]
            : titles[pg];
  let dated = (pg === 0 && !isSales && !isManager) || pg === 6 || (pg === 5 && tab === 0),
    rangeLabel = fmt(base()) + " – " + fmt(endDay(), true),
    text = [
      isSales ? "Komisi bulan ini, 4 angka kunci, dan tugas otomatis hari ini" : isManager ? "Pantau aktivitas, realisasi visit, dan ranking sales di tim Anda" : rangeLabel,
      isSales ? "Kelola customer terkunci, status Cold/Warm/Hot & riwayat follow-up" : isManager ? "Daftar customer & progres follow-up anggota tim Anda" : "Database customer lintas tim, lead aging & kontrol lock kepemilikan",
      isSales ? "Jadwal appointment & konfirmasi visit" : "Pantau jadwal appointment & dokumentasi visit tim",
      isSales || isManager || isApprover ? "Cek ketersediaan Cluster/Blok/Unit & harga master (hanya lihat)" : "Kelola Master Stock unit (Cluster, Blok, LT/LB, Harga Master)",
      isSales ? "Pengajuan multi-unit booking & pantau posisi approval GM → CMO → Management" : "Daftar pengajuan booking, posisi approval & progres KPR/pembayaran",
      tab === 1 ? "Kelola konten Feed & Reels serta persetujuan tayang" : rangeLabel,
      rangeLabel,
      isSuperadmin ? "Kelola akun 5 role, struktur Tim Manager & tahap Approver" : "Daftar akun pengguna CRM (hanya lihat)",
      "Kelola data karyawan sales & target penjualan bulanan",
      isApprover ? `Antrean persetujuan ${approverLabels[approverStage] || ""} · Tahap ${approverStage} dari 3` : "Monitoring seluruh antrean approval GM → CMO → Management",
      canEditSettings ? "Ubah tarif PPN, komisi, payment term, SLA & rumus perhitungan" : "Tarif & rumus aktif sistem (hanya Superadmin / Management yang dapat mengubah)",
    ][pg];
  let topAction = pg === 6 ? `<button class="btn primary" onclick="download()">${icon("download", 16)}Ekspor CSV</button>` : "";
  let dateControls = dated
    ? `<div class="select">${icon("calendar", 18)}<select aria-label="Periode" onchange="setPeriod(this.value)">${opts(dates, period)}</select></div><div class="date-range"><input type="date" aria-label="Dari tanggal" value="${esc(iso(base()))}" max="${esc(iso(today))}" onchange="setDateRange(this.value, null)"><span class="muted">–</span><input type="date" aria-label="Sampai tanggal" value="${esc(iso(endDay()))}" max="${esc(iso(today))}" onchange="setDateRange(null, this.value)"></div>`
    : "";
  $("#app").innerHTML = `<div class="top"><div class="top-head between"><div><h1>${esc(pageTitle)}</h1><div class="sub">${text}</div></div>${topAction ? `<div class="tools">${topAction}</div>` : ""}</div>${dateControls ? `<div class="top-filters"><div class="tools">${dateControls}</div></div>` : ""}</div>${!dbReady ? '<p class="note">Memuat data dari database...</p>' : ""}<div id="body"></div>`;
  [dash, prospects, agenda, inventory, sales, marketing, reports, usersPage, salesTeamPage, approvalsPage, settingsPage][pg]();
}
function keepFocus(fn) {
  const ae = document.activeElement;
  const isSearch = ae && ae.tagName === "INPUT" && ae.type === "search";
  const s = isSearch ? ae.selectionStart : null,
    e = isSearch ? ae.selectionEnd : null;
  fn();
  if (isSearch) {
    const next = $('#body input[type="search"]');
    if (next) {
      next.focus({ preventScroll: true });
      if (s !== null) try { next.setSelectionRange(s, e); } catch {}
    }
  }
}
function goPage(n) {
  pageNum = n;
  if (pg === 3) inventory();
  else if (pg === 4) sales();
  else if (pg === 5) marketing();
  else if (pg === 6) reports();
  else if (pg === 7) usersPage();
  else if (pg === 8) salesTeamPage();
  else if (pg === 9) approvalsPage();
  else if (pg === 2) agenda();
  else rows();
}
function popup(title, content, size = "md", foot = "") {
  let m = $("#modal");
  m.className = `modal-${size || "md"}`;
  m.innerHTML = `<div class="dhead between"><h2>${esc(title)}</h2><button class="close" type="button" aria-label="Tutup" onclick="$('#modal').close()">${icon("x", 16)}</button></div><div class="dbody">${content}</div>${foot ? `<div class="dfoot">${foot}</div>` : ""}`;
  if (!m.open) m.showModal();
  const bodyEl = m.querySelector(".dbody");
  if (bodyEl) bodyEl.scrollTop = 0;
}
function previewAttachment(url, title = "Lampiran", backFn = null) {
  const safeUrl = esc(url);
  const foot =
    (backFn ? `<button class="btn mini" type="button" onclick="${backFn}">Kembali</button>` : "") +
    `<button class="btn primary mini" type="button" onclick="$('#modal').close()">Tutup</button>`;
  popup(
    title,
    `<div style="text-align:center"><img src="${safeUrl}" alt="${esc(title)}" style="max-width:100%;max-height:72vh;width:auto;height:auto;border-radius:8px;object-fit:contain;display:inline-block" onerror="this.outerHTML='<div class=\\'empty\\'>Lampiran tidak dapat dimuat.</div>'" /></div>`,
    "lg",
    foot,
  );
}
const field = (title, k, v = "", type = "text", extra = "", cls = "") =>
    `<label class="${cls}">${title}<input name="${k}" type="${type}" value="${esc(v)}" ${extra}></label>`,
  sel = (title, k, o, extra = "", cls = "") =>
    `<label class="${cls}">${title}<select name="${k}" ${extra}>${o}</select></label>`,
  area = (title, k = "note", req = "") =>
    `<label class="wide">${title}<textarea name="${k}" maxlength="500" rows="2" ${req}></textarea></label>`;
function form(title, content, fn, submit = "Simpan", size = "md") {
  let m = $("#modal");
  m.className = `modal-${size || "md"}`;
  m.innerHTML = `<div class="dhead between"><h2>${esc(title)}</h2><button class="close" type="button" aria-label="Tutup" onclick="$('#modal').close()">${icon("x", 16)}</button></div><form id="edit" class="modal-form"><div class="dbody"><div class="fieldgrid">${content}</div><div class="error" role="alert"></div></div><div class="dfoot"><button class="btn" type="button" onclick="$('#modal').close()">Batal</button><button class="btn primary" type="submit">${esc(submit)}</button></div></form>`;
  if (!m.open) m.showModal();
  $("#edit").onsubmit = async (e) => {
    e.preventDefault();
    const btn = $("#edit button.primary");
    if (btn) { btn.disabled = true; btn.textContent = "Menyimpan..."; }
    try {
      let err = await fn(Object.fromEntries(new FormData(e.target)), e.target);
      if (err) { $(".error").textContent = err; return; }
      $("#modal").close();
      render();
      toast("Perubahan tersimpan di database.");
    } catch (ex) {
      $(".error").textContent = ex.message || "Gagal menyimpan perubahan.";
    } finally {
      if (btn) { btn.disabled = false; btn.textContent = submit; }
    }
  };
}
const schedule = (x) =>
  field("Agenda selanjutnya", "action", x?.action || "Follow-up awal", "text", 'maxlength="100" required', "wide") +
  field("Tanggal", "next", iso(Math.max(x?.next || today, today)), "date", `min="${iso(today)}" required`) +
  field("Jam WIB", "time", x?.time || "10:00", "time", "required");
