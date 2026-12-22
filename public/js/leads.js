const searchBar = (st = true) =>
  `<div class="tools"><input type="search" placeholder="Cari nama, kontak, atau unit" aria-label="Cari prospek" value="${esc(q)}" oninput="q=this.value;pageNum=1;rows()">${isSales ? "" : `<select aria-label="Sales" onchange="owner=+this.value;pageNum=1;rows()">${picOpts(owner, "Semua sales")}</select>`}${st ? `<select aria-label="Tahap" onchange="stage=+this.value;pageNum=1;rows()">${opts(["Semua tahap", ...stages], stage, -1)}</select><select aria-label="Sumber" onchange="srcFilter=+this.value;pageNum=1;rows()">${opts(["Semua sumber", ...channels], srcFilter, -1)}</select>` : pg === 2 ? `<select aria-label="Filter jadwal" onchange="tab=+this.value;pageNum=1;rows()">${opts(["Semua agenda", "Sampai hari ini", "Terlambat", "Hari ini", "Akan datang", "Kunjungan"], tab)}</select><select aria-label="Tahap" onchange="stage=+this.value;pageNum=1;rows()">${opts(["Semua tahap", ...stages], stage, -1)}</select>` : pg === 4 ? `<select aria-label="Filter transaksi" onchange="tab=+this.value;pageNum=1;rows()">${opts(["Semua transaksi", "Booking aktif", "KPR", "Ada sisa tagihan", "Terjual", "Serah terima", "Dibatalkan"], tab)}</select><select aria-label="Skema bayar" onchange="modeFilter=+this.value;pageNum=1;rows()">${opts(["Semua skema", ...modes], modeFilter, -1)}</select>` : `<select aria-label="Tahap" onchange="stage=+this.value;pageNum=1;rows()">${opts(["Semua tahap", ...stages], stage, -1)}</select>`}</div>`;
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
    `<div class="sub summary">${a.length} data Â· Klik nama untuk membuka detail dan mencatat perubahan.</div>` +
    table(
      h,
      paged.slice.map((x) =>
        tr(
          pg === 1
            ? [
                nm(x),
                channels[x.src],
                esc(picName(x.pic)),
                status(x),
                when(x),
                fmt(x.c),
              ]
            : pg === 2
              ? [when(x), nm(x), esc(x.action), esc(picName(x.pic)), status(x)]
              : [
                  x.unit,
                  nm(x),
                  status(x),
                  modes[x.mode] +
                    `<small>${esc([x.bank, x.loan].filter(Boolean).join(" Â· "))}</small>`,
                  money(x.price),
                  money(x.paid),
                  x.s === 10 ? "â€”" : money(x.price - x.paid),
                  x.due != null && x.s !== 10
                    ? tag(fmt(x.due, true), x.due < today ? "red" : "gold")
                    : "â€”",
                ],
          x.id,
        ),
      ),
    ) +
    paged.html;
}
function add() {
  form(
    "Tambah prospek",
    field("Nama prospek", "name", "", "text", 'required maxlength="65"') +
      field(
        "Nomor WhatsApp",
        "phone",
        "",
        "tel",
        'required placeholder="08â€¦" maxlength="20"',
      ) +
      sel("Sumber", "src", opts(channels, 0)) +
      (isSales
        ? sel("Sales", "pic", picOpts(salesPicIndex), "disabled")
        : sel("Sales", "pic", picOpts(null))) +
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
        pic: isSales ? (salesPicIndex ?? 0) : +v.pic,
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
    ["Kontak & Sumber", `${esc(x.phone)} Â· ${channels[x.src]}`],
    ["Sales", esc(picName(x.pic))],
    [
      x.unit ? "Unit & Harga" : "Anggaran & Skema",
      x.unit
        ? `Unit ${esc(x.unit)} Â· ${money(x.price)}`
        : `${x.budget ? money(x.budget) : "Belum diisi"} Â· ${modes[x.mode]}`,
    ],
    [
      x.unit ? "Pembayaran" : "Jadwal aktif",
      x.unit
        ? `Diterima ${money(x.paid)}${x.price > x.paid ? ` (Sisa ${money(x.price - x.paid)})` : " (Lunas)"}`
        : openTask(x)
          ? `${esc(x.action)} Â· ${fmt(x.next, true)} ${x.time} WIB`
          : "Tidak ada jadwal",
    ],
  ];
  if (x.loan) {
    infoItems.push(["KPR", `${esc(x.bank)} Â· ${esc(x.loan)}`]);
  }
  if (x.unit && openTask(x)) {
    infoItems.push([
      "Jadwal aktif",
      `${esc(x.action)} Â· ${fmt(x.next, true)} ${x.time} WIB`,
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
        picOpts(x.pic),
        isSales ? "disabled" : "",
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
        if (!v.unit || !isUnitAvailable(v.unit))
          return "Unit sudah dipilih atau tidak tersedia. Pilih unit lain.";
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
        pic: isSales ? (salesPicIndex ?? x.pic) : k.pic,
      });
      if (res.lead) Object.assign(x, res.lead);
      if (res.unit) syncUnitInMemory(res.unit);
    },
    "Simpan perubahan",
  );
  $("#modal .inner").insertAdjacentHTML("beforeend", log);
  if (!isSales) {
    $("#modal .actions").insertAdjacentHTML(
      "afterbegin",
      `<button class="btn danger" type="button" onclick="removeLead(${x.id})">Hapus prospek</button>`,
    );
  }
  window.prefillUnitPrice = (code) => {
    const inp = $("#edit [name=price]");
    const uObj = db.unitList.find((u) => u.code === code);
    if (inp && uObj && !inp.value) inp.value = uObj.base_price || "";
  };
  window.fields = () => {
    let s = +$("#edit [name=s]").value,
      ht = "",
      check = (t) =>
        `<label class="check wide"><input required type="checkbox">${t}</label>`;
    if (s === 6 && current === 5) {
      const defaultUnitObj = uid ? db.unitList.find((u) => u.code === uid) : null;
      ht =
        `<div class="sec-title">Detail Booking Unit</div>` +
        sel(
          "Unit tersedia",
          "unit",
          '<option value="">Pilih unit</option>' +
            optText(
              units.filter(isUnitAvailable),
              uid,
            ),
          'required onchange="prefillUnitPrice(this.value)"',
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
          defaultUnitObj?.base_price || "",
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
      const res = await api(`/api/leads/${id}`, "DELETE");
      db.leads = db.leads.filter((x) => x.id !== id);
      if (res.unit) syncUnitInMemory(res.unit);
      render();
      toast("Prospek dihapus.");
    },
  );
}
