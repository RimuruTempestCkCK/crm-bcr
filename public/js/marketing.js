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
      i === 0 ? "Meta Ads" : i === 1 ? "TikTok Ads" : s,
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
      `<div class="stack"><div class="stat-strip cols-3"><div class="stat-item"><span class="stat-label">Feed Disetujui</span><strong class="stat-val">${c.filter((x) => (x.format || "Feed") === "Feed" && x.ok).length}</strong></div><div class="stat-item"><span class="stat-label">Reels Disetujui</span><strong class="stat-val">${c.filter((x) => x.format === "Reels" && x.ok).length}</strong></div><div class="stat-item accent"><span class="stat-label">Sudah Tayang</span><strong class="stat-val">${c.filter((x) => x.live).length} / ${c.length}</strong></div></div><section class="card"><div class="card-toolbar"><div class="tools"><input type="search" placeholder="Cari kode atau judul konten" value="${esc(q)}" oninput="q=this.value;pageNum=1;keepFocus(marketing)"><select onchange="contentFmt=this.value;pageNum=1;marketing()"><option value="">Semua format</option><option value="Feed" ${contentFmt === "Feed" ? "selected" : ""}>Feed</option><option value="Reels" ${contentFmt === "Reels" ? "selected" : ""}>Reels</option></select><select onchange="contentStatus=this.value;pageNum=1;marketing()"><option value="">Semua status</option><option value="ok" ${contentStatus === "ok" ? "selected" : ""}>Disetujui</option><option value="live" ${contentStatus === "live" ? "selected" : ""}>Sudah tayang</option><option value="draft" ${contentStatus === "draft" ? "selected" : ""}>Belum disetujui</option></select></div><button class="btn primary" onclick="contentForm()">${icon("plus", 16)}Tambah</button></div>${table(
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
  const pagedChan = paginate(a, 10, mktChanPage, "goMktChanPage");
  const pagedS = paginate(filteredSpends, 7, pageNum, "goPage");
  $("#body").innerHTML =
    `<div class="stack"><div class="stat-strip cols-3"><div class="stat-item"><span class="stat-label">Biaya Iklan (${dates[period]})</span><strong class="stat-val">${money(tot)}</strong></div><div class="stat-item"><span class="stat-label">Prospek Iklan</span><strong class="stat-val">${f(n)}</strong></div><div class="stat-item accent"><span class="stat-label">Rata-rata CPL</span><strong class="stat-val">${n ? money(tot / n) : "—"}</strong></div></div><section class="card"><h2>Performa tiap kanal</h2><div class="sub">Prospek dihitung saat masuk; visit, booking, dan penjualan pada tanggal kejadiannya.</div>${table(
      columns,
      pagedChan.slice.map((r) =>
        tr(
          r.map((v, i) =>
            v == null ? "—" : [2, 4].includes(i) ? money(v) : v,
          ),
        ),
      ),
    )}${pagedChan.html}</section><section class="card"><div class="card-toolbar"><div class="tools"><h2 style="margin-right:8px">Riwayat biaya iklan harian</h2><input type="search" placeholder="Filter tanggal (YYYY-MM-DD)" value="${esc(q)}" oninput="q=this.value;pageNum=1;keepFocus(marketing)"></div><button class="btn primary" onclick="cost()">${icon("plus", 16)}Tambah</button></div>${table(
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
function goMktChanPage(n) {
  mktChanPage = n;
  marketing();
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
    "Simpan",
    "md",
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
      ["Meta Ads", "TikTok Ads"]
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
    "Simpan",
    "sm",
  );
}
function fillCost(date) {
  let a = db.spend.find((r) => r[0] === num(date));
  [0, 1].forEach(
    (i) => ($("#edit [name=c" + i + "]").value = a ? a[i + 1] : 0),
  );
}
