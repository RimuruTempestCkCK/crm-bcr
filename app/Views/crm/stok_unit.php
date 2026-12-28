<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="bcr-page-title">
  <h1>Stok Rumah</h1>
  <p class="bcr-page-sub">Denah interaktif ketersediaan dan status kavling Bumi Citra Regency.</p>
</div>

<div class="bcr-mp-controls">
  <div class="bcr-mp-filters">
    <div class="field bcr-search-field">
      <span class="ico-left" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg></span>
      <input type="search" id="unit-search" class="input" aria-label="Cari unit rumah" placeholder="Cari kode, blok, tipe..." oninput="BCR.onUnitSearch()" />
    </div>
    <select class="select" id="unit-status-select" aria-label="Filter status" onchange="BCR.setUnitFilter(this.value)">
      <option value="all">Semua status</option>
      <option value="Tersedia">Tersedia</option>
      <option value="Belum Dibuka">Belum Dibuka</option>
      <option value="Menunggu Approval">Menunggu Approval</option>
      <option value="Terjual">Terjual</option>
    </select>
  </div>

  <div class="bcr-mp-bar-right">
    <div class="bcr-mp-legend" id="unit-legend">
      <span class="bcr-leg-item"><i class="is-avail"></i>Tersedia <b id="cnt-avail">0</b></span>
      <span class="bcr-leg-item"><i class="is-hold"></i>Belum Dibuka <b id="cnt-hold">0</b></span>
      <span class="bcr-leg-item"><i class="is-book"></i>Menunggu Approval <b id="cnt-book">0</b></span>
      <span class="bcr-leg-item"><i class="is-sold"></i>Terjual <b id="cnt-sold">0</b></span>
      <span class="bcr-leg-total">Total <b id="cnt-total">0</b></span>
    </div>
    <div class="bcr-zoom-ctrl" role="group" aria-label="Kontrol zoom denah">
      <button type="button" class="bcr-zoom-btn" onclick="BCR.zoomMap(-0.1)" title="Perkecil" aria-label="Perkecil">&minus;</button>
      <span class="bcr-zoom-val" id="mp-zoom-val">100%</span>
      <button type="button" class="bcr-zoom-btn" onclick="BCR.zoomMap(0.1)" title="Perbesar" aria-label="Perbesar">+</button>
    </div>
  </div>
</div>

<div class="bcr-siteplan-viewport" id="mp-viewport">
  <div class="bcr-siteplan-stage" id="mp-stage">
    <div class="bcr-plan-board" id="mp-board">
      <div class="bcr-empty" style="padding:80px 16px">Memuat denah masterplan...</div>
    </div>
  </div>
  <div class="bcr-mp-hint">Geser untuk eksplorasi &middot; Scroll / + &minus; untuk zoom &middot; Klik kavling untuk detail</div>
</div>
<?= $this->endSection() ?>
