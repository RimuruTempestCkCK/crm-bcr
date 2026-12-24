<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="bcr-page-title">
  <h1>Dashboard</h1>
</div>

<div class="grid bcr-dash-grid">
  <section class="col-12">
    <form class="bcr-date-filter" onsubmit="BCR.applyDashDateFilter(event)">
      <input type="date" id="dash-date-from" class="input" aria-label="Dari tanggal" />
      <span class="bcr-date-sep">&ndash;</span>
      <input type="date" id="dash-date-to" class="input" aria-label="Sampai tanggal" />
      <button type="submit" class="btn btn--primary btn--sm">Filter</button>
      <button type="button" class="btn btn--ghost btn--sm" onclick="BCR.resetDashDateFilter()">Reset</button>
    </form>
  </section>

  <section class="bcr-stat-strip col-12" id="dash-kpis" aria-label="Ringkasan">
    <div class="bcr-stat-item"><span>Total</span><strong>&mdash;</strong></div>
    <div class="bcr-stat-item"><span>Diproses</span><strong>&mdash;</strong></div>
    <div class="bcr-stat-item"><span>Disetujui</span><strong>&mdash;</strong></div>
    <div class="bcr-stat-item"><span>Ditolak</span><strong>&mdash;</strong></div>
  </section>

  <section class="col-12 card bcr-chart-card" aria-labelledby="chart-line-title">
    <div class="card-head">
      <h2 class="card-title" id="chart-line-title">Tren Pengajuan &amp; Persetujuan</h2>
      <div class="bcr-line-legend">
        <span><i style="background:#113B31"></i>Pengajuan</span>
        <span><i style="background:#4f8b75"></i>Disetujui</span>
      </div>
    </div>
    <div id="chart-line-wrap" class="bcr-line-wrap"></div>
  </section>

  <section class="col-12 card" aria-labelledby="recent-title">
    <div class="card-head">
      <h2 class="card-title" id="recent-title">Pengajuan Terbaru</h2>
    </div>
    <div class="table-scroll" tabindex="0" role="region" aria-label="Pengajuan terbaru">
      <table class="table">
        <thead>
          <tr>
            <th scope="col">Kode</th>
            <th scope="col">Unit</th>
            <th scope="col">Pembeli</th>
            <th scope="col">Sales</th>
            <th scope="col">Harga</th>
            <th scope="col">Progres</th>
            <th scope="col" style="text-align:end">Aksi</th>
          </tr>
        </thead>
        <tbody id="dash-recent">
          <tr><td colspan="7" class="bcr-empty">Memuat data...</td></tr>
        </tbody>
      </table>
    </div>
    <div class="data-foot bcr-foot" id="dash-pagination"></div>
  </section>
</div>
<?= $this->endSection() ?>
