const $ = (s) => document.querySelector(s),
  money = (n) => "Rp" + Math.round(Number(n) || 0).toLocaleString("id-ID"),
  f = (n) => (Number(n) || 0).toLocaleString("id-ID"),
  short = (n) =>
    n >= 1e9
      ? "Rp" + (n / 1e9).toLocaleString("id-ID", { maximumFractionDigits: 3 }) + " M"
      : n >= 1e6
        ? "Rp" + (n / 1e6).toLocaleString("id-ID", { maximumFractionDigits: 2 }) + " jt"
        : money(n);
const esc = (v) =>
  String(v ?? "").replace(
    /[&<>"']/g,
    (a) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[a],
  );
const icons = {
  dash: "M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z",
  people: "M15 21v-2a5 5 0 00-5-5H7a5 5 0 00-5 5v2 M12.5 7a4 4 0 11-8 0 4 4 0 018 0 M16 3.5a4 4 0 010 7 M17 14a5 5 0 015 5v2",
  calendar: "M5 5h14a2 2 0 012 2v12a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2M7 3v4m10-4v4M3 10h18 M7 14h2m3 0h2m3 0h.1 M7 17h2m3 0h2",
  home: "M3 10l9-8 9 8v10a1 1 0 01-1 1h-5v-8H9v8H4a1 1 0 01-1-1z",
  money: "M2 8a2 2 0 012-2h16a2 2 0 012 2v10a2 2 0 01-2 2H4a2 2 0 01-2-2zM2 11h20M6 16h4",
  ads: "M3 9h6l11-5v16L9 15H3z M9 9v6m-4 0 2 6h4l-2-6M22 10v4",
  chart: "M4 3v18h17M9 16v-4m5 4V6m5 10V9",
  book: "M6 3h12a1 1 0 011 1v18l-7-5-7 5V4z M9 9l2 2 4-4",
  check: "M20 6L9 17l-5-5",
  sliders: "M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6",
  plus: "M12 5v14M5 12h14",
  menu: "M3 6h18M3 12h18M3 18h18",
  x: "M5 5l14 14M19 5L5 19",
  visit: "M19 10c0 5-7 12-7 12S5 15 5 10a7 7 0 1114 0M14.5 10a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0",
  download: "M12 3v12m-5-5 5 5 5-5M4 15v5h16v-5",
  logout: "M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4 M16 17l5-5-5-5 M21 12H9",
  users: "M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2 M9 7a4 4 0 100 8 4 4 0 000-8z M22 21v-2a4 4 0 00-3-3.87 M16 3.13a4 4 0 010 7.75",
  chev: "M6 9l6 6 6-6",
};
const icon = (k, z = 20) =>
  `<svg width="${z}" height="${z}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path d="${icons[k] || icons.book}"/></svg>`;
const logo = `<img class="brand-logo" src="${String((window.BCR_CONFIG || {}).baseUrl || "").replace(/\/$/, "")}/logo-bcr.png" alt="BCR" />`;
let channels = ["Ads", "Data Kantor", "Open Table", "Event", "Data Pribadi"];
const colors = ["#126450", "#52ad92", "#e9b867", "#7b97be", "#b9cfc7"],
  modes = ["KPR", "Tunai keras", "Tunai bertahap"],
  stages = [
    "Baru", "Dihubungi", "Terkualifikasi", "Janji kunjungan", "Sudah berkunjung",
    "Negosiasi", "Booking", "Terjual", "Serah terima", "Tidak lanjut", "Batal booking",
  ],
  approverLabels = { 1: "GM", 2: "CMO", 3: "Management" };
let team = ["Nadia Putri", "Arif Rahman", "Dina Safitri", "Rizky Pratama"];
const cfg = window.BCR_CONFIG || { baseUrl: "", logoutUrl: "/logout", user: {} },
  baseUrl = String(cfg.baseUrl || "").replace(/\/$/, "");
const navs = [
    "Dashboard", "Customer", "Jadwal & Visit", "Stok Unit", "Booking & Deal",
    "Marketing", "Laporan", "Kelola User", "Tim & Target", "Antrean Approval", "Pengaturan Tarif",
  ],
  pages = [
    "dashboard", "prospek", "agenda", "stok-unit", "transaksi",
    "marketing", "laporan", "users", "sales-team", "approvals", "pengaturan",
  ].map((p) => `${baseUrl}/${p}`),
  titles = [
    "Dashboard", "Database Customer & Lead Lock", "Jadwal Appointment & Visit", "Master Stok Unit",
    "Booking & Transaksi", "Kinerja Marketing", "Laporan Penjualan",
    "Manajemen Akun & Role", "Manajemen Tim Sales", "Antrean Approval Berjenjang", "Pengaturan Tarif & Rumus",
  ],
  dates = ["7 hari terakhir", "14 hari terakhir", "30 hari terakhir", "Bulan ini", "Rentang tanggal"];
const day = 864e5,
  today = Math.floor((Date.now() + 7 * 3600e3) / day),
  iso = (d) => new Date(d * day).toISOString().slice(0, 10),
  num = (v) => (v ? Math.floor(Date.parse(String(v).slice(0, 10)) / day) : null),
  fmt = (d, year = false) =>
    d == null
      ? "—"
      : new Date(d * day).toLocaleDateString("id-ID", {
          day: "numeric",
          month: "short",
          year: year ? "numeric" : undefined,
          timeZone: "UTC",
        }),
  monthStart = num(iso(today).slice(0, 8) + "01");
let units = [];
const ads = ["Rumah 2 lantai", "Tur rumah contoh", "Open table mal", "Open house", "Rekomendasi penghuni"];
const defaultSettings = {
  ppn_rate_percent: 11,
  price_includes_ppn: true,
  closing_fee_rp: 3000000,
  won_bonus_percent: 1.5,
  default_booking_fee_rp: 5000000,
  default_unit_base_price_rp: 1215000000,
  default_sales_target_units: 4,
  followup_reminder_days: 2,
  lead_aging_days: 7,
  approval_sla_hours: 18,
  conversion_formula_mode: "won_per_database",
  payment_terms: ["Hard Cash", "Cash Bertahap 24x", "Cash Bertahap 60x", "KPR DP 20% 6x", "KPR Promo 12.12"],
  data_sources: ["Ads", "Data Kantor", "Open Table", "Event", "Data Pribadi"],
};
let db = {
    leads: [],
    bookings: [],
    appointments: [],
    lockLogs: [],
    spend: [],
    adSpends: [],
    content: [],
    target: [4, 4, 4, 4],
    salesList: [],
    teamMembers: [],
    users: [],
    unitList: [],
    settings: { ...defaultSettings },
  },
  dbReady = false,
  pageNum = 1,
  unitBlock = "",
  unitCluster = "",
  unitStatus = "",
  contentFmt = "",
  userRoleFilter = "",
  userStatusFilter = "",
  tempFilter = "",
  lockFilter = "",
  srcFilter = -1,
  modeFilter = -1,
  contentStatus = "",
  followupCat = -1,
  apprTab = "mine",
  isPrinting = false,
  isSuperadmin = Boolean(cfg.user?.isSuperadmin),
  isAdmin = Boolean(cfg.user?.isAdmin),
  isManager = Boolean(cfg.user?.isManager),
  isApprover = Boolean(cfg.user?.isApprover),
  approverStage = cfg.user?.approverStage ?? null,
  isSales = Boolean(cfg.user?.isSales),
  canEditSettings = Boolean(cfg.user?.canEditSettings),
  salesPicIndex = null,
  shellBuilt = false;

async function api(path, method = "GET", body = null) {
  const headers = { Accept: "application/json" };
  const isForm = typeof FormData !== "undefined" && body instanceof FormData;
  if (method !== "GET") {
    if (!isForm) headers["Content-Type"] = "application/json";
    if (cfg.csrfHeader && cfg.csrfHash) headers[cfg.csrfHeader] = cfg.csrfHash;
  }
  const res = await fetch(`${baseUrl}${path}`, {
    method,
    headers,
    credentials: "same-origin",
    body: body ? (isForm ? body : JSON.stringify(body)) : null,
  });
  let json = {};
  try {
    json = await res.json();
  } catch {
    json = {};
  }
  if (json.csrf_hash) cfg.csrfHash = json.csrf_hash;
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
      bookings: res.bookings || [],
      appointments: res.appointments || [],
      lockLogs: res.lockLogs || [],
      spend: res.spend || [],
      adSpends: res.adSpends || [],
      content: res.content || [],
      target: res.target || [],
      salesList: res.salesList || [],
      teamMembers: res.teamMembers || [],
      users: res.users || [],
      unitList: res.unitList || [],
      settings: { ...defaultSettings, ...(res.settings || {}) },
    };
    if (Array.isArray(db.settings.data_sources) && db.settings.data_sources.length) {
      channels = db.settings.data_sources;
    }
    if (Array.isArray(res.sales) && res.sales.length) team = res.sales;
    if (Array.isArray(res.units) && res.units.length) units = res.units;
    isSuperadmin = Boolean(res.isSuperadmin);
    isAdmin = Boolean(res.isAdmin);
    isManager = Boolean(res.isManager);
    isApprover = Boolean(res.isApprover);
    approverStage = res.approverStage ?? null;
    isSales = Boolean(res.isSales);
    canEditSettings = Boolean(res.canEditSettings);
    salesPicIndex = res.salesPicIndex ?? null;
    if (res.userRole && cfg.user) cfg.user.role = res.userRole;
    if (res.teamLabel && cfg.user) cfg.user.teamLabel = res.teamLabel;
    dbReady = true;
    shellBuilt = false;
    render();
    if (cfg.flashError) {
      const msg = cfg.flashError;
      cfg.flashError = "";
      toast(msg, true);
    }
  } catch (err) {
    dbReady = true;
    render();
    toast(err.message || "Gagal memuat data dari database.", true);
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
  find = (id) => data().find((x) => Number(x.id) === Number(id)),
  hasDeal = (x) => x.s >= 6 && x.s <= 8,
  openTask = (x) => x.next != null && x.s < 8,
  base = () =>
    period === 4
      ? Math.min(num(dateFrom) || today - 13, num(dateTo) || today)
      : period === 3
        ? monthStart
        : today - [6, 13, 29][period],
  endDay = () =>
    period === 4 ? Math.max(num(dateFrom) || today - 13, num(dateTo) || today) : today,
  dateIn = (d, a = base(), b = endDay()) => d != null && d >= a && d <= b,
  count = (k, arr = data(), a = base(), b = endDay()) =>
    arr.filter((x) => dateIn(x[k], a, b)).length,
  sum = (arr, k) => arr.reduce((a, x) => a + (Number(x[k]) || 0), 0),
  by = (k, i) => data().filter((x) => x[k] === i);

function calcCommission(price, s = db.settings || defaultSettings) {
  const p = Math.max(0, Number(price) || 0);
  const ppnRate = Math.max(0, Number(s.ppn_rate_percent ?? 11));
  const exclPpn = s.price_includes_ppn && ppnRate > 0 ? Math.round(p / (1 + ppnRate / 100)) : p;
  const closingFee = Math.max(0, Number(s.closing_fee_rp ?? 3000000));
  const bonusPct = Math.max(0, Number(s.won_bonus_percent ?? 1.5));
  const wonBonus = Math.round(exclPpn * (bonusPct / 100));
  return { exclPpn, ppnRate, closingFee, wonBonus, total: closingFee + wonBonus };
}

function maskId(val, kind = "ktp") {
  const s = String(val || "").trim();
  if (!s) return "—";
  if (s.length <= 8) return "••••" + s.slice(-3);
  return kind === "npwp"
    ? `${s.slice(0, 3)}•••.•-${s.slice(-3)}`
    : `${s.slice(0, 4)} •••• ${s.slice(-4)}`;
}

function daysSinceActivity(lead) {
  const raw = lead?.last_activity_at || iso(lead?.c || today);
  const ts = Date.parse(String(raw).replace(" ", "T"));
  if (!ts) return 0;
  return Math.max(0, Math.floor((Date.now() - ts) / day));
}

function isFollowupOverdue(lead) {
  if (!lead || lead.s >= 8) return false;
  return daysSinceActivity(lead) >= Number(db.settings?.followup_reminder_days || 2);
}

function isLeadAging(lead) {
  if (!lead || lead.s >= 8) return false;
  return daysSinceActivity(lead) >= Number(db.settings?.lead_aging_days || 7);
}

function leadHasAppointment(leadId) {
  return (db.appointments || []).some(
    (a) => Number(a.lead_id) === Number(leadId) && a.visit_status === "Scheduled",
  );
}

function pendingApprovalsForMe() {
  return (db.bookings || []).filter((b) => {
    if (b.approval_status !== "Pending") return false;
    if (isSuperadmin) return true;
    return isApprover && Number(b.approval_stage) === Number(approverStage);
  });
}

function googleCalUrl(appt, leadName = "Customer") {
  const d = String(appt.scheduled_date || iso(today)).replaceAll("-", "");
  const hm = String(appt.scheduled_time || "10:00").replace(":", "") + "00";
  const endH = String(Math.min(23, Number(String(appt.scheduled_time || "10:00").slice(0, 2)) + 1)).padStart(2, "0");
  const endHm = endH + String(appt.scheduled_time || "10:00").slice(3, 5) + "00";
  const qStr = new URLSearchParams({
    action: "TEMPLATE",
    text: `Visit BCR · ${leadName}`,
    dates: `${d}T${hm}/${d}T${endHm}`,
    location: appt.location || "Marketing Gallery Bumi Citra Regency",
    details: `Appointment kunjungan unit bersama ${leadName}`,
  });
  return `https://calendar.google.com/calendar/render?${qStr.toString()}`;
}

const init = (name) =>
    esc(String(name || "?").split(/\s+/).slice(0, 2).map((n) => n[0]).join("").toUpperCase()),
  avatar = (name) => `<span class="avatar">${init(name)}</span>`,
  tag = (v, cls = "") => `<span class="tag ${cls}">${esc(v)}</span>`,
  tempTag = (t) =>
    tag(t || "Cold", t === "Hot" ? "red" : t === "Warm" ? "gold" : "blue"),
  status = (x) =>
    tag(
      stages[x.s] || "Baru",
      ["blue", "", "", "gold", "blue", "gold", "gold", "mint", "mint", "red", "red"][x.s] || "",
    ),
  opts = (a, v, start = 0) =>
    a.map((x, i) => `<option value="${i + start}" ${i + start == v ? "selected" : ""}>${esc(x)}</option>`).join(""),
  optText = (a, v) =>
    a.map((x) => `<option ${x == v ? "selected" : ""}>${esc(x)}</option>`).join(""),
  salesEntries = () =>
    Array.isArray(db.salesList) && db.salesList.length
      ? db.salesList.map((r) => ({ idx: Number(r.pic_index), name: r.pic_name, target: Number(r.target_units) || 4 }))
      : isSales || isManager
        ? []
        : team.map((name, i) => ({ idx: i, name, target: Number(db.target[i]) || 4 })),
  picName = (picIdx) => {
    const found = salesEntries().find((e) => e.idx === Number(picIdx));
    return found ? found.name : team[picIdx] || "—";
  },
  picOpts = (selectedPic, allLabel = "") => {
    const entries = salesEntries();
    if (isSales && !entries.length) {
      return `<option value="" selected>${esc(cfg.user?.name || "Sales (belum terhubung)")}</option>`;
    }
    const firstVal = entries[0]?.idx ?? 0;
    const selVal = selectedPic == null ? (allLabel ? -1 : firstVal) : Number(selectedPic);
    return (
      (allLabel ? `<option value="-1" ${selVal === -1 ? "selected" : ""}>${esc(allLabel)}</option>` : "") +
      entries.map((e) => `<option value="${e.idx}" ${e.idx === selVal ? "selected" : ""}>${esc(e.name)}</option>`).join("")
    );
  },
  table = (head, rows) =>
    `<div class="tablebox"><table><thead><tr>${head.map((t) => `<th>${t}</th>`).join("")}</tr></thead><tbody>${rows.join("")}</tbody></table>${!rows.length ? '<div class="empty">Belum ada data untuk pilihan ini.</div>' : ""}</div>`,
  tr = (cells, id) =>
    `<tr ${id ? `data-open="${id}" onclick="detail(${id})"` : ""}>${cells.map((t) => `<td>${t}</td>`).join("")}</tr>`,
  tasks = () =>
    data().filter(openTask).sort((a, b) => a.next - b.next || String(a.time || "").localeCompare(String(b.time || ""))),
  when = (x) => {
    if (x.next == null) return "—";
    const hm = x.time || "10:00";
    if (x.next < today) return tag(`${fmt(x.next)} · ${hm}`, "red");
    if (x.next === today) return tag(`Hari ini · ${hm}`, "gold");
    return `<span class="muted">${fmt(x.next)} · ${hm}</span>`;
  };
