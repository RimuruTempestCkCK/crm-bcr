const $ = (s) => document.querySelector(s),
  money = (n) => "Rp" + Math.round(n).toLocaleString("id-ID"),
  f = (n) => n.toLocaleString("id-ID"),
  short = (n) =>
    n >= 1e9
      ? "Rp" +
        (n / 1e9).toLocaleString("id-ID", { maximumFractionDigits: 3 }) +
        " M"
      : n >= 1e6
        ? "Rp" +
          (n / 1e6).toLocaleString("id-ID", { maximumFractionDigits: 2 }) +
          " jt"
        : money(n);
const esc = (v) =>
  String(v ?? "").replace(
    /[&<>"']/g,
    (a) =>
      ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[
        a
      ],
  );
const icons = {
  dash: "M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z",
  people:
    "M15 21v-2a5 5 0 00-5-5H7a5 5 0 00-5 5v2 M12.5 7a4 4 0 11-8 0 4 4 0 018 0 M16 3.5a4 4 0 010 7 M17 14a5 5 0 015 5v2",
  calendar:
    "M5 5h14a2 2 0 012 2v12a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2M7 3v4m10-4v4M3 10h18 M7 14h2m3 0h2m3 0h.1 M7 17h2m3 0h2",
  home: "M3 10l9-8 9 8v10a1 1 0 01-1 1h-5v-8H9v8H4a1 1 0 01-1-1z",
  money:
    "M2 8a2 2 0 012-2h16a2 2 0 012 2v10a2 2 0 01-2 2H4a2 2 0 01-2-2zM2 11h20M6 16h4",
  ads: "M3 9h6l11-5v16L9 15H3z M9 9v6m-4 0 2 6h4l-2-6M22 10v4",
  chart: "M4 3v18h17M9 16v-4m5 4V6m5 10V9",
  book: "M6 3h12a1 1 0 011 1v18l-7-5-7 5V4z M9 9l2 2 4-4",
  help: "M22 12a10 10 0 11-20 0 10 10 0 0120 0M9 9a3 3 0 116 0c0 2-3 2-3 5m0 3v.1",
  plus: "M12 5v14M5 12h14",
  menu: "M3 6h18M3 12h18M3 18h18",
  x: "M5 5l14 14M19 5L5 19",
  visit:
    "M19 10c0 5-7 12-7 12S5 15 5 10a7 7 0 1114 0M14.5 10a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0",
  download: "M12 3v12m-5-5 5 5 5-5M4 15v5h16v-5",
  logout: "M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4 M16 17l5-5-5-5 M21 12H9",
  users:
    "M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2 M9 7a4 4 0 100 8 4 4 0 000-8z M22 21v-2a4 4 0 00-3-3.87 M16 3.13a4 4 0 010 7.75",
  chev: "M6 9l6 6 6-6",
};
const icon = (k, z = 20) =>
  `<svg width="${z}" height="${z}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path d="${icons[k]}"/></svg>`;
const logo = `<img class="brand-logo" src="${String((window.BCR_CONFIG || {}).baseUrl || "").replace(/\/$/, "")}/logo-bcr.png" alt="BCR" />`;
const channels = ["Meta Ads", "TikTok Ads", "Website", "Event", "Referensi"],
  colors = ["#126450", "#52ad92", "#e9b867", "#7b97be", "#b9cfc7"],
  modes = ["KPR", "Tunai keras", "Tunai bertahap"],
  stages = [
    "Baru",
    "Dihubungi",
    "Terkualifikasi",
    "Janji kunjungan",
    "Sudah berkunjung",
    "Negosiasi",
    "Booking",
    "Terjual",
    "Serah terima",
    "Tidak lanjut",
    "Batal booking",
  ];
let team = ["Nadia Putri", "Arif Rahman", "Dina Safitri", "Rizky Pratama"];
const cfg = window.BCR_CONFIG || {
    baseUrl: "",
    logoutUrl: "/logout",
    user: { name: "Abdul Wahid", role: "Manajemen" },
  },
  baseUrl = String(cfg.baseUrl || "").replace(/\/$/, "");
const navs = [
    "Dashboard",
    "Prospek",
    "Agenda",
    "Stok unit",
    "Transaksi",
    "Marketing",
    "Laporan",
    "Kelola User",
    "Tim Sales",
  ],
  pages = [
    "dashboard",
    "prospek",
    "agenda",
    "stok-unit",
    "transaksi",
    "marketing",
    "laporan",
    "users",
    "sales-team",
  ].map((p) => `${baseUrl}/${p}`),
  titles = [
    "Ringkasan penjualan",
    "Database prospek",
    "Agenda tindak lanjut",
    "Stok unit",
    "Transaksi & KPR",
    "Kinerja marketing",
    "Laporan penjualan",
    "Manajemen akun user",
    "Manajemen tim sales",
  ],
  dates = [
    "7 hari terakhir",
    "14 hari terakhir",
    "30 hari terakhir",
    "Bulan ini",
    "Rentang tanggal",
  ];
const day = 864e5,
  today = Math.floor((Date.now() + 7 * 3600e3) / day),
  iso = (d) => new Date(d * day).toISOString().slice(0, 10),
  num = (v) => Date.parse(v) / day,
  fmt = (d, year = false) =>
    new Date(d * day).toLocaleDateString("id-ID", {
      day: "numeric",
      month: "short",
      year: year ? "numeric" : undefined,
      timeZone: "UTC",
    }),
  monthStart = num(iso(today).slice(0, 8) + "01");
let units = Array.from(
  { length: 80 },
  (_, i) => "ABCD"[Math.floor(i / 20)] + "-" + ("0" + ((i % 20) + 1)).slice(-2),
);
const ads = [
  "Rumah 2 lantai",
  "Tur rumah contoh",
  "Formulir situs",
  "Open house",
  "Rekomendasi penghuni",
];
const seeds = () => {
  let seed = 994,
    rand = (n) => {
      seed = (seed * 16807) % 2147483647;
      return Math.floor((seed / 2147483647) * n);
    };
  let first =
      "Raka Intan Sinta Yudha Farah Nia Andi Dimas Hana Yani Wulan Tika Putri Reza Fajar Agus Ika Dwi Bagus Rani Bima Maya Bayu Lia Aldi Diah Citra Dian Sari Indah Fahri Rio Rini Siska Mira Lala Yogi Dea Budi Ali Ana Adi".split(
        " ",
      ),
    last =
      "Kusuma Wijaya Pratama Saputra Setiawan Lestari Kusumah Ananda Putra Wibowo Kurniawan Aditya Permana Raharja Septian Mahendra Safitri Pradana Anggara Utami Larasati Nugraha Maulana Suryadi Iskandar Hartono Firmansyah Permata Rahman Kurnia Santosa".split(
        " ",
      );
  let leads = [],
    u = 0;
  for (let d = 59; d >= 0; d--) {
    let size =
      d < 14
        ? [16, 12, 21, 14, 22, 25, 18, 15, 21, 13, 17, 10, 16, 11][d]
        : 7 + rand(13);
    for (let i = 0; i < size; i++) {
      let id = leads.length + 1,
        c = today - d,
        name =
          first[(id * 11) % first.length] + " " + last[(id * 7) % last.length],
        s = [0, 0, 1, 1, 1, 1, 2, 2, 2, 3, 4, 4, 4, 5, 5, 9, 9, 9][rand(18)],
        src = [0, 0, 0, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 2, 2, 2, 3, 3, 4][
          rand(19)
        ],
        pic = rand(4);
      if (d > 12 && s < 6) s = 9;
      if (d > 0 && i === 0 && d % 5 !== 0)
        s = d % 3 === 0 || d === 1 ? 6 : d > 33 ? 8 : 7;
      let deal = s >= 6 && s <= 8,
        visit =
          (s >= 4 && s <= 8) || (s === 9 && rand(6) === 2)
            ? c + Math.min(1, d)
            : null,
        b = deal ? Math.min(today, c + 2) : null,
        sold = deal && s > 6 ? Math.min(today, b + rand(4) + 1) : null,
        unit = deal ? units[(u++ * 17 + 4) % 80] : "",
        mode = rand(4) < 3 ? 0 : 1 + rand(2),
        price = deal ? (885 + rand(6) * 5) * 1e6 : 0;
      let next = s >= 8 ? null : today + rand(12) + (d < 3 ? 0 : 1),
        action =
          [
            "Kontak pertama",
            "Konfirmasi kebutuhan",
            "Kirim simulasi",
            "Kunjungan ke lokasi",
            "Tanya hasil kunjungan",
            "Konfirmasi penawaran",
            mode ? "Konfirmasi pembayaran" : "Periksa berkas KPR",
            "Jadwalkan serah terima",
          ][s] || "";
      if (d < 4 && i === 2) {
        next = today - Number(d > 1);
        if (s >= 8) next = null;
      }
      let note = deal
        ? `Unit ${unit} • ${modes[mode]}`
        : s === 9
          ? "Rencana pembelian ditunda."
          : s === 0
            ? "Prospek baru dari " + channels[src] + "."
            : [
                "Mencari rumah untuk keluarga.",
                "Meminta info harga dan promo.",
                "Ingin melihat rumah contoh.",
                "Tertarik dengan akses menuju BSD.",
              ][rand(4)];
      leads.push({
        id,
        name,
        phone: "SIM-" + ("0000" + id).slice(-4),
        src,
        pic,
        s,
        c,
        visit,
        b,
        sold,
        unit,
        mode,
        price,
        paid:
          s === 8 || (s === 7 && mode === 1)
            ? price
            : s === 7
              ? 90e6
              : s === 6
                ? 5e6
                : 0,
        bank: mode ? "" : deal ? ["BTN", "Mandiri", "BSI"][rand(3)] : "",
        loan: mode
          ? ""
          : s >= 7 && s <= 8
            ? "Akad"
            : s === 6
              ? ["Pemberkasan", "Diajukan", "SP3K"][rand(3)]
              : "",
        due: s === 6 || (s === 7 && mode !== 1) ? today + rand(12) - 2 : null,
        next,
        action,
        time: `${9 + rand(8)}`.padStart(2, "0") + ":" + (rand(2) ? "30" : "00"),
        budget: (750 + rand(7) * 50) * 1e6,
        logs: [
          {
            d: Math.max(c, Math.min(today, sold ?? b ?? visit ?? c)),
            t: stages[s] + " • " + note,
          },
        ],
      });
    }
  }
  return {
    leads,
    spend: Array.from({ length: 60 }, (_, i) => [
      today - i,
      280000 + rand(16) * 10000,
      125000 + rand(12) * 10000,
    ]),
    content: [
      "Tur rumah contoh",
      "Akses ke BSD",
      "Pilihan pembayaran",
      "Taman bermain",
      "Tips persiapan KPR",
      "Fasad BCR",
      "Jadwal open house",
      "Kamar keluarga",
      "Keamanan kawasan",
      "Sehari di BCR",
      "Tur lantai dua",
      "Tanya jawab KPR",
      "Progres pembangunan",
      "Cerita kunjungan",
    ].map((t, i) => ({
      t,
      ok: ![6, 8, 13].includes(i),
      live: [0, 1, 2, 3, 4, 9, 10, 11].includes(i),
    })),
    target: [4, 4, 4, 4],
  };
};
let db = {
    leads: [],
    spend: [],
    adSpends: [],
    content: [],
    target: [4, 4, 4, 4],
    salesList: [],
    users: [],
    unitList: [],
  },
  dbReady = false,
  pageNum = 1,
  unitBlock = "",
  unitStatus = "",
  contentFmt = "",
  userRoleFilter = "",
  userStatusFilter = "",
  srcFilter = -1,
  modeFilter = -1,
  contentStatus = "",
  followupCat = -1,
  isPrinting = false,
  isSuperadmin = Boolean(cfg.user?.isSuperadmin),
  shellBuilt = false;

async function api(path, method = "GET", body = null) {
  const headers = { Accept: "application/json" };
  if (method !== "GET") {
    headers["Content-Type"] = "application/json";
    if (cfg.csrfHeader && cfg.csrfHash) {
      headers[cfg.csrfHeader] = cfg.csrfHash;
    }
  }
  const res = await fetch(`${baseUrl}${path}`, {
    method,
    headers,
    credentials: "same-origin",
    body: body ? JSON.stringify(body) : null,
  });
  let json = {};
  try {
    json = await res.json();
  } catch {
    json = {};
  }
  if (json.csrf_hash) {
    cfg.csrfHash = json.csrf_hash;
  }
  if (!res.ok || json.ok === false) {
    throw new Error(json.message || "Terjadi kesalahan pada server.");
  }
  return json;
}

async function loadDb() {
  try {
    const res = await api("/api/bootstrap");
    db = {
      leads: res.leads || [],
      spend: res.spend || [],
      adSpends: res.adSpends || [],
      content: res.content || [],
      target: res.target || [4, 4, 4, 4],
      salesList: res.salesList || [],
      users: res.users || [],
      unitList: res.unitList || [],
    };
    if (Array.isArray(res.sales) && res.sales.length) {
      team = res.sales;
    }
    if (Array.isArray(res.units) && res.units.length) {
      units = res.units;
    }
    if (typeof res.isSuperadmin === "boolean") {
      isSuperadmin = res.isSuperadmin;
    }
    if (res.userRole && cfg.user) {
      cfg.user.role = res.userRole;
    }
    dbReady = true;
    render();
  } catch (err) {
    dbReady = true;
    render();
    toast(err.message || "Gagal memuat data dari database.");
  }
}

function persist() {
  // Data dipersistensikan langsung ke database melalui API.
}
const params = new URLSearchParams(location.search);
let pg = Number(document.body.dataset.page ?? 0),
  period = 1,
  dateFrom = iso(today - 13),
  dateTo = iso(today),
  tab = Number(params.get("tab") ?? 0),
  owner = Number(params.get("owner") ?? -1),
  stage = Number(params.get("stage") ?? -1),
  q = "",
  limit = 20,
  metric = 0,
  tm;
const data = () => db.leads,
  find = (id) => data().find((x) => x.id == id),
  hasDeal = (x) => x.s >= 6 && x.s <= 8,
  openTask = (x) => x.next != null && x.s < 8,
  base = () =>
    period === 4
      ? Math.min(num(dateFrom) || today - 13, num(dateTo) || today)
      : period === 3
        ? monthStart
        : today - [6, 13, 29][period],
  endDay = () =>
    period === 4
      ? Math.max(num(dateFrom) || today - 13, num(dateTo) || today)
      : today,
  dateIn = (d, a = base(), b = endDay()) => d != null && d >= a && d <= b,
  count = (k, arr = data(), a = base(), b = endDay()) =>
    arr.filter((x) => dateIn(x[k], a, b)).length,
  sum = (arr, k) => arr.reduce((a, x) => a + x[k], 0),
  init = (name) =>
    esc(
      name
        .split(/\s+/)
        .slice(0, 2)
        .map((n) => n[0])
        .join("")
        .toUpperCase(),
    ),
  avatar = (name) => `<span class="avatar">${init(name)}</span>`;
const tag = (v, cls = "") => `<span class="tag ${cls}">${esc(v)}</span>`,
  status = (x) =>
    tag(
      stages[x.s],
      [
        "blue",
        "",
        "",
        "gold",
        "blue",
        "gold",
        "gold",
        "mint",
        "mint",
        "red",
        "red",
      ][x.s],
    );
const opts = (a, v, start = 0) =>
    a
      .map(
        (x, i) =>
          `<option value="${i + start}" ${i + start == v ? "selected" : ""}>${esc(x)}</option>`,
      )
      .join(""),
  optText = (a, v) =>
    a
      .map((x) => `<option ${x == v ? "selected" : ""}>${esc(x)}</option>`)
      .join(""),
  table = (head, rows) =>
    `<div class="tablebox"><table><thead><tr>${head.map((t) => `<th>${t}</th>`).join("")}</tr></thead><tbody>${rows.join("")}</tbody></table>${!rows.length ? '<div class="empty">Belum ada data untuk pilihan ini.</div>' : ""}</div>`,
  tr = (cells, id) =>
    `<tr ${id ? `data-open="${id}" onclick="detail(${id})"` : ""}>${cells.map((t) => `<td>${t}</td>`).join("")}</tr>`;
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
    } else if (nums[nums.length - 1] !== "<span>…</span>") {
      nums.push("<span>…</span>");
    }
  }
  const html = `<div class="pager"><span>Menampilkan ${from}–${to} dari ${total} data</span><div class="pager-btns"><button type="button" ${safePage <= 1 ? "disabled" : ""} onclick="${onPageFn}(${safePage - 1})">Prev</button>${nums.join("")}<button type="button" ${safePage >= pagesCount ? "disabled" : ""} onclick="${onPageFn}(${safePage + 1})">Next</button></div></div>`;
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
  const menuOrder = [0, 1, 2, 3, 4, 5, 8, 7];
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
    `<div class="topbar-left"><button class="icon-btn" onclick="toggleSidebar()" aria-label="Buka/Tutup Sidebar" title="Buka/Tutup Sidebar">${icon("menu", 20)}</button><span class="topbar-title">${esc(titles[pg] || "CRM")}</span></div><div class="topbar-right"><span class="topbar-name">${esc(userName)}</span><span class="topbar-sep" aria-hidden="true"></span><a href="${esc(logoutHref)}" class="logout-top" title="Keluar dari CRM">${icon("logout", 16)}<span>Keluar</span></a></div>`;
  $("#nav").innerHTML =
    `<div class="brand">${logo}<div><b>Bumi Citra</b><span>Regency</span></div></div>${menuOrder.map((i, idx) => {
      const grp = idx === 0 ? '<div class="group">UTAMA</div>' : idx === 1 ? '<div class="group">MASTER DATA</div>' : "";
      if (i === 5) {
        return `${grp}<div class="nav-drop${pg === 5 ? " open" : ""}" id="navMkt"><button type="button" class="nav-parent${pg === 5 ? " on" : ""}" data-drop="navMkt" data-default-pg="5" data-tip="Marketing" title="Marketing"><span class="nav-parent-left">${icon("ads")}<span class="nav-label">Marketing</span></span><span class="chev">${icon("chev", 16)}</span></button><div class="nav-sub">${mktSubs.map((m) => `<a href="${pages[5]}?tab=${m.t}" data-nav="5" data-tab="${m.t}" class="${pg === 5 && tab === m.t ? "on" : ""}"><span class="nav-label">${m.label}</span></a>`).join("")}</div></div>`;
      }
      return `${grp}<a href="${pages[i]}" data-nav="${i}" data-tip="${esc(navs[i])}" title="${esc(navs[i])}" class="${pg === i ? "on" : ""}">${icon(menuIcons[i])}<span class="nav-label">${navs[i]}</span></a>`;
    }).join("")}<div class="group">LAPORAN</div><div class="nav-drop${pg === 6 ? " open" : ""}" id="navLap"><button type="button" class="nav-parent${pg === 6 ? " on" : ""}" data-drop="navLap" data-default-pg="6" data-tip="Laporan" title="Laporan"><span class="nav-parent-left">${icon("chart")}<span class="nav-label">Laporan</span></span><span class="chev">${icon("chev", 16)}</span></button><div class="nav-sub">${reportSubs.map((r) => `<a href="${pages[6]}?tab=${r.t}" data-nav="6" data-tab="${r.t}" class="${pg === 6 && tab === r.t ? "on" : ""}"><span class="nav-label">${r.label}</span></a>`).join("")}</div></div>`;
  $("#foot").innerHTML =
    `<span><b>Bumi Citra Regency</b> · Sistem CRM &amp; Penjualan Properti</span><span>© ${new Date().getFullYear()}</span>`;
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
  const mktTitles = ["Marketing — Kanal & kampanye", "Marketing — Konten ASTA"];
  const pageTitle =
    pg === 6
      ? reportTitles[tab] || titles[6]
      : pg === 5
        ? mktTitles[tab] || titles[5]
        : titles[pg];
  let dated = [0, 6].includes(pg) || (pg === 5 && tab === 0),
    rangeLabel = fmt(base()) + " – " + fmt(endDay(), true),
    text = [
      rangeLabel,
      "Kelola data prospek & sumber masuk",
      "Jadwal tindak lanjut tim • " + fmt(today, true),
      "Kelola data unit properti per blok",
      "Kelola booking, pembayaran & KPR",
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
    ? `<div class="select">${icon("calendar", 18)}<select aria-label="Periode" onchange="setPeriod(this.value)">${opts(dates, period)}</select></div><div class="date-range"><input type="date" aria-label="Dari tanggal" value="${esc(iso(base()))}" max="${esc(iso(today))}" onchange="setDateRange(this.value, null)"><span class="muted">–</span><input type="date" aria-label="Sampai tanggal" value="${esc(iso(endDay()))}" max="${esc(iso(today))}" onchange="setDateRange(null, this.value)"></div>`
    : "";
  $("#app").innerHTML =
    `<div class="top between"><div><h1>${esc(pageTitle)}</h1><div class="sub">${text}</div></div><div class="tools">${dateControls}${topAction}</div></div>${!dbReady ? '<p class="note">Memuat data dari database...</p>' : ""}<div id="body"></div>`;
  [dash, prospects, agenda, inventory, sales, marketing, reports, usersPage, salesTeamPage][pg]();
}

const keys = ["c", "visit", "b", "sold"],
  labels = ["Prospek masuk", "Kunjungan", "Booking", "Unit terjual"],
  values = (k, arr = data()) =>
    Array.from({ length: Math.max(1, endDay() - base() + 1) }, (_, i) =>
      count(k, arr, base() + i, base() + i),
    ),
  line = (a, w, h, x = 0, y = 0, max = Math.max(...a, 1)) =>
    a.map((n, i) => [
      x + (w * i) / Math.max(a.length - 1, 1),
      y + h - (n * h) / max,
    ]);
function path(pts) {
  return pts
    .map(([x, y], i) =>
      i
        ? `C${(x + pts[i - 1][0]) / 2},${pts[i - 1][1]} ${(x + pts[i - 1][0]) / 2},${y} ${x},${y}`
        : `M${x},${y}`,
    )
    .join(" ");
}
function kpis() {
  return `<div class="kpis">${keys
    .map((k, i) => {
      let a = count(k),
        n = Math.max(1, endDay() - base() + 1),
        b = count(k, data(), base() - n, base() - 1),
        delta = b ? Math.round(((a - b) * 100) / b) : 0,
        col = ["#16795b", "#527bb9", "#b37e2e", "#8468b9"][i],
        bg = ["#def3e9", "#e8f0ff", "#fff0d5", "#f1ebff"][i],
        d = path(line(values(k), 100, 33, 0, 2));
      return `<div class="card kpi"><div class="row"><span class="ic" style="--fg:${col};--bg:${bg}">${icon(["people", "visit", "book", "home"][i])}</span>${labels[i]}</div><strong>${f(a)}</strong><svg class="spark" viewBox="0 0 100 39" preserveAspectRatio="none"><defs><linearGradient id="g${i}" x1="0" y1="0" x2="0" y2="1"><stop stop-color="${col}" stop-opacity=".21"/><stop offset="1" stop-color="${col}" stop-opacity="0"/></linearGradient></defs><path d="${d} L100 39H0Z" fill="url(#g${i})"/><path d="${d}" fill="none" stroke="${col}" stroke-linecap="round" stroke-width="1.8" vector-effect="non-scaling-stroke"/></svg><div class="foot"><span class="${delta < 0 ? "fall" : "rise"}">${b ? `${delta > 0 ? "+" : ""}${delta}%` : "—"}</span>vs ${n} hari sebelumnya</div></div>`;
    })
    .join("")}</div>`;
}
function trend() {
  let el = $("#trend");
  if (!el) return;
  let W = el.clientWidth,
    H = el.querySelector("svg").clientHeight,
    x = 28,
    y = 12,
    w = W - 51,
    h = H - 43,
    A = values(metric ? "b" : "c"),
    B = values(metric ? "sold" : "visit"),
    n = A.length,
    max = Math.max(4, Math.ceil(Math.max(...A, ...B) / 4) * 4);
  let p = line(A, w, h, x, y, max),
    s = line(B, w, h, x, y, max),
    br = Math.ceil((n - 1) / Math.max(3, Math.floor(w / 65)));
  el.innerHTML = `<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Grafik harian"><defs><linearGradient id="area" x1="0" y1="0" x2="0" y2="1"><stop stop-color="#299876" stop-opacity=".23"/><stop offset="1" stop-color="#299876" stop-opacity=".01"/></linearGradient></defs>${[0, 1, 2, 3, 4].map((i) => `<path d="M${x} ${y + (i * h) / 4}h${w}" stroke="#dbe6e0" stroke-dasharray="4 4"/><text x="0" y="${y + (i * h) / 4 + 4}">${max * (1 - i / 4)}</text>`).join("")}
${p.map(([u], i) => (i === n - 1 || (i % br === 0 && ((n - 1 - i) * w) / (n - 1) > 49) ? `<text x="${u}" y="${H - 4}" text-anchor="middle">${fmt(base() + i)}</text>` : "")).join("")}
<path d="${path(p)} L${x + w} ${y + h}H${x}Z" fill="url(#area)"/>
${[p, s].map((a, j) => `<path d="${path(a)}" stroke="${j ? "#d79e45" : "#107559"}" stroke-width="2.6" stroke-linecap="round" fill="none"/>${a.map(([u, v], i) => `<circle cx="${u}" cy="${v}" fill="${j ? "#d79e45" : "#107559"}" stroke="white" stroke-width="1.6" r="${i === a.length - 1 || n < 17 ? 4 : 2.5}"/>`).join("")}`).join("")}<path id="guide" stroke="#809e93" stroke-dasharray="4 4"/></svg><div hidden class="tip"></div>`;
  el.onpointermove = (e) => {
    let i = Math.max(
        0,
        Math.min(
          n - 1,
          Math.round(
            ((e.clientX - el.getBoundingClientRect().left - x) * (n - 1)) / w,
          ),
        ),
      ),
      tip = el.querySelector(".tip");
    $("#guide").setAttribute("d", `M${p[i][0]} ${y}v${h}`);
    tip.innerHTML = `<b>${fmt(base() + i)}</b><br>${labels[metric * 2]} ${A[i]}<br>${labels[metric * 2 + 1]} ${B[i]}`;
    tip.hidden = false;
    tip.style.left =
      Math.max(0, Math.min(W - tip.offsetWidth, p[i][0] + 8)) + "px";
  };
  el.onpointerleave = () => {
    el.querySelector(".tip").hidden = true;
    $("#guide").removeAttribute("d");
  };
}
window.addEventListener("resize", trend);
function pieHover(idx) {
  const box = $("#piebox");
  if (!box) return;
  const total = Number(box.dataset.total || 0);
  const counts = JSON.parse(box.dataset.counts || "[]");
  const center = box.querySelector(".center");
  const tip = box.querySelector(".tip");
  box.querySelectorAll("circle[data-src]").forEach((c) => {
    const i = Number(c.dataset.src);
    const active = idx === i;
    c.style.opacity = idx === -1 || active ? "1" : "0.35";
    c.setAttribute("stroke-width", active ? "20" : "17");
  });
  box.querySelectorAll(".piekeys > div").forEach((row, i) => {
    row.classList.toggle("on", idx === i);
  });
  if (idx >= 0 && idx < channels.length) {
    const k = counts[idx] || 0;
    const pct = total ? Math.round((k * 100) / total) : 0;
    if (center) {
      center.innerHTML = `<b>${k}</b><small>${esc(channels[idx])} · ${pct}%</small>`;
    }
    if (tip) {
      tip.innerHTML = `<b>${esc(channels[idx])}</b><br>${k} prospek (${pct}%)`;
      tip.hidden = false;
    }
  } else {
    if (center) center.innerHTML = `<b>${total}</b><small>Prospek</small>`;
    if (tip) tip.hidden = true;
  }
}
function sources() {
  let a = channels.map((_, i) =>
      count(
        "c",
        data().filter((x) => x.src === i),
      ),
    ),
    n = count("c"),
    v = 0,
    best = a.indexOf(Math.max(...a));
  return `<section class="card"><h2>Sumber prospek</h2><div class="sub">Berdasarkan kanal pertama</div><div class="piebox" id="piebox" data-total="${n}" data-counts='${JSON.stringify(a)}'><div class="pie"><svg viewBox="0 0 120 120">${a
    .map((k, i) => {
      let len = (100 * k) / (n || 1),
        u = v;
      v += len;
      return `<circle data-src="${i}" cx="60" cy="60" r="49" pathLength="100" fill="none" stroke-width="17" transform="rotate(-90 60 60)" stroke="${colors[i]}" stroke-dasharray="${Math.max(0, len - 0.56)} 100" stroke-dashoffset="${-u}" style="cursor:pointer;transition:opacity .15s,stroke-width .15s" onpointerenter="pieHover(${i})" onpointerleave="pieHover(-1)"><title>${channels[i]} · ${k}</title></circle>`;
    })
    .join(
      "",
    )}</svg><div class="center"><b>${n}</b><small>Prospek</small></div><div hidden class="tip pie-tip"></div></div><div class="piekeys">${channels.map((c, i) => `<div class="between" style="cursor:pointer" onpointerenter="pieHover(${i})" onpointerleave="pieHover(-1)"><span class="key"><i class="dot" style="background:${colors[i]}"></i>${c}</span><b>${a[i]}</b></div>`).join("")}</div></div><div class="fine">${n ? `<b>${channels[best]}</b> menyumbang ${Math.round((a[best] * 100) / n)}% prospek.` : "Belum ada prospek."}</div></section>`;
}
const tasks = () =>
    data()
      .filter(openTask)
      .sort((a, b) => a.next - b.next || a.time.localeCompare(b.time)),
  when = (x) =>
    x.next == null
      ? "—"
      : tag(
          (x.next < today
            ? fmt(x.next)
            : x.next === today
              ? "Hari ini"
              : fmt(x.next)) +
            " · " +
            x.time,
          x.next < today ? "red" : x.next === today ? "gold" : "blue",
        );
function targets(readOnly = false) {
  let a = team.map((_, i) =>
      count(
        "sold",
        data().filter((x) => x.pic === i),
        monthStart,
        today,
      ),
    ),
    n = a.reduce((u, v) => u + v),
    b = db.target.reduce((u, v) => u + v);
  return `<section class="card"><div class="between"><h2>Target penjualan</h2>${readOnly ? "" : '<button class="link" onclick="targetEdit()">Atur target</button>'}</div><div class="sub">Bulan ini · ${n} dari ${b} unit terjual</div>${team.map((t, i) => `<div class="target"><div class="between"><b>${t}</b><span>${a[i]} / ${db.target[i]} unit</span></div><div class="progress"><i style="width:${Math.min(100, (a[i] * 100) / db.target[i])}%"></i></div></div>`).join("")}</section>`;
}
function dash() {
  let T = tasks().filter((x) => x.next <= today);
  $("#body").innerHTML =
    kpis() +
    `<div class="grid"><section class="card"><div class="between"><h2>Tren aktivitas</h2><select class="mini" aria-label="Jenis grafik" onchange="metric=+this.value;dash()">${opts(["Prospek & kunjungan", "Booking & penjualan"], metric)}</select></div><div class="legend"><span><i class="dot" style="background:#107559"></i>${labels[2 * metric]}</span><span><i class="dot" style="background:#d79e45"></i>${labels[1 + 2 * metric]}</span></div><div class="chart" id="trend"><svg></svg></div></section>${sources()}</div><div class="grid"><section class="card"><div class="between"><h2>Prioritas tindak lanjut</h2><button class="link" onclick="go(2,1)">Lihat semua</button></div><div class="sub">${T.filter((x) => x.next < today).length} terlambat · ${T.filter((x) => x.next === today).length} hari ini</div><div class="list">${
      T.slice(0, 4)
        .map(
          (x) =>
            `<button class="item" onclick="detail(${x.id})"><div class="name">${avatar(x.name)}<div><b>${esc(x.name)}</b><small>${esc(x.action)} · ${(team[x.pic] || "Sales").split(" ")[0]}</small></div></div>${when(x)}</button>`,
        )
        .join("") ||
      '<div class="empty">Semua agenda hari ini sudah selesai.</div>'
    }</div></section>${targets(true)}</div>`;
  trend();
}
const searchBar = (st = true) =>
  `<div class="tools"><input type="search" placeholder="Cari nama, kontak, atau unit" aria-label="Cari prospek" value="${esc(q)}" oninput="q=this.value;pageNum=1;rows()"><select aria-label="Sales" onchange="owner=+this.value;pageNum=1;rows()">${opts(["Semua sales", ...team], owner, -1)}</select>${st ? `<select aria-label="Tahap" onchange="stage=+this.value;pageNum=1;rows()">${opts(["Semua tahap", ...stages], stage, -1)}</select><select aria-label="Sumber" onchange="srcFilter=+this.value;pageNum=1;rows()">${opts(["Semua sumber", ...channels], srcFilter, -1)}</select>` : pg === 2 ? `<select aria-label="Filter jadwal" onchange="tab=+this.value;pageNum=1;rows()">${opts(["Semua agenda", "Sampai hari ini", "Terlambat", "Hari ini", "Akan datang", "Kunjungan"], tab)}</select><select aria-label="Tahap" onchange="stage=+this.value;pageNum=1;rows()">${opts(["Semua tahap", ...stages], stage, -1)}</select>` : pg === 4 ? `<select aria-label="Filter transaksi" onchange="tab=+this.value;pageNum=1;rows()">${opts(["Semua transaksi", "Booking aktif", "KPR", "Ada sisa tagihan", "Terjual", "Serah terima", "Dibatalkan"], tab)}</select><select aria-label="Skema bayar" onchange="modeFilter=+this.value;pageNum=1;rows()">${opts(["Semua skema", ...modes], modeFilter, -1)}</select>` : `<select aria-label="Tahap" onchange="stage=+this.value;pageNum=1;rows()">${opts(["Semua tahap", ...stages], stage, -1)}</select>`}</div>`;
function filter(a) {
  return a.filter(
    (x) =>
      (owner === -1 || x.pic === owner) &&
      (stage === -1 || stage === x.s) &&
      (pg !== 1 || srcFilter === -1 || srcFilter === x.src) &&
      (pg !== 4 || modeFilter === -1 || modeFilter === x.mode) &&
      `${x.phone} ${x.unit} ${x.name}`
        .toLowerCase()
        .includes(q.trim().toLowerCase()),
  );
}
const nm = (x) =>
  `<button class="link" onclick="event.stopPropagation();detail(${x.id})">${esc(x.name)}</button><small>${esc(x.phone)}</small>`;
function prospects() {
  $("#body").innerHTML =
    `<section class="card"><div class="card-toolbar">${searchBar(true)}<button class="btn primary" onclick="add()">${icon("plus", 18)}Tambah prospek</button></div><div id="rows"></div></section>`;
  rows();
}
function agenda() {
  $("#body").innerHTML =
    `<section class="card"><div class="card-toolbar">${searchBar(false)}</div><div id="rows"></div></section>`;
  rows();
}
function sales() {
  $("#body").innerHTML =
    `<section class="card"><div class="card-toolbar">${searchBar(false)}</div><div id="rows"></div></section>`;
  rows();
}
function rows() {
  let a = filter(
    pg === 1
      ? data().slice().reverse()
      : pg === 2
        ? tasks().filter(
            (x) =>
              [
                true,
                x.next <= today,
                x.next < today,
                x.next === today,
                x.next > today,
                x.s === 3,
              ][tab],
          )
        : data()
            .filter((x) =>
              tab === 6
                ? x.s === 10
                : hasDeal(x) &&
                  [
                    true,
                    x.s === 6,
                    x.mode === 0,
                    x.price > x.paid,
                    x.s === 7,
                    x.s === 8,
                  ][tab],
            )
            .reverse(),
  );
  let h =
    pg === 1
      ? ["Prospek", "Sumber", "Sales", "Tahap", "Agenda berikut", "Masuk"]
      : pg === 2
        ? ["Jadwal WIB", "Prospek", "Agenda", "Sales", "Tahap"]
        : [
            "Unit",
            "Pembeli",
            "Status",
            "Skema",
            "Harga neto",
            "Diterima",
            "Sisa",
            "Jatuh tempo",
          ];
  const paged = paginate(a, 10, pageNum, "goPage");
  $("#rows").innerHTML =
    `<div class="sub summary">${a.length} data · Klik nama untuk membuka detail dan mencatat perubahan.</div>` +
    table(
      h,
      paged.slice.map((x) =>
        tr(
          pg === 1
            ? [
                nm(x),
                channels[x.src],
                team[x.pic] || "—",
                status(x),
                when(x),
                fmt(x.c),
              ]
            : pg === 2
              ? [when(x), nm(x), esc(x.action), team[x.pic] || "—", status(x)]
              : [
                  x.unit,
                  nm(x),
                  status(x),
                  modes[x.mode] +
                    `<small>${esc([x.bank, x.loan].filter(Boolean).join(" · "))}</small>`,
                  money(x.price),
                  money(x.paid),
                  x.s === 10 ? "—" : money(x.price - x.paid),
                  x.due != null && x.s !== 10
                    ? tag(fmt(x.due, true), x.due < today ? "red" : "gold")
                    : "—",
                ],
          x.id,
        ),
      ),
    ) +
    paged.html;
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
function occupant(u) {
  return data().find((x) => hasDeal(x) && x.unit === u);
}
function inventory() {
  const names = ["Tersedia", "Booking", "Terjual", "Serah terima"];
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
    const s = p ? p.s - 5 : Math.max(0, names.indexOf(uObj.status));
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
    `<div class="stack"><section class="card"><div class="card-toolbar"><div class="tools"><input type="search" placeholder="Cari kode unit, tipe, atau catatan" aria-label="Cari unit" value="${esc(q)}" oninput="q=this.value;pageNum=1;keepFocus(inventory)"><select aria-label="Filter blok" onchange="unitBlock=this.value;pageNum=1;inventory()"><option value="">Semua blok</option>${blocks.map((b) => `<option value="${esc(b)}" ${unitBlock === b ? "selected" : ""}>Blok ${esc(b)}</option>`).join("")}</select><select aria-label="Filter status" onchange="unitStatus=this.value;pageNum=1;inventory()"><option value="">Semua (${all.length})</option>${names.map((n, i) => `<option value="${esc(n)}" ${unitStatus === n ? "selected" : ""}>${esc(n)} (${all.filter((x) => x.s === i).length})</option>`).join("")}</select></div><button class="btn primary" onclick="unitForm()">${icon("plus", 18)}Tambah unit</button></div><div class="units">${
      paged.slice
        .map(
          (x) =>
            `<button type="button" onclick="${x.p ? `detail(${x.p.id})` : `unitAction(${x.id},'${esc(x.code)}')`}" class="unit ${["mint", "gold", "blue", ""][x.s]}" style="${x.s === 3 ? "background:#e8eeec" : ""}">${esc(x.code)}<small>${names[x.s]}</small></button>`,
        )
        .join("") || '<div class="empty">Tidak ada unit untuk pilihan ini.</div>'
    }</div>${paged.html}</section></div>`;
}
function unitAction(id, code) {
  const u = db.unitList.find((x) => x.id === id);
  let a = data()
    .filter((x) => x.s === 5)
    .reverse();
  popup(
    `Unit ${code}`,
    `<p class="note">Tipe ${esc(u?.unit_type || "72/66")} · Harga dasar ${money(u?.base_price || 900000000)}</p><div class="actions" style="justify-content:flex-start;margin:14px 0"><button class="btn mini" type="button" onclick="unitForm(${id})">Edit unit</button><button class="btn mini danger" type="button" onclick="deleteUnit(${id},'${esc(code)}')">Hapus unit</button></div><h3 style="margin-top:8px">Pilih prospek negosiasi untuk booking</h3><div class="list">${a.map((x) => `<button class="item" onclick="detail(${x.id},'${esc(code)}')"><b>${esc(x.name)}</b> ${team[x.pic] || ""}</button>`).join("") || '<div class="empty">Belum ada prospek dalam tahap negosiasi.</div>'}</div>`,
  );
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
function choose(u) {
  let a = data()
    .filter((x) => x.s === 5)
    .reverse();
  popup(
    "Booking unit " + u,
    `<p class="note">Tipe 72/66 · Pilih prospek yang sudah masuk tahap negosiasi. Konfirmasi booking pada formulir berikutnya.</p><div class="list">${a.map((x) => `<button class="item" onclick="detail(${x.id},'${u}')"><b>${esc(x.name)}</b> ${team[x.pic]}</button>`).join("") || "Belum ada prospek dalam negosiasi."}</div>`,
  );
}

const by = (k, i) => data().filter((x) => x[k] === i);
function campaign() {
  return channels.map((s, i) => {
    let a = by("src", i),
      cost =
        i < 2
          ? db.spend
              .filter((r) => dateIn(r[0]))
              .reduce((u, v) => u + v[i + 1], 0)
          : null,
      n = count("c", a),
      vis = count("visit", a),
      b = count("b", a),
      sold = count("sold", a);
    return [
      s,
      ads[i],
      cost,
      n,
      n && cost != null ? Math.round(cost / n) : null,
      a.filter((x) => dateIn(x.c) && x.s >= 2 && x.s <= 8).length,
      vis,
      b,
      sold,
    ];
  });
}
const columns = [
  "Kanal",
  "Kampanye",
  "Biaya iklan",
  "Prospek",
  "CPL",
  "Layak aktif",
  "Visit",
  "Booking",
  "Terjual",
];
function marketing() {
  let a = campaign(),
    tot = a[0][2] + a[1][2],
    n = a[0][3] + a[1][3],
    c = db.content;
  if (tab) {
    const filteredContent = c.filter(
      (x) =>
        (!contentFmt || (x.format || "Feed") === contentFmt) &&
        (!contentStatus ||
          (contentStatus === "live"
            ? x.live
            : contentStatus === "ok"
              ? x.ok && !x.live
              : !x.ok)) &&
        `${x.code || ""} ${x.t}`
          .toLowerCase()
          .includes(q.trim().toLowerCase()),
    );
    const pagedC = paginate(filteredContent, 8, pageNum, "goPage");
    $("#body").innerHTML =
      `<div class="stack"><section class="card"><div class="legend" style="margin:0 0 14px"><b>Feed disetujui ${c.filter((x) => (x.format || "Feed") === "Feed" && x.ok).length}</b><b>Reels disetujui ${c.filter((x) => x.format === "Reels" && x.ok).length}</b><b>Sudah tayang ${c.filter((x) => x.live).length} / ${c.length}</b></div><div class="card-toolbar"><div class="tools"><input type="search" placeholder="Cari kode atau judul konten" value="${esc(q)}" oninput="q=this.value;pageNum=1;keepFocus(marketing)"><select onchange="contentFmt=this.value;pageNum=1;marketing()"><option value="">Semua format</option><option value="Feed" ${contentFmt === "Feed" ? "selected" : ""}>Feed</option><option value="Reels" ${contentFmt === "Reels" ? "selected" : ""}>Reels</option></select><select onchange="contentStatus=this.value;pageNum=1;marketing()"><option value="">Semua status</option><option value="ok" ${contentStatus === "ok" ? "selected" : ""}>Disetujui</option><option value="live" ${contentStatus === "live" ? "selected" : ""}>Sudah tayang</option><option value="draft" ${contentStatus === "draft" ? "selected" : ""}>Belum disetujui</option></select></div><button class="btn primary" onclick="contentForm()">${icon("plus", 18)}Tambah konten</button></div>${table(
        ["ID", "Judul", "Format", "Disetujui BCR", "Sudah tayang", "Aksi"],
        pagedC.slice.map((x) => {
          const origIdx = c.findIndex((item) => item.id === x.id);
          return tr([
            esc(x.code || `K-${x.id}`),
            esc(x.t),
            esc(x.format || "Feed"),
            ...["ok", "live"].map(
              (k) =>
                `<label class="check"><input type="checkbox" aria-label="${esc(x.t)} ${k === "ok" ? "disetujui" : "tayang"}" ${x[k] ? "checked" : ""} ${(k === "live" && !x.ok) || (k === "ok" && x.live) ? "disabled" : ""} onchange="toggleContent(${origIdx},'${k}',this.checked)">${x[k] ? "Ya" : "Belum"}</label>`,
            ),
            `<div class="row-actions"><button class="btn mini" onclick="contentForm(${x.id})">Edit</button><button class="btn mini danger" onclick="deleteContent(${x.id},'${esc(x.t)}')">Hapus</button></div>`,
          ]);
        }),
      )}${pagedC.html}</section></div>`;
    return;
  }

  const filteredSpends = (db.adSpends || []).filter((s) =>
    !q.trim() || (s.spend_date || "").includes(q.trim()),
  );
  const pagedS = paginate(filteredSpends, 7, pageNum, "goPage");
  $("#body").innerHTML =
    `<div class="stack"><div class="cols"><div class="card"><div class="sub">Biaya Meta dan TikTok (${dates[period]})</div><div class="number">${money(tot)}</div></div><div class="card"><div class="sub">Biaya rata-rata per prospek iklan</div><div class="number">${n ? money(tot / n) : "—"}</div></div></div><section class="card"><h2>Performa tiap kanal</h2><div class="sub">Prospek dihitung saat masuk. Visit, booking dan penjualan dihitung pada tanggal kejadiannya.</div>${table(
      columns,
      a.map((r) =>
        tr(
          r.map((v, i) =>
            v == null ? "—" : [2, 4].includes(i) ? money(v) : v,
          ),
        ),
      ),
    )}</section><section class="card"><div class="card-toolbar"><div class="tools"><h2 style="margin-right:8px">Riwayat biaya iklan harian</h2><input type="search" placeholder="Filter tanggal (YYYY-MM-DD)" value="${esc(q)}" oninput="q=this.value;pageNum=1;keepFocus(marketing)"></div><button class="btn primary" onclick="cost()">${icon("plus", 18)}Input biaya iklan</button></div>${table(
      ["Tanggal", "Meta Ads", "TikTok Ads", "Total", "Aksi"],
      pagedS.slice.map((s) =>
        tr([
          fmt(s.day_num, true),
          money(s.meta_cost),
          money(s.tiktok_cost),
          `<b>${money(s.meta_cost + s.tiktok_cost)}</b>`,
          `<div class="row-actions"><button class="btn mini" onclick="cost('${esc(s.spend_date)}')">Edit</button><button class="btn mini danger" onclick="deleteAdSpend(${s.id},'${esc(s.spend_date)}')">Hapus</button></div>`,
        ]),
      ),
    )}${pagedS.html}</section></div>`;
}
function contentForm(id = null) {
  const item = id ? db.content.find((x) => x.id === id) : null;
  form(
    item ? `Edit konten ${item.code}` : "Tambah konten marketing",
    field(
      "Kode konten",
      "code",
      item?.code || "",
      "text",
      `required maxlength="20" ${item ? "readonly" : 'placeholder="Contoh: F-10 / R-06"'}`,
    ) +
      sel(
        "Format",
        "format",
        optText(["Feed", "Reels"], item?.format || "Feed"),
      ) +
      field(
        "Judul konten",
        "title",
        item?.t || "",
        "text",
        'required maxlength="150"',
        "wide",
      ),
    async (v) => {
      if (item) {
        const res = await api(`/api/contents/${item.id}`, "PUT", v);
        if (res.content) {
          item.t = res.content.title;
          item.format = res.content.format;
        }
      } else {
        const res = await api("/api/contents", "POST", v);
        if (res.content) {
          db.content.push({
            id: +res.content.id,
            code: res.content.code,
            t: res.content.title,
            format: res.content.format,
            ok: Boolean(+res.content.is_approved),
            live: Boolean(+res.content.is_live),
          });
        }
      }
    },
    item ? "Simpan perubahan" : "Simpan konten",
  );
}
function deleteContent(id, title) {
  confirmPopup(
    "Hapus konten marketing?",
    `Konten "${title}" akan dihapus dari daftar.`,
    async () => {
      await api(`/api/contents/${id}`, "DELETE");
      db.content = db.content.filter((x) => x.id !== id);
      marketing();
      toast("Konten dihapus.");
    },
  );
}
function deleteAdSpend(id, dateStr) {
  confirmPopup(
    `Hapus biaya iklan ${dateStr}?`,
    `Catatan biaya iklan tanggal ${dateStr} akan dihapus.`,
    async () => {
      await api(`/api/ad-spends/${id}`, "DELETE");
      db.adSpends = (db.adSpends || []).filter((x) => x.id !== id);
      const dNum = num(dateStr);
      db.spend = db.spend.filter((x) => x[0] !== dNum);
      marketing();
      toast("Biaya iklan dihapus.");
    },
  );
}
const rep = () =>
  team.map((t, i) => {
    let a = by("pic", i);
    return [
      t,
      ...keys.map((k) => count(k, a)),
      sum(
        a.filter((x) => dateIn(x.sold)),
        "price",
      ),
      a.filter((x) => x.s === 10 && dateIn(x.cancel)).length,
    ];
  });
const rh = [
  "Sales",
  "Prospek",
  "Visit",
  "Booking",
  "Terjual",
  "Nilai penjualan",
  "Batal",
];
function getReportFilteredDeals() {
  return data()
    .filter(
      (x) =>
        (owner === -1 || x.pic === owner) &&
        (stage === -1 || x.s === stage) &&
        (srcFilter === -1 || x.src === srcFilter) &&
        (dateIn(x.c) || dateIn(x.b) || dateIn(x.sold)) &&
        `${x.name} ${x.phone} ${x.unit || ""}`
          .toLowerCase()
          .includes(q.trim().toLowerCase()),
    )
    .reverse();
}
function getReportFollowups() {
  const cats = [
    ["Agenda terlambat", tasks().filter((x) => x.next < today)],
    ["Booking belum terjual", data().filter((x) => x.s === 6)],
    ["KPR dalam proses", data().filter((x) => x.s === 6 && !x.mode)],
    ["Menunggu serah terima", data().filter((x) => x.s === 7)],
  ];
  let sourceList;
  if (followupCat === -1) {
    const seen = new Set();
    sourceList = [];
    cats.forEach(([, arr]) => {
      arr.forEach((x) => {
        if (!seen.has(x.id)) {
          seen.add(x.id);
          sourceList.push(x);
        }
      });
    });
  } else {
    sourceList = cats[followupCat]?.[1] || [];
  }
  const allCount = new Set(cats.flatMap(([, arr]) => arr.map((x) => x.id))).size;
  const list = sourceList.filter(
    (x) =>
      (owner === -1 || x.pic === owner) &&
      `${x.name} ${x.phone} ${x.unit || ""}`
        .toLowerCase()
        .includes(q.trim().toLowerCase()),
  );
  return { cats, list, allCount };
}
function printReport() {
  isPrinting = true;
  reports();
  setTimeout(() => {
    window.print();
    isPrinting = false;
    reports();
  }, 60);
}
function reports() {
  let a = rep(),
    b = data().filter((x) => dateIn(x.sold)),
    c = data().filter((x) => dateIn(x.b)),
    due = data().filter((x) => hasDeal(x) && x.due != null && x.due < today);

  const filterSummary = [
    `Periode: ${fmt(base())} – ${fmt(endDay(), true)}`,
    owner !== -1 ? `Sales: ${team[owner] || "-"}` : "Sales: Semua",
    tab === 1 ? `Tahap: ${stage !== -1 ? stages[stage] : "Semua"}` : null,
    tab === 1 ? `Sumber: ${srcFilter !== -1 ? channels[srcFilter] : "Semua"}` : null,
    q.trim() ? `Pencarian: "${q.trim()}"` : null,
  ]
    .filter(Boolean)
    .join(" · ");

  if (tab === 1) {
    const filteredDeals = getReportFilteredDeals();
    const pagedR = isPrinting
      ? { slice: filteredDeals, html: "" }
      : paginate(filteredDeals, 10, pageNum, "goPage");
    $("#body").innerHTML =
      `<section class="card"><div class="print-only">${esc(filterSummary)} · Total: ${filteredDeals.length} data</div><div class="card-toolbar"><div class="tools"><input type="search" placeholder="Cari nama, kontak, atau unit" value="${esc(q)}" oninput="q=this.value;pageNum=1;keepFocus(reports)"><select onchange="owner=+this.value;pageNum=1;reports()">${opts(["Semua sales", ...team], owner, -1)}</select><select onchange="stage=+this.value;pageNum=1;reports()">${opts(["Semua tahap", ...stages], stage, -1)}</select><select onchange="srcFilter=+this.value;pageNum=1;reports()">${opts(["Semua sumber", ...channels], srcFilter, -1)}</select></div></div>${table(
        ["Prospek", "Sumber", "Sales", "Tahap", "Unit", "Harga Neto", "Diterima", "Masuk"],
        pagedR.slice.map((x) =>
          tr([
            `<b>${esc(x.name)}</b><small>${esc(x.phone)}</small>`,
            channels[x.src],
            esc(team[x.pic] || "—"),
            status(x),
            esc(x.unit || "—"),
            x.price ? money(x.price) : "—",
            x.paid ? money(x.paid) : "—",
            fmt(x.c, true),
          ]),
        ),
      )}${pagedR.html}</section>`;
    return;
  }

  if (tab === 2) {
    const { cats, list, allCount } = getReportFollowups();
    const pagedF = isPrinting
      ? { slice: list, html: "" }
      : paginate(list, 10, pageNum, "goPage");
    const catNotes = [
      "Melewati tanggal jadwal",
      "Tahap booking aktif",
      "Proses berkas & bank",
      "Menunggu jadwal BAST",
    ];
    const catLabel = followupCat === -1 ? "Semua kategori" : cats[followupCat]?.[0] || "";
    $("#body").innerHTML =
      `<div class="stack"><div class="kpis no-print">${cats
        .map(
          ([t, arr], idx) =>
            `<div class="card kpi"><div class="row">${t}</div><strong>${arr.length}</strong><div class="foot">${catNotes[idx] || ""}</div></div>`,
        )
        .join("")}</div><section class="card"><div class="print-only">Kategori: ${esc(catLabel)} · ${esc(filterSummary)} · Total: ${list.length} data</div><div class="card-toolbar"><div class="tools"><input type="search" placeholder="Cari nama, kontak, atau unit" value="${esc(q)}" oninput="q=this.value;pageNum=1;keepFocus(reports)"><select aria-label="Kategori tindak lanjut" onchange="followupCat=+this.value;pageNum=1;reports()"><option value="-1" ${followupCat === -1 ? "selected" : ""}>Semua kategori (${allCount})</option>${cats.map(([t, arr], idx) => `<option value="${idx}" ${followupCat === idx ? "selected" : ""}>${esc(t)} (${arr.length})</option>`).join("")}</select><select aria-label="Sales" onchange="owner=+this.value;pageNum=1;reports()">${opts(["Semua sales", ...team], owner, -1)}</select></div></div>${table(
        ["Prospek", "Sales", "Tahap", "Unit", "Agenda / Keterangan", "Jadwal"],
        pagedF.slice.map((x) =>
          tr([
            `<b>${esc(x.name)}</b><small>${esc(x.phone)}</small>`,
            esc(team[x.pic] || "—"),
            status(x),
            esc(x.unit || "—"),
            esc(x.action || x.loan || "—"),
            when(x),
          ]),
        ),
      )}${pagedF.html}</section></div>`;
    return;
  }

  $("#body").innerHTML =
    `<div class="stack"><div class="print-only">${esc(filterSummary)}</div><div class="cols"><div class="card"><div class="sub">Nilai penjualan periode ini</div><div class="number">${money(sum(b, "price"))}</div><div class="sub">${b.length} unit terjual · ${c.length} booking bruto</div></div><div class="card"><div class="sub">Sisa pembayaran semua transaksi aktif</div><div class="number">${money(
      data()
        .filter(hasDeal)
        .reduce((u, x) => u + x.price - x.paid, 0),
    )}</div><div class="sub">${due.length} transaksi melewati tanggal tagih berikutnya</div></div></div><div class="card"><h2>Rekap tim sales</h2>${table(
      rh,
      [...a, ["Total", ...rh.slice(1).map((_, i) => sum(a, i + 1))]].map((r) =>
        tr(r.map((v, i) => (i === 5 ? money(v) : v))),
      ),
    )}<div class="fine">Angka dihitung dari data periode ${fmt(base())} – ${fmt(endDay(), true)}.</div></div>${targets(true)}</div>`;
}
function salesTeamPage() {
  const allSales = db.salesList || [];
  const filtered = allSales.filter((s) =>
    `${s.pic_name} ${s.period_month}`
      .toLowerCase()
      .includes(q.trim().toLowerCase()),
  );
  const pagedS = paginate(filtered, 10, pageNum, "goPage");
  $("#body").innerHTML =
    `<section class="card"><div class="card-toolbar"><div class="tools"><input type="search" placeholder="Cari nama sales" value="${esc(q)}" oninput="q=this.value;pageNum=1;keepFocus(salesTeamPage)"></div><button class="btn primary" onclick="saleForm()">${icon("plus", 18)}Tambah sales</button></div>${table(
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
  const filtered = allUsers.filter(
    (u) =>
      (!userRoleFilter || u.role === userRoleFilter) &&
      (userStatusFilter === "" || String(u.is_active) === userStatusFilter) &&
      `${u.name} ${u.email} ${u.role}`
        .toLowerCase()
        .includes(q.trim().toLowerCase()),
  );
  const pagedU = paginate(filtered, 10, pageNum, "goPage");
  const head = isSuperadmin
    ? ["Nama", "Email", "Peran", "Status", "Aksi"]
    : ["Nama", "Email", "Peran", "Status"];
  $("#body").innerHTML =
    `<section class="card">${!isSuperadmin ? '<p class="note" style="margin-bottom:14px">Mode lihat saja — hanya <b>Superadmin</b> yang dapat menambah user, mengubah role/kata sandi, atau menonaktifkan akun.</p>' : ""}<div class="card-toolbar"><div class="tools"><input type="search" placeholder="Cari nama atau email" value="${esc(q)}" oninput="q=this.value;pageNum=1;keepFocus(usersPage)"><select onchange="userRoleFilter=this.value;pageNum=1;usersPage()"><option value="">Semua peran</option>${["Superadmin", "Admin"].map((r) => `<option value="${r}" ${userRoleFilter === r ? "selected" : ""}>${r}</option>`).join("")}</select><select onchange="userStatusFilter=this.value;pageNum=1;usersPage()"><option value="">Semua status</option><option value="1" ${userStatusFilter === "1" ? "selected" : ""}>Aktif</option><option value="0" ${userStatusFilter === "0" ? "selected" : ""}>Nonaktif</option></select></div>${isSuperadmin ? `<button class="btn primary" onclick="userForm()">${icon("plus", 18)}Tambah user</button>` : ""}</div>${table(
      head,
      pagedU.slice.map((u) => {
        const cols = [
          `<div class="name">${avatar(u.name)}<b>${esc(u.name)}</b></div>`,
          esc(u.email),
          tag(u.role, u.role === "Superadmin" ? "gold" : "blue"),
          Number(u.is_active) === 1
            ? tag("Aktif", "mint")
            : tag("Nonaktif", "red"),
        ];
        if (isSuperadmin) {
          cols.push(
            `<div class="row-actions"><button class="btn mini" onclick="userForm(${u.id})">Edit</button><button class="btn mini danger" onclick="deleteUser(${u.id},'${esc(u.name)}')">Hapus</button></div>`,
          );
        }
        return tr(cols);
      }),
    )}${pagedU.html}</section>`;
}
function saleForm(id = null) {
  const s = id ? (db.salesList || []).find((x) => Number(x.id) === Number(id)) : null;
  const curMonth = iso(today).slice(0, 7);
  form(
    s ? `Edit sales ${s.pic_name}` : "Tambah sales",
    field("Nama sales", "pic_name", s?.pic_name || "", "text", 'required maxlength="120"', "wide") +
      field("Target unit / bulan", "target_units", s?.target_units ?? 4, "number", 'required min="1" max="200"') +
      field("Periode (YYYY-MM)", "period_month", s?.period_month || curMonth, "text", 'required pattern="\\d{4}-\\d{2}" maxlength="7"'),
    async (v) => {
      if (s) {
        const res = await api(`/api/sales/${s.id}`, "PUT", v);
        if (Array.isArray(res.salesList)) db.salesList = res.salesList;
        if (Array.isArray(res.sales) && res.sales.length) team = res.sales;
        if (Array.isArray(res.target)) db.target = res.target;
      } else {
        const res = await api("/api/sales", "POST", v);
        if (Array.isArray(res.salesList)) db.salesList = res.salesList;
        if (Array.isArray(res.sales) && res.sales.length) team = res.sales;
        if (Array.isArray(res.target)) db.target = res.target;
      }
    },
    s ? "Simpan perubahan" : "Simpan sales",
  );
}
function deleteSale(id, name) {
  confirmPopup(
    `Hapus sales ${name}?`,
    `Data sales "${name}" akan dihapus permanen.`,
    async () => {
      const res = await api(`/api/sales/${id}`, "DELETE");
      if (Array.isArray(res.salesList)) db.salesList = res.salesList;
      if (Array.isArray(res.sales) && res.sales.length) team = res.sales;
      if (Array.isArray(res.target)) db.target = res.target;
      salesTeamPage();
      toast(`Sales ${name} dihapus.`);
    },
  );
}
function userForm(id = null) {
  if (!isSuperadmin) {
    toast("Hanya Superadmin yang dapat mengelola akun user.");
    return;
  }
  const u = id ? (db.users || []).find((x) => Number(x.id) === Number(id)) : null;
  form(
    u ? `Edit user ${u.name}` : "Tambah user",
    field("Nama lengkap", "name", u?.name || "", "text", 'required maxlength="120"') +
      field("Email", "email", u?.email || "", "email", 'required maxlength="191"') +
      sel("Peran", "role", optText(["Admin", "Superadmin"], u?.role || "Admin")) +
      sel(
        "Status akun",
        "is_active",
        `<option value="1" ${!u || Number(u.is_active) === 1 ? "selected" : ""}>Aktif</option><option value="0" ${u && Number(u.is_active) === 0 ? "selected" : ""}>Nonaktif</option>`,
      ) +
      field(
        u ? "Kata sandi baru (opsional)" : "Kata sandi",
        "password",
        "",
        "password",
        u ? 'minlength="4" placeholder="Kosongkan jika tidak diubah"' : 'required minlength="4"',
        "wide",
      ),
    async (v) => {
      if (u) {
        const res = await api(`/api/users/${u.id}`, "PUT", v);
        if (res.user) Object.assign(u, res.user);
      } else {
        const res = await api("/api/users", "POST", v);
        if (res.user) (db.users = db.users || []).push(res.user);
      }
    },
    u ? "Simpan perubahan" : "Simpan user",
  );
}
function deleteUser(id, name) {
  confirmPopup(
    `Hapus user ${name}?`,
    `Akun "${name}" akan dihapus permanen.`,
    async () => {
      const res = await api(`/api/users/${id}`, "DELETE");
      db.users = (db.users || []).filter((x) => Number(x.id) !== Number(id));
      if (Array.isArray(res.sales) && res.sales.length) team = res.sales;
      usersPage();
      toast(`User ${name} dihapus.`);
    },
  );
}
function download() {
  const fromStr = iso(base());
  const toStr = iso(endDay());
  let fname = `BCR_Laporan_Penjualan_${fromStr}_${toStr}.csv`;
  let arr = [];

  if (tab === 1) {
    fname = `BCR_Laporan_Transaksi_${fromStr}_${toStr}.csv`;
    const rowsList = getReportFilteredDeals();
    arr = [
      ["Bumi Citra Regency", "Laporan Transaksi & Prospek", fromStr, toStr],
      [
        "Filter Sales",
        owner !== -1 ? team[owner] || "-" : "Semua",
        "Filter Tahap",
        stage !== -1 ? stages[stage] : "Semua",
        "Filter Sumber",
        srcFilter !== -1 ? channels[srcFilter] : "Semua",
        "Pencarian",
        q.trim() || "-",
      ],
      [],
      [
        "No",
        "Nama Prospek",
        "No. WhatsApp",
        "Sumber",
        "Sales",
        "Tahap",
        "Unit",
        "Skema Bayar",
        "Harga Neto (Rp)",
        "Diterima (Rp)",
        "Sisa (Rp)",
        "Tanggal Masuk",
      ],
      ...rowsList.map((x, idx) => [
        idx + 1,
        x.name,
        x.phone,
        channels[x.src] || "-",
        team[x.pic] || "-",
        stages[x.s] || "-",
        x.unit || "-",
        x.unit ? modes[x.mode] || "-" : "-",
        x.price || 0,
        x.paid || 0,
        x.unit && x.s !== 10 ? Math.max(0, x.price - x.paid) : 0,
        iso(x.c),
      ]),
    ];
  } else if (tab === 2) {
    fname = `BCR_Laporan_Tindak_Lanjut_${fromStr}_${toStr}.csv`;
    const { cats, list } = getReportFollowups();
    arr = [
      [
        "Bumi Citra Regency",
        "Laporan Tindak Lanjut",
        followupCat === -1 ? "Semua kategori" : cats[followupCat]?.[0] || "-",
        toStr,
      ],
      [
        "Filter Sales",
        owner !== -1 ? team[owner] || "-" : "Semua",
        "Pencarian",
        q.trim() || "-",
      ],
      [],
      ["No", "Nama Prospek", "No. WhatsApp", "Sales", "Tahap", "Unit", "Agenda / Keterangan", "Jadwal"],
      ...list.map((x, idx) => [
        idx + 1,
        x.name,
        x.phone,
        team[x.pic] || "-",
        stages[x.s] || "-",
        x.unit || "-",
        x.action || x.loan || "-",
        x.next != null ? `${iso(x.next)} ${x.time || ""}`.trim() : "-",
      ]),
    ];
  } else {
    const a = rep();
    arr = [
      ["Bumi Citra Regency", "Laporan Penjualan Tim", fromStr, toStr],
      [],
      ["Sales", "Prospek", "Visit", "Booking", "Terjual", "Nilai Penjualan (Rp)", "Batal"],
      ...a,
      ["Total", ...rh.slice(1).map((_, i) => sum(a, i + 1))],
      [],
      ["Target Penjualan Bulan Ini"],
      ["Sales", "Terjual Bulan Ini", "Target (Unit)"],
      ...team.map((t, i) => [
        t,
        count("sold", data().filter((x) => x.pic === i), monthStart, endDay()),
        db.target[i] ?? 4,
      ]),
    ];
  }

  let file = new Blob(
      [
        "\ufeffsep=;\r\n" +
          arr
            .map((r) =>
              r
                .map((v) => `"${String(v ?? "").replaceAll('"', '""')}"`)
                .join(";"),
            )
            .join("\r\n"),
      ],
      { type: "text/csv;charset=utf-8;" },
    ),
    a = document.createElement("a");
  a.href = URL.createObjectURL(file);
  a.download = fname;
  a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 1500);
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
async function toggleContent(idx, key, val) {
  const item = db.content[idx];
  if (!item) return;
  const prev = item[key];
  item[key] = val;
  try {
    await api(`/api/contents/${item.id}`, "PUT", { [key]: val });
    marketing();
    toast("Status konten diperbarui.");
  } catch (err) {
    item[key] = prev;
    marketing();
    toast(err.message || "Gagal memperbarui konten.");
  }
}
function help() {
  popup(
    "Panduan BCR CRM",
    `<p class="note">Seluruh data prospek, agenda, stok unit, transaksi, marketing, dan user tersimpan langsung di database.</p><div class="log"><h3>Alur kerja CRM</h3><p>1. Tambahkan prospek baru, pilih sales penanggung jawab, dan jadwalkan tindak lanjut.</p><p>2. Klik nama prospek untuk mencatat hasil tindak lanjut dan memindahkan tahap hingga Negosiasi.</p><p>3. Pada tahap Booking, pilih unit tersedia dan metode bayar, lalu kelola progres KPR/pembayaran di menu Transaksi.</p><p>4. Kelola biaya iklan &amp; konten di Marketing, pantau rekap di Laporan, dan kelola akun tim di Tim &amp; User.</p></div><div class="actions"><button class="btn" onclick="loadDb();$('#modal').close();toast('Data dimuat ulang.')">Muat ulang data</button><button class="btn primary" onclick="$('#modal').close()">Mengerti</button></div>`,
  );
}
function targetEdit() {
  form(
    "Target unit bulan ini",
    team
      .map((n, i) =>
        field(n, "t" + i, db.target[i], "number", 'required min="1" max="200"'),
      )
      .join(""),
    async (v) => {
      const res = await api("/api/targets", "POST", v);
      db.target = res.target || team.map((_, i) => +v["t" + i]);
    },
  );
}
function cost(dateStr = null) {
  const targetDay = dateStr ? num(dateStr) : today;
  let r = db.spend.find((a) => a[0] === targetDay) || [targetDay, 0, 0];
  form(
    "Biaya iklan harian",
    field(
      "Tanggal",
      "day",
      iso(targetDay),
      "date",
      `required min="${iso(today - 59)}" max="${iso(today)}" onchange="fillCost(this.value)"`,
      "wide",
    ) +
      channels
        .slice(0, 2)
        .map((s, i) =>
          field(
            s + " (Rp)",
            "c" + i,
            r[i + 1],
            "number",
            'min="0" max="1000000000" required',
          ),
        )
        .join("") +
      '<div class="note wide">Nilai ini menggantikan biaya pada tanggal yang dipilih.</div>',
    async (v) => {
      const res = await api("/api/ad-spends", "POST", v);
      let d = res.day_num ?? num(v.day);
      db.spend = db.spend.filter((a) => a[0] !== d).concat([[d, +v.c0, +v.c1]]);
      if (res.ad_spend) {
        const rec = {
          id: +res.ad_spend.id,
          spend_date: res.ad_spend.spend_date,
          day_num: d,
          meta_cost: +res.ad_spend.meta_cost,
          tiktok_cost: +res.ad_spend.tiktok_cost,
        };
        db.adSpends = [
          rec,
          ...(db.adSpends || []).filter((x) => x.id !== rec.id),
        ].sort((a, b) => b.day_num - a.day_num);
      }
    },
  );
}
function fillCost(date) {
  let a = db.spend.find((r) => r[0] === num(date));
  [0, 1].forEach(
    (i) => ($("#edit [name=c" + i + "]").value = a ? a[i + 1] : 0),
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
function add() {
  form(
    "Tambah prospek",
    field("Nama prospek", "name", "", "text", 'required maxlength="65"') +
      field(
        "Nomor WhatsApp",
        "phone",
        "",
        "tel",
        'required placeholder="08…" maxlength="20"',
      ) +
      sel("Sumber", "src", opts(channels, 0)) +
      sel("Sales", "pic", opts(team, 0)) +
      field(
        "Anggaran (Rp)",
        "budget",
        "",
        "number",
        'min="0" max="50000000000" placeholder="Opsional"',
      ) +
      sel("Rencana bayar", "mode", opts(modes, 0)) +
      schedule() +
      area("Catatan kebutuhan"),
    async (v) => {
      let phone = v.phone.replace(/[\s()+-]/g, "").replace(/^0/, "62");
      if (!/^628\d{7,12}$/.test(phone))
        return "Isi nomor seluler dengan awalan 08 atau +628.";
      if (data().some((x) => x.phone === phone))
        return (
          "Nomor sudah ada. Telusuri kontak " + phone + " di menu Prospek."
        );
      if (!v.name.trim() || !v.action.trim()) return "Isi nama dan agenda.";
      const res = await api("/api/leads", "POST", {
        name: v.name.trim(),
        phone,
        src: +v.src,
        pic: +v.pic,
        next: v.next,
        time: v.time,
        action: v.action.trim(),
        budget: +v.budget || 0,
        mode: +v.mode,
        note: v.note.trim(),
      });
      if (res.lead) data().push(res.lead);
      if (pg === 1) {
        owner = stage = -1;
        q = "";
        limit = 20;
      }
    },
    "Simpan prospek",
  );
}

const loanSteps = [
  "Pemberkasan",
  "Diajukan",
  "Analisis",
  "SP3K",
  "Ditolak",
  "Akad",
];
function detail(id, uid = "") {
  let x = find(id),
    current = x.s,
    choices = [
      [0, 1, 2, 9],
      [1, 2, 3, 9],
      [2, 3, 4, 5, 9],
      [3, 2, 4, 9],
      [4, 5, 9],
      [5, 3, 6, 9],
      [6, 7, 10],
      [7, 8],
      [8],
      [9, 1],
      [10],
    ][current];
  const infoItems = [
    ["Kontak & Sumber", `${esc(x.phone)} · ${channels[x.src]}`],
    ["Sales", esc(team[x.pic] || "—")],
    [
      x.unit ? "Unit & Harga" : "Anggaran & Skema",
      x.unit
        ? `Unit ${esc(x.unit)} · ${money(x.price)}`
        : `${x.budget ? money(x.budget) : "Belum diisi"} · ${modes[x.mode]}`,
    ],
    [
      x.unit ? "Pembayaran" : "Jadwal aktif",
      x.unit
        ? `Diterima ${money(x.paid)}${x.price > x.paid ? ` (Sisa ${money(x.price - x.paid)})` : " (Lunas)"}`
        : openTask(x)
          ? `${esc(x.action)} · ${fmt(x.next, true)} ${x.time} WIB`
          : "Tidak ada jadwal",
    ],
  ];
  if (x.loan) {
    infoItems.push(["KPR", `${esc(x.bank)} · ${esc(x.loan)}`]);
  }
  if (x.unit && openTask(x)) {
    infoItems.push([
      "Jadwal aktif",
      `${esc(x.action)} · ${fmt(x.next, true)} ${x.time} WIB`,
    ]);
  }
  let info = `<div class="wide info-grid">${infoItems.map(([k, v]) => `<div class="info-item"><small>${k}</small><b>${v}</b></div>`).join("")}</div>`;
  let log = `<div class="log"><h3>Riwayat aktivitas</h3><div class="log-list">${x.logs
    .slice()
    .reverse()
    .map((l) => `<div class="log-item"><small>${fmt(l.d, true)}</small>${esc(l.t)}</div>`)
    .join("")}</div></div>`;
  if ([8, 10].includes(current)) {
    popup(x.name, info + `<p class="sub">${stages[x.s]}</p>` + log);
    return;
  }
  form(
    x.name,
    info +
      sel(
        "Tahap prospek",
        "s",
        choices
          .map(
            (i) =>
              `<option value="${i}" ${i === (uid ? 6 : current) ? "selected" : ""}>${stages[i]}</option>`,
          )
          .join(""),
        'onchange="fields()"',
      ) +
      sel(
        "Sales penanggung jawab",
        "pic",
        opts(team, x.pic),
        current >= 6 && current <= 7 ? "disabled" : "",
      ) +
      `<div class="wide fieldgrid" id="extra"></div>` +
      `<div class="sec-title">Catatan Tindak Lanjut</div>` +
      area("Hasil tindak lanjut atau alasan perubahan", "note", "required"),
    async (v) => {
      let s = +v.s,
        k = {
          ...x,
          s,
          pic: v.pic == null ? x.pic : +v.pic,
          next: s < 8 ? num(v.next) : null,
          action: v.action?.trim() || "",
          time: v.time || "",
        };
      if (!v.note.trim() || (s < 8 && !k.action))
        return "Isi hasil tindak lanjut dan agenda jika masih aktif.";
      if (s === 6 && current === 5) {
        if (!v.unit || occupant(v.unit))
          return "Unit sudah dipilih. Pilih unit lain.";
        if (+v.fee > +v.price) return "Booking fee melebihi harga neto.";
        if (+v.mode === 0 && !v.bank?.trim()) return "Isi bank tujuan.";
      }
      if ([6, 7].includes(current) && s !== 10) {
        const nextPaid = x.paid + (+v.pay || 0);
        if (nextPaid > x.price) return "Penerimaan melebihi sisa transaksi.";
        if (nextPaid < x.price && !v.due)
          return "Isi jatuh tempo pembayaran berikutnya.";
        if (s === 7 && x.mode === 0 && (v.loan || x.loan) !== "Akad")
          return "Pilih status Akad setelah proses KPR selesai.";
        if (s === 7 && x.mode === 1 && nextPaid !== x.price)
          return "Tunai keras perlu lunas sebelum ditandai terjual.";
        if (s === 8 && nextPaid !== x.price)
          return "Lunasi seluruh pembayaran sebelum serah terima.";
      }
      const res = await api(`/api/leads/${x.id}`, "PUT", {
        ...v,
        s,
        pic: k.pic,
      });
      if (res.lead) Object.assign(x, res.lead);
    },
    "Simpan perubahan",
  );
  $("#modal .inner").insertAdjacentHTML("beforeend", log);
  $("#modal .actions").insertAdjacentHTML(
    "afterbegin",
    `<button class="btn danger" type="button" onclick="removeLead(${x.id})">Hapus prospek</button>`,
  );
  window.fields = () => {
    let s = +$("#edit [name=s]").value,
      ht = "",
      check = (t) =>
        `<label class="check wide"><input required type="checkbox">${t}</label>`;
    if (s === 6 && current === 5) {
      ht =
        `<div class="sec-title">Detail Booking Unit</div>` +
        sel(
          "Unit tersedia",
          "unit",
          '<option value="">Pilih unit</option>' +
            optText(
              units.filter((u) => !occupant(u)),
              uid,
            ),
          "required",
        ) +
        sel(
          "Skema bayar",
          "mode",
          opts(modes, x.mode),
          'onchange="bankToggle()"',
        ) +
        field(
          "Harga neto (Rp)",
          "price",
          "",
          "number",
          'required min="1" max="50000000000"',
        ) +
        field(
          "Booking fee (Rp)",
          "fee",
          "",
          "number",
          'required min="1" max="50000000000"',
        ) +
        `<div id="bankbox"></div>` +
        field(
          "Jatuh tempo berikut",
          "due",
          iso(today + 7),
          "date",
          "required",
        ) +
        check("Finance telah memverifikasi booking fee.");
    } else if ([6, 7].includes(current) && s !== 10) {
      ht =
        `<div class="sec-title">Pembayaran &amp; KPR</div>` +
        (x.mode === 0 && current === 6
          ? sel("Tahap KPR", "loan", optText(loanSteps, x.loan))
          : "") +
        field(
          "Tambahan diterima (Rp)",
          "pay",
          0,
          "number",
          `min="0" max="${x.price - x.paid}" required`,
        ) +
        field(
          "Jatuh tempo jika belum lunas",
          "due",
          x.due != null ? iso(x.due) : "",
          "date",
        ) +
        `<div class="note wide">Sisa sebelum pembaruan ${money(x.price - x.paid)}. Masukkan hanya pembayaran baru yang sudah diverifikasi.</div>`;
      if (s === 7 && current === 6)
        ht += check(
          [
            "Akad sudah terlaksana dan bukti diperiksa.",
            "Pelunasan dan dokumen penjualan sudah diperiksa.",
            "Perjanjian dan pembayaran awal sudah diverifikasi.",
          ][x.mode],
        );
      if (s === 8)
        ht += check("Pemeriksaan unit selesai dan BAST sudah ditandatangani.");
    } else if (s === 10)
      ht = check(
        "Pembatalan disetujui dan penyelesaian dana dicatat terpisah. Unit akan tersedia kembali.",
      );
    if (s < 8)
      ht +=
        `<div class="sec-title">Jadwal Tindak Lanjut Berikutnya</div>` +
        schedule(
        s === current
          ? x
          : {
              action: [
                "Kontak pertama",
                "Konfirmasi kebutuhan",
                "Kirim penawaran",
                "Kunjungan ke lokasi",
                "Tanya hasil kunjungan",
                "Konfirmasi penawaran",
                "Periksa pembayaran",
                "Jadwalkan serah terima",
              ][s],
              next: today + 1,
            },
      );
    $("#extra").innerHTML = ht;
    $("#extra").style.display = ht ? "grid" : "none";
    if ($("#bankbox")) bankToggle();
  };
  fields();
}
function bankToggle() {
  $("#bankbox").innerHTML =
    +$("#edit [name=mode]").value === 0
      ? field("Bank tujuan", "bank", "", "text", 'required maxlength="42"')
      : "";
}
function removeLead(id) {
  const lead = find(id);
  confirmPopup(
    "Hapus prospek?",
    `Prospek "${lead?.name || ""}" beserta riwayat aktivitasnya akan dihapus permanen.`,
    async () => {
      await api(`/api/leads/${id}`, "DELETE");
      db.leads = db.leads.filter((x) => x.id !== id);
      render();
      toast("Prospek dihapus.");
    },
  );
}
loadDb();
