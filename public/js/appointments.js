function agenda() {
  const appts = db.appointments || [];
  const todayStr = iso(today);
  const filtered = appts.filter((a) => {
    const ld = find(a.lead_id);
    const matchTab =
      tab === 0 ? true :
      tab === 1 ? a.visit_status === "Scheduled" :
      tab === 2 ? a.scheduled_date === todayStr :
      tab === 3 ? a.visit_status === "Visited" :
      a.visit_status === "Not visited";
    const matchOwner = owner === -1 || Number(a.pic_index) === owner;
    const matchQ = `${ld?.name || ""} ${ld?.phone || ""} ${a.location || ""}`.toLowerCase().includes(q.trim().toLowerCase());
    return matchTab && matchOwner && matchQ;
  });

  const paged = paginate(filtered, 10, pageNum, "goPage");
  const canCreate = isSales || isAdmin || isSuperadmin;
  const visitedTotal = appts.filter((a) => a.visit_status === "Visited").length;
  const pct = appts.length ? Math.round((visitedTotal * 100) / appts.length) : 0;

  $("#body").innerHTML = `<div class="stack">
    <div class="cols">
      <div class="card"><div class="sub">Total Appointment</div><div class="number">${appts.length}</div><div class="sub">${appts.filter((a) => a.visit_status === "Scheduled").length} masih terjadwal</div></div>
      <div class="card"><div class="sub">Realisasi Visit (Visited)</div><div class="number">${visitedTotal} (${pct}%)</div><div class="sub">${appts.filter((a) => a.visit_status === "Not visited").length} tidak hadir (Not visited)</div></div>
    </div>
    <section class="card">
      <div class="card-toolbar">
        <div class="tools">
          <input type="search" placeholder="Cari customer atau lokasi" value="${esc(q)}" oninput="q=this.value;pageNum=1;keepFocus(agenda)">
          ${isSales ? "" : `<select onchange="owner=+this.value;pageNum=1;agenda()">${picOpts(owner, "Semua sales")}</select>`}
          <select onchange="tab=+this.value;pageNum=1;agenda()">${opts(["Semua jadwal", "Terjadwal (Scheduled)", "Hari ini", "Visited", "Not visited"], tab)}</select>
        </div>
        ${canCreate ? `<button class="btn primary" onclick="appointmentModal()">${icon("plus", 18)}Buat Appointment</button>` : ""}
      </div>
      ${table(
        ["Jadwal WIB", "Customer", "Lokasi", "Sales", "Status Visit", "Aksi"],
        paged.slice.map((a) => {
          const ld = find(a.lead_id);
          const badge = a.visit_status === "Visited" ? tag("Visited", "mint") : a.visit_status === "Not visited" ? tag("Not visited", "red") : tag("Scheduled", "gold");
          const gcal = `<a class="btn mini" target="_blank" rel="noopener" href="${esc(googleCalUrl(a, ld?.name || "Customer"))}">Google Cal</a>`;
          const confBtn = (isSales || isAdmin || isSuperadmin) && a.visit_status === "Scheduled"
            ? `<button class="btn mini primary" onclick="confirmVisitModal(${a.id})">Konfirmasi</button>`
            : a.photo_url ? `<a class="btn mini" target="_blank" href="${esc(baseUrl + "/" + a.photo_url)}">Foto</a>` : "";
          return tr([
            `<b>${fmt(num(a.scheduled_date), true)}</b><small>${esc(a.scheduled_time)} WIB</small>`,
            ld ? nm(ld) : `Customer #${a.lead_id}`,
            esc(a.location || "Marketing Gallery"),
            esc(picName(a.pic_index)),
            badge,
            `<div class="row-actions">${gcal}${confBtn}</div>`,
          ]);
        }),
      )}
      ${paged.html}
    </section>
  </div>`;
}

function appointmentModal(leadId = null) {
  const leadList = data().filter((x) => x.is_locked || !isSales);
  const leadOpts = leadList.map((x) => `<option value="${x.id}" ${Number(x.id) === Number(leadId) ? "selected" : ""}>${esc(x.name)} (${esc(x.phone)})</option>`).join("");
  if (!leadList.length) {
    toast("Belum ada customer untuk dijadwalkan appointment.", true);
    return;
  }

  form(
    "Buat Appointment Visit",
    sel("Customer", "lead_id", leadOpts, "", "wide") +
      field("Tanggal Appointment", "scheduled_date", iso(today + 1), "date", `required min="${iso(today)}"`) +
      field("Jam WIB", "scheduled_time", "10:00", "time", "required") +
      field("Lokasi / Unit Contoh", "location", "Marketing Gallery · Unit Contoh Asoka", "text", 'required maxlength="150"', "wide") +
      `<div class="note wide">Setelah tersimpan, gunakan tombol <b>Google Cal</b> untuk sinkronisasi ke Google Calendar dengan reminder 1 jam.</div>`,
    async (v) => {
      const res = await api("/api/appointments", "POST", v);
      if (res.appointment) (db.appointments = db.appointments || []).unshift(res.appointment);
      if (res.lead) {
        const idx = data().findIndex((x) => Number(x.id) === Number(res.lead.id));
        if (idx >= 0) data()[idx] = res.lead;
      }
    },
    "Simpan Appointment",
  );
}

function confirmVisitModal(apptId) {
  const a = (db.appointments || []).find((x) => Number(x.id) === Number(apptId));
  if (!a) return;
  const ld = find(a.lead_id);
  const pills = ["Visited", "Not visited"]
    .map((s) => `<button type="button" class="pill-btn${s === "Visited" ? " on" : ""}" data-vis-pill="${s}" onclick="selectVisPill('${s}')">${s}</button>`)
    .join("");

  form(
    `Konfirmasi Visit · ${ld?.name || "Customer"}`,
    `<div class="wide info-grid"><div class="info-item"><small>Jadwal</small><b>${fmt(num(a.scheduled_date), true)} · ${esc(a.scheduled_time)} WIB</b></div><div class="info-item"><small>Lokasi</small><b>${esc(a.location)}</b></div></div>` +
      `<div class="wide"><small style="font-weight:700;margin-bottom:6px">Status Kehadiran</small><input type="hidden" name="visit_status" value="Visited"><div class="pill-group">${pills}</div></div>` +
      field("Tanggal Aktual", "actual_date", iso(today), "date", "required") +
      field("Jam Aktual WIB", "actual_time", new Date().toTimeString().slice(0, 5), "time", "required") +
      area("Catatan Visit", "visit_notes") +
      `<label class="wide">Dokumentasi Foto Visit (opsional)<input type="file" name="photo" accept="image/*"></label>`,
    async (v, formEl) => {
      const fd = new FormData(formEl);
      const res = await api(`/api/appointments/${apptId}/confirm`, "POST", fd);
      if (res.appointment) Object.assign(a, res.appointment);
      if (res.lead) {
        const idx = data().findIndex((x) => Number(x.id) === Number(res.lead.id));
        if (idx >= 0) data()[idx] = res.lead;
      }
    },
    "Konfirmasi Visit",
  );
  window.selectVisPill = (s) => {
    const inp = $("#edit [name=visit_status]");
    if (inp) inp.value = s;
    document.querySelectorAll("[data-vis-pill]").forEach((b) => b.classList.toggle("on", b.dataset.visPill === s));
  };
}
