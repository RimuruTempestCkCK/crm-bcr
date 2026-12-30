<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="bcr-page-head">
  <div class="bcr-page-title">
    <h1>Komisi Saya</h1>
    <p class="bcr-page-sub" id="sales-komisi-sub">Perhitungan komisi sesuai SOP Komisi Sales tiap pengajuan Anda.</p>
  </div>
</div>

<div class="grid bcr-dash-grid">
  <section class="bcr-stat-strip col-12" id="komisi-kpis" aria-label="Ringkasan komisi">
    <div class="bcr-stat-item is-primary"><span>Komisi Sudah Dicairkan</span><strong>-</strong></div>
    <div class="bcr-stat-item"><span>Komisi Bisa Dicairkan</span><strong>-</strong></div>
    <div class="bcr-stat-item"><span>Estimasi Komisi</span><strong>-</strong></div>
    <div class="bcr-stat-item"><span>Unit Disetujui</span><strong>-</strong></div>
  </section>

  <section class="col-12 card">
    <div class="bcr-card-toolbar">
      <div class="orders-toolbar">
        <div class="field bcr-search-field">
          <span class="ico-left" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg></span>
          <input type="search" id="komisi-search" class="input" aria-label="Cari komisi" placeholder="Cari kode, unit, pembeli, skema..." oninput="BCR.onKomisiSearch()" />
        </div>
        <select class="select" id="komisi-status-select" aria-label="Filter status" onchange="BCR.setKomisiStatus(this.value)">
          <option value="all">Semua status</option>
          <option value="Approved">Disetujui (Cair)</option>
          <option value="Pending">Diproses</option>
          <option value="Revisi">Revisi / Kadaluarsa</option>
          <option value="Rejected">Ditolak</option>
        </select>
        <button type="button" id="komisi-reset-btn" class="btn btn--ghost" onclick="BCR.resetKomisiFilter()" hidden>Reset</button>
      </div>
    </div>

    <div class="table-scroll" tabindex="0" role="region" aria-label="Tabel komisi sales">
      <table class="table">
        <thead>
          <tr>
            <th scope="col">Kode &amp; Tanggal</th>
            <th scope="col">Unit</th>
            <th scope="col">Pembeli</th>
            <th scope="col">Skema Pembayaran</th>
            <th scope="col" style="text-align:end">Harga</th>
            <th scope="col" style="text-align:end" id="sales-komisi-th">Komisi Sales</th>
            <th scope="col">Status</th>
          </tr>
        </thead>
        <tbody id="komisi-tbody">
          <tr><td colspan="7" class="bcr-empty">Memuat data komisi...</td></tr>
        </tbody>
        <tfoot id="komisi-tfoot"></tfoot>
      </table>
    </div>
    <div class="data-foot bcr-foot" id="komisi-pagination"></div>
  </section>
</div>
<?= $this->endSection() ?>
