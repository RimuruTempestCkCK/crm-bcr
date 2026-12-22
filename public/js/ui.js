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
  if (!total) {
    return { slice, html: "" };
  }
  const from = start + 1;
  const to = Math.min(start + perPage, total);
  const nums = [];
  for (let i = 1; i <= pagesCount; i++) {
    if (i === 1 || i === pagesCount || Math.abs(i - safePage) <= 1) {
      nums.push(
        `<button type="button" class="${i === safePage ? "on" : ""}" onclick="${onPageFn}(${i})">${i}</button>`,
      );
    } else if (nums[nums.length - 1] !== "<span>â€¦</span>") {
      nums.push("<span>â€¦</span>");
    }
  }
  const html = `<div class="pager"><span>Menampilkan ${from}â€“${to} dari ${total} data</span><div class="pager-btns"><button type="button" ${safePage <= 1 ? "disabled" : ""} onclick="${onPageFn}(${safePage - 1})">Prev</button>${nums.join("")}<button type="button" ${safePage >= pagesCount ? "disabled" : ""} onclick="${onPageFn}(${safePage + 1})">Next</button></div></div>`;
  return { slice, html };
}
function confirmPopup(title, message, onConfirm) {
  popup(
    title,
    `<p class="note">${esc(message)}</p><div class="actions"><button class="btn" type="button" onclick="$('#modal').close()">Batal</button><button class="btn danger" type="button" id="confirmBtn">Ya, hapus</button></div>`,
  );
  $("#confirmBtn").onclick = async () => {
    const btn = $("#confirmBtn");
    btn.disabled = true;
    btn.textContent = "Menghapus...";
    try {
      await onConfirm();
      $("#modal").close();
    } catch (err) {
      btn.disabled = false;
      btn.textContent = "Ya, hapus";
      toast(err.message || "Gagal menghapus data.");
    }
  };
}
function go(n, t = 0, who = -1, st = -1, push = true) {
  if (isSales && [5, 6, 7, 8].includes(n)) {
    n = 0;
    t = 0;
    toast("Halaman tersebut hanya dapat diakses oleh Admin atau Superadmin.");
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
  go(
    found >= 0 ? found : 0,
    Number(p.get("tab") ?? 0),
    Number(p.get("owner") ?? -1),
    Number(p.get("stage") ?? -1),
    false,
  );
});
function toast(t, isError = false) {
  clearTimeout(tm);
  const old = $("#inlineAlert");
  if (old) old.remove();
  const body = $("#body");
  if (!body) return;
  const target =
    body.querySelector(".tablebox") ||
    body.querySelector(".units") ||
    body.querySelector("#rows") ||
    body.firstElementChild;
  const el = document.createElement("div");
  el.id = "inlineAlert";
  el.className = `inline-alert${isError ? " error" : ""}`;
  el.setAttribute("role", "status");
  el.innerHTML = `<span class="inline-alert-msg">${icon(isError ? "x" : "book", 17)}<span>${esc(t)}</span></span><button type="button" class="inline-alert-close" aria-label="Tutup" onclick="this.parentElement.remove()">${icon("x", 15)}</button>`;
  if (target && target.parentElement) {
    target.parentElement.insertBefore(el, target);
  } else {
    body.prepend(el);
  }
  tm = setTimeout(() => {
    el.classList.add("hide");
    setTimeout(() => el.remove(), 260);
  }, 3500);
}
function buildShell() {
  const userName = cfg.user?.name || "Abdul Wahid",
    userRole = cfg.user?.role || "Admin",
    logoutHref = cfg.logoutUrl || `${baseUrl}/logout`;
  const menuOrder = isSales ? [0, 1, 2, 3, 4] : [0, 1, 2, 3, 4, 5, 8, 7];
  const menuIcons = ["dash", "people", "calendar", "home", "money", "ads", "chart", "users", "people"];
  const mktSubs = [
    { t: 0, label: "Kanal & Kampanye" },
    { t: 1, label: "Konten ASTA" },
  ];
  const reportSubs = [
    { t: 0, label: "Lap. Penjualan" },
    { t: 1, label: "Lap. Transaksi" },
    { t: 2, label: "Lap. Tindak Lanjut" },
  ];
  $("#topbar").innerHTML =
    `<div class="topbar-left"><button class="icon-btn" onclick="toggleSidebar()" aria-label="Buka/Tutup Sidebar" title="Buka/Tutup Sidebar">${icon("menu", 20)}</button><span class="topbar-title">${esc(titles[pg] || "CRM")}</span></div><div class="topbar-right"><span class="topbar-name">${esc(userName)} Â· ${esc(userRole)}</span><span class="topbar-sep" aria-hidden="true"></span><a href="${esc(logoutHref)}" class="logout-top" title="Keluar dari CRM">${icon("logout", 16)}<span>Keluar</span></a></div>`;
  $("#nav").innerHTML =
    `<div class="brand">${logo}<div><b>Bumi Citra</b><span>Regency</span></div></div>${menuOrder.map((i, idx) => {
      const grp = idx === 0 ? '<div class="group">UTAMA</div>' : !isSales && idx === 1 ? '<div class="group">MASTER DATA</div>' : "";
      if (i === 5) {
        return `${grp}<div class="nav-drop${pg === 5 ? " open" : ""}" id="navMkt"><button type="button" class="nav-parent${pg === 5 ? " on" : ""}" data-drop="navMkt" data-default-pg="5" data-tip="Marketing" title="Marketing"><span class="nav-parent-left">${icon("ads")}<span class="nav-label">Marketing</span></span><span class="chev">${icon("chev", 16)}</span></button><div class="nav-sub">${mktSubs.map((m) => `<a href="${pages[5]}?tab=${m.t}" data-nav="5" data-tab="${m.t}" class="${pg === 5 && tab === m.t ? "on" : ""}"><span class="nav-label">${m.label}</span></a>`).join("")}</div></div>`;
      }
      return `${grp}<a href="${pages[i]}" data-nav="${i}" data-tip="${esc(navs[i])}" title="${esc(navs[i])}" class="${pg === i ? "on" : ""}">${icon(menuIcons[i])}<span class="nav-label">${navs[i]}</span></a>`;
    }).join("")}${isSales ? "" : `<div class="group">LAPORAN</div><div class="nav-drop${pg === 6 ? " open" : ""}" id="navLap"><button type="button" class="nav-parent${pg === 6 ? " on" : ""}" data-drop="navLap" data-default-pg="6" data-tip="Laporan" title="Laporan"><span class="nav-parent-left">${icon("chart")}<span class="nav-label">Laporan</span></span><span class="chev">${icon("chev", 16)}</span></button><div class="nav-sub">${reportSubs.map((r) => `<a href="${pages[6]}?tab=${r.t}" data-nav="6" data-tab="${r.t}" class="${pg === 6 && tab === r.t ? "on" : ""}"><span class="nav-label">${r.label}</span></a>`).join("")}</div></div>`}`;
  $("#foot").innerHTML =
    `<span><b>Bumi Citra Regency</b> Â· Sistem CRM &amp; Penjualan Properti</span><span>Â© ${new Date().getFullYear()}</span>`;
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
    if (!link) return;
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    go(Number(link.dataset.nav), link.dataset.tab != null ? Number(link.dataset.tab) : 0);
  });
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
  if (!shellBuilt) {
    buildShell();
  } else {
    document
      .querySelectorAll("#nav a[data-nav]")
      .forEach((a) => {
        const n = Number(a.dataset.nav);
        const t = a.dataset.tab != null ? Number(a.dataset.tab) : null;
        a.classList.toggle("on", n === pg && (t === null || t === tab));
      });
    const mktDrop = $("#navMkt");
    if (mktDrop) {
      mktDrop.classList.toggle("open", pg === 5);
      mktDrop.querySelector(".nav-parent")?.classList.toggle("on", pg === 5);
    }
    const lapDrop = $("#navLap");
    if (lapDrop) {
      lapDrop.classList.toggle("open", pg === 6);
      lapDrop.querySelector(".nav-parent")?.classList.toggle("on", pg === 6);
    }
    const tt = $(".topbar-title");
    if (tt) tt.textContent = titles[pg] || "CRM";
  }
  const reportTitles = [
    "Laporan penjualan tim",
    "Laporan transaksi & prospek",
    "Laporan tindak lanjut",
  ];
  const mktTitles = ["Marketing â€” Kanal & kampanye", "Marketing â€” Konten ASTA"];
  const pageTitle =
    pg === 6
      ? reportTitles[tab] || titles[6]
      : pg === 5
        ? mktTitles[tab] || titles[5]
        : titles[pg];
  let dated = [0, 6].includes(pg) || (pg === 5 && tab === 0),
    rangeLabel = fmt(base()) + " â€“ " + fmt(endDay(), true),
    text = [
      rangeLabel,
      isSales
        ? "Kelola data prospek & tindak lanjut Anda"
        : "Kelola data prospek & sumber masuk",
      (isSales ? "Jadwal tindak lanjut Anda â€¢ " : "Jadwal tindak lanjut tim â€¢ ") +
        fmt(today, true),
      isSales
        ? "Cek ketersediaan, tipe & harga unit properti (hanya lihat)"
        : "Kelola data unit properti per blok",
      isSales
        ? "Pengajuan booking & pemantauan pembayaran / KPR Anda"
        : "Kelola booking, pembayaran & KPR",
      tab === 1 ? "Kelola konten Feed & Reels serta persetujuan tayang" : rangeLabel,
      rangeLabel,
      isSuperadmin
        ? "Kelola akun pengguna, role, dan kata sandi"
        : "Daftar akun pengguna CRM (hanya lihat)",
      "Kelola data karyawan sales & target penjualan",
    ][pg];
  let topAction =
    pg === 6
      ? `<button class="btn" onclick="printReport()">Cetak</button><button class="btn primary" onclick="download()">${icon("download", 18)}Unduh CSV</button>`
      : "";
  let dateControls = dated
    ? `<div class="select">${icon("calendar", 18)}<select aria-label="Periode" onchange="setPeriod(this.value)">${opts(dates, period)}</select></div><div class="date-range"><input type="date" aria-label="Dari tanggal" value="${esc(iso(base()))}" max="${esc(iso(today))}" onchange="setDateRange(this.value, null)"><span class="muted">â€“</span><input type="date" aria-label="Sampai tanggal" value="${esc(iso(endDay()))}" max="${esc(iso(today))}" onchange="setDateRange(null, this.value)"></div>`
    : "";
  $("#app").innerHTML =
    `<div class="top between"><div><h1>${esc(pageTitle)}</h1><div class="sub">${text}</div></div><div class="tools">${dateControls}${topAction}</div></div>${!dbReady ? '<p class="note">Memuat data dari database...</p>' : ""}<div id="body"></div>`;
  [dash, prospects, agenda, inventory, sales, marketing, reports, usersPage, salesTeamPage][pg]();
}

function keepFocus(fn) {
  const ae = document.activeElement;
  const isSearch = ae && ae.tagName === "INPUT" && ae.type === "search";
  const s = isSearch ? ae.selectionStart : null;
  const e = isSearch ? ae.selectionEnd : null;
  fn();
  if (isSearch) {
    const next = $('#body input[type="search"]');
    if (next) {
      next.focus({ preventScroll: true });
      if (s !== null) {
        try {
          next.setSelectionRange(s, e);
        } catch {}
      }
    }
  }
}
function goPage(n) {
  pageNum = n;
  if (pg === 3) inventory();
  else if (pg === 5) marketing();
  else if (pg === 6) reports();
  else if (pg === 7) usersPage();
  else if (pg === 8) salesTeamPage();
  else rows();
}
function popup(title, content) {
  let m = $("#modal");
  m.innerHTML = `<div class="dhead between"><h2>${esc(title)}</h2><button class="close" aria-label="Tutup" onclick="$('#modal').close()">${icon("x")}</button></div><div class="inner">${content}</div>`;
  if (!m.open) m.showModal();
  m.scrollTop = 0;
}
const field = (title, k, v = "", type = "text", extra = "", cls = "") =>
    `<label class="${cls}">${title}<input name="${k}" type="${type}" value="${esc(v)}" ${extra}></label>`,
  sel = (title, k, o, extra = "", cls = "") =>
    `<label class="${cls}">${title}<select name="${k}" ${extra}>${o}</select></label>`,
  area = (title, k = "note", req = "") =>
    `<label class="wide">${title}<textarea name="${k}" maxlength="500" rows="2" ${req}></textarea></label>`;
function form(title, content, fn, submit = "Simpan") {
  popup(
    title,
    `<form id="edit"><div class="fieldgrid">${content}</div><div class="error" role="alert"></div><div class="actions"><button class="btn" type="button" onclick="$('#modal').close()">Batal</button><button class="btn primary">${submit}</button></div></form>`,
  );
  $("#edit").onsubmit = async (e) => {
    e.preventDefault();
    const btn = $("#edit button.primary");
    if (btn) {
      btn.disabled = true;
      btn.textContent = "Menyimpan...";
    }
    try {
      let err = await fn(Object.fromEntries(new FormData(e.target)));
      if (err) {
        $(".error").textContent = err;
        return;
      }
      $("#modal").close();
      render();
      toast("Perubahan tersimpan di database.");
    } catch (ex) {
      $(".error").textContent = ex.message || "Gagal menyimpan perubahan.";
    } finally {
      if (btn) {
        btn.disabled = false;
        btn.textContent = submit;
      }
    }
  };
}
function help() {
  popup(
    "Panduan BCR CRM",
    `<p class="note">Seluruh data prospek, agenda, stok unit, transaksi, marketing, dan user tersimpan langsung di database.</p><div class="log"><h3>Alur kerja CRM</h3><p>1. Tambahkan prospek baru, pilih sales penanggung jawab, dan jadwalkan tindak lanjut.</p><p>2. Klik nama prospek untuk mencatat hasil tindak lanjut dan memindahkan tahap hingga Negosiasi.</p><p>3. Pada tahap Booking, pilih unit tersedia dan metode bayar, lalu kelola progres KPR/pembayaran di menu Transaksi.</p><p>4. Kelola biaya iklan &amp; konten di Marketing, pantau rekap di Laporan, dan kelola akun tim di Tim &amp; User.</p></div><div class="actions"><button class="btn" onclick="loadDb();$('#modal').close();toast('Data dimuat ulang.')">Muat ulang data</button><button class="btn primary" onclick="$('#modal').close()">Mengerti</button></div>`,
  );
}
const schedule = (x) =>
  field(
    "Agenda selanjutnya",
    "action",
    x?.action || "Kontak pertama",
    "text",
    'maxlength="100" required',
    "wide",
  ) +
  field(
    "Tanggal",
    "next",
    iso(Math.max(x?.next || today, today)),
    "date",
    `min="${iso(today)}" required`,
  ) +
  field("Jam WIB", "time", x?.time || "10:00", "time", "required");
