const rep = () =>
  salesEntries().map(({ idx, name }) => {
    let a = by("pic", idx);
    return [
      name,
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
    owner !== -1 ? `Sales: ${picName(owner)}` : "Sales: Semua",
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
      `<section class="card"><div class="print-only">${esc(filterSummary)} · Total: ${filteredDeals.length} data</div><div class="card-toolbar"><div class="tools"><input type="search" placeholder="Cari nama, kontak, atau unit" value="${esc(q)}" oninput="q=this.value;pageNum=1;keepFocus(reports)"><select onchange="owner=+this.value;pageNum=1;reports()">${picOpts(owner, "Semua sales")}</select><select onchange="stage=+this.value;pageNum=1;reports()">${opts(["Semua tahap", ...stages], stage, -1)}</select><select onchange="srcFilter=+this.value;pageNum=1;reports()">${opts(["Semua sumber", ...channels], srcFilter, -1)}</select></div></div>${table(
        ["Prospek", "Sumber", "Sales", "Tahap", "Unit", "Harga Neto", "Diterima", "Masuk"],
        pagedR.slice.map((x) =>
          tr([
            `<b>${esc(x.name)}</b><small>${esc(x.phone)}</small>`,
            channels[x.src],
            esc(picName(x.pic)),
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
        .join("")}</div><section class="card"><div class="print-only">Kategori: ${esc(catLabel)} · ${esc(filterSummary)} · Total: ${list.length} data</div><div class="card-toolbar"><div class="tools"><input type="search" placeholder="Cari nama, kontak, atau unit" value="${esc(q)}" oninput="q=this.value;pageNum=1;keepFocus(reports)"><select aria-label="Kategori tindak lanjut" onchange="followupCat=+this.value;pageNum=1;reports()"><option value="-1" ${followupCat === -1 ? "selected" : ""}>Semua kategori (${allCount})</option>${cats.map(([t, arr], idx) => `<option value="${idx}" ${followupCat === idx ? "selected" : ""}>${esc(t)} (${arr.length})</option>`).join("")}</select><select aria-label="Sales" onchange="owner=+this.value;pageNum=1;reports()">${picOpts(owner, "Semua sales")}</select></div></div>${table(
        ["Prospek", "Sales", "Tahap", "Unit", "Agenda / Keterangan", "Jadwal"],
        pagedF.slice.map((x) =>
          tr([
            `<b>${esc(x.name)}</b><small>${esc(x.phone)}</small>`,
            esc(picName(x.pic)),
            status(x),
            esc(x.unit || "—"),
            esc(x.action || x.loan || "—"),
            when(x),
          ]),
        ),
      )}${pagedF.html}</section></div>`;
    return;
  }

  const wonBookings = (db.bookings || []).filter((bk) => bk.approval_status === "Won");
  const totalComm = wonBookings.reduce(
    (u, bk) => u + ((bk.closing_fee_snapshot || 0) + (bk.won_bonus_snapshot || 0) || calcCommission(bk.price).total),
    0,
  );
  const cfg = db.settings || defaultSettings;
  const activeRemain = data()
    .filter(hasDeal)
    .reduce((u, x) => u + Math.max(0, x.price - x.paid), 0);
  const pagedRep = isPrinting
    ? { slice: a, html: "" }
    : paginate(a, 10, repPage, "goRepPage");
  $("#body").innerHTML =
    `<div class="stack"><div class="print-only">${esc(filterSummary)}</div><div class="stat-strip cols-3"><div class="stat-item"><span class="stat-label">Nilai Penjualan Periode Ini</span><strong class="stat-val">${money(sum(b, "price"))}</strong><div class="stat-sub">${b.length} terjual · ${c.length} booking bruto</div></div><div class="stat-item accent"><span class="stat-label">Total Komisi Won (${wonBookings.length} deal)</span><strong class="stat-val">${money(totalComm)}</strong><div class="stat-sub">Closing ${money(cfg.closing_fee_rp)} + Bonus ${cfg.won_bonus_percent}%</div></div><div class="stat-item"><span class="stat-label">Sisa Pembayaran Aktif</span><strong class="stat-val">${money(activeRemain)}</strong><div class="stat-sub">${due.length} melewati tanggal tagih</div></div></div><div class="card"><h2>Rekap tim sales</h2>${table(
      rh,
      [...pagedRep.slice, ["Total", ...rh.slice(1).map((_, i) => sum(a, i + 1))]].map((r) =>
        tr(r.map((v, i) => (i === 5 ? money(v) : v))),
      ),
    )}${pagedRep.html}<div class="fine">Angka dihitung dari data periode ${fmt(base())} – ${fmt(endDay(), true)}.</div></div></div>`;
}
function goRepPage(n) {
  repPage = n;
  reports();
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
        owner !== -1 ? picName(owner) : "Semua",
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
        picName(x.pic),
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
        owner !== -1 ? picName(owner) : "Semua",
        "Pencarian",
        q.trim() || "-",
      ],
      [],
      ["No", "Nama Prospek", "No. WhatsApp", "Sales", "Tahap", "Unit", "Agenda / Keterangan", "Jadwal"],
      ...list.map((x, idx) => [
        idx + 1,
        x.name,
        x.phone,
        picName(x.pic),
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
      ...salesEntries().map((e) => [
        e.name,
        count("sold", data().filter((x) => x.pic === e.idx), monthStart, endDay()),
        e.target,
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
