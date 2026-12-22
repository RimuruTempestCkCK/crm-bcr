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
  isSales = Boolean(cfg.user?.isSales),
  salesPicIndex = null,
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
    if (typeof res.isSales === "boolean") {
      isSales = res.isSales;
    }
    salesPicIndex = res.salesPicIndex ?? null;
    if (res.userRole && cfg.user) {
      cfg.user.role = res.userRole;
    }
    dbReady = true;
    render();
    if (cfg.flashError) {
      const msg = cfg.flashError;
      cfg.flashError = "";
      toast(msg, true);
    }
  } catch (err) {
    dbReady = true;
    render();
    toast(err.message || "Gagal memuat data dari database.");
  }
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
  salesEntries = () =>
    Array.isArray(db.salesList) && db.salesList.length
      ? db.salesList.map((r) => ({
          idx: Number(r.pic_index),
          name: r.pic_name,
          target: Number(r.target_units) || 4,
        }))
      : team.map((name, i) => ({
          idx: i,
          name,
          target: Number(db.target[i]) || 4,
        })),
  picName = (picIdx) => {
    const found = salesEntries().find((e) => e.idx === Number(picIdx));
    return found ? found.name : team[picIdx] || "â€”";
  },
  picOpts = (selectedPic, allLabel = "") => {
    const entries = salesEntries();
    const firstVal = entries[0]?.idx ?? 0;
    const selVal =
      selectedPic == null ? (allLabel ? -1 : firstVal) : Number(selectedPic);
    return (
      (allLabel
        ? `<option value="-1" ${selVal === -1 ? "selected" : ""}>${esc(allLabel)}</option>`
        : "") +
      entries
        .map(
          (e) =>
            `<option value="${e.idx}" ${e.idx === selVal ? "selected" : ""}>${esc(e.name)}</option>`,
        )
        .join("")
    );
  },
  table = (head, rows) =>
    `<div class="tablebox"><table><thead><tr>${head.map((t) => `<th>${t}</th>`).join("")}</tr></thead><tbody>${rows.join("")}</tbody></table>${!rows.length ? '<div class="empty">Belum ada data untuk pilihan ini.</div>' : ""}</div>`,
  tr = (cells, id) =>
    `<tr ${id ? `data-open="${id}" onclick="detail(${id})"` : ""}>${cells.map((t) => `<td>${t}</td>`).join("")}</tr>`;
const tasks = () =>
    data()
      .filter(openTask)
      .sort((a, b) => a.next - b.next || a.time.localeCompare(b.time)),
  when = (x) =>
    x.next == null
      ? "â€”"
      : tag(
          (x.next < today
            ? fmt(x.next)
            : x.next === today
              ? "Hari ini"
              : fmt(x.next)) +
            " Â· " +
            x.time,
          x.next < today ? "red" : x.next === today ? "gold" : "blue",
        );
const by = (k, i) => data().filter((x) => x[k] === i);
