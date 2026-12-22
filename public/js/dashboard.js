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
      return `<div class="card kpi"><div class="row"><span class="ic" style="--fg:${col};--bg:${bg}">${icon(["people", "visit", "book", "home"][i])}</span>${labels[i]}</div><strong>${f(a)}</strong><svg class="spark" viewBox="0 0 100 39" preserveAspectRatio="none"><defs><linearGradient id="g${i}" x1="0" y1="0" x2="0" y2="1"><stop stop-color="${col}" stop-opacity=".21"/><stop offset="1" stop-color="${col}" stop-opacity="0"/></linearGradient></defs><path d="${d} L100 39H0Z" fill="url(#g${i})"/><path d="${d}" fill="none" stroke="${col}" stroke-linecap="round" stroke-width="1.8" vector-effect="non-scaling-stroke"/></svg><div class="foot"><span class="${delta < 0 ? "fall" : "rise"}">${b ? `${delta > 0 ? "+" : ""}${delta}%` : "â€”"}</span>vs ${n} hari sebelumnya</div></div>`;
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
      center.innerHTML = `<b>${k}</b><small>${esc(channels[idx])} Â· ${pct}%</small>`;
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
      return `<circle data-src="${i}" cx="60" cy="60" r="49" pathLength="100" fill="none" stroke-width="17" transform="rotate(-90 60 60)" stroke="${colors[i]}" stroke-dasharray="${Math.max(0, len - 0.56)} 100" stroke-dashoffset="${-u}" style="cursor:pointer;transition:opacity .15s,stroke-width .15s" onpointerenter="pieHover(${i})" onpointerleave="pieHover(-1)"><title>${channels[i]} Â· ${k}</title></circle>`;
    })
    .join(
      "",
    )}</svg><div class="center"><b>${n}</b><small>Prospek</small></div><div hidden class="tip pie-tip"></div></div><div class="piekeys">${channels.map((c, i) => `<div class="between" style="cursor:pointer" onpointerenter="pieHover(${i})" onpointerleave="pieHover(-1)"><span class="key"><i class="dot" style="background:${colors[i]}"></i>${c}</span><b>${a[i]}</b></div>`).join("")}</div></div><div class="fine">${n ? `<b>${channels[best]}</b> menyumbang ${Math.round((a[best] * 100) / n)}% prospek.` : "Belum ada prospek."}</div></section>`;
}
function targets(readOnly = false) {
  const entries = isSales
    ? salesEntries().filter(
        (e) => salesPicIndex !== null && e.idx === Number(salesPicIndex),
      )
    : salesEntries();
  const list = entries.map((e) => ({
    ...e,
    sold: count(
      "sold",
      data().filter((x) => x.pic === e.idx),
      monthStart,
      today,
    ),
  }));
  const n = list.reduce((u, r) => u + r.sold, 0),
    b = list.reduce((u, r) => u + r.target, 0);
  return `<section class="card"><div class="between"><h2>${isSales ? "Target penjualan saya" : "Target penjualan"}</h2>${readOnly || isSales ? "" : '<button class="link" onclick="targetEdit()">Atur target</button>'}</div><div class="sub">Bulan ini Â· ${n} dari ${b} unit terjual</div>${list.length ? list.map((r) => `<div class="target"><div class="between"><b>${esc(r.name)}</b><span>${r.sold} / ${r.target} unit</span></div><div class="progress"><i style="width:${Math.min(100, (r.sold * 100) / Math.max(1, r.target))}%"></i></div></div>`).join("") : '<div class="empty">Akun sales belum terhubung ke target tim sales.</div>'}</section>`;
}
function dash() {
  let T = tasks().filter((x) => x.next <= today);
  $("#body").innerHTML =
    kpis() +
    `<div class="grid"><section class="card"><div class="between"><h2>Tren aktivitas</h2><select class="mini" aria-label="Jenis grafik" onchange="metric=+this.value;dash()">${opts(["Prospek & kunjungan", "Booking & penjualan"], metric)}</select></div><div class="legend"><span><i class="dot" style="background:#107559"></i>${labels[2 * metric]}</span><span><i class="dot" style="background:#d79e45"></i>${labels[1 + 2 * metric]}</span></div><div class="chart" id="trend"><svg></svg></div></section>${sources()}</div><div class="grid"><section class="card"><div class="between"><h2>Prioritas tindak lanjut</h2><button class="link" onclick="go(2,1)">Lihat semua</button></div><div class="sub">${T.filter((x) => x.next < today).length} terlambat Â· ${T.filter((x) => x.next === today).length} hari ini</div><div class="list">${
      T.slice(0, 4)
        .map(
          (x) =>
            `<button class="item" onclick="detail(${x.id})"><div class="name">${avatar(x.name)}<div><b>${esc(x.name)}</b><small>${esc(x.action)} Â· ${(picName(x.pic) || "Sales").split(" ")[0]}</small></div></div>${when(x)}</button>`,
        )
        .join("") ||
      '<div class="empty">Semua agenda hari ini sudah selesai.</div>'
    }</div></section>${targets(true)}</div>`;
  trend();
}
function targetEdit() {
  const entries = salesEntries();
  form(
    "Target unit bulan ini",
    entries
      .map((e) =>
        field(e.name, "t" + e.idx, e.target, "number", 'required min="1" max="200"'),
      )
      .join(""),
    async (v) => {
      const res = await api("/api/targets", "POST", v);
      if (Array.isArray(res.salesList)) db.salesList = res.salesList;
      if (Array.isArray(res.sales) && res.sales.length) team = res.sales;
      db.target = res.target || entries.map((e) => +v["t" + e.idx]);
    },
  );
}
