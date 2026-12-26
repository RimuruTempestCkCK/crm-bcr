<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
  $eyeIcon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" width="17" height="17" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
  $rolePrefix = strtolower((string) (session('user_role') ?? 'sales'));
?>
<div class="bcr-page-title">
  <h1>Ganti Password</h1>
  <p class="bcr-page-sub">Perbarui kata sandi akun Anda secara berkala.</p>
</div>

<div class="grid form-examples">
  <section class="col-6 card profile-card">
    <div class="card-head" style="padding:0 0 14px;margin-bottom:14px;border-bottom:1px solid var(--border-soft)">
      <div>
        <h2 class="card-title">Keamanan Akun</h2>
        <p class="bcr-page-sub" style="margin-top:2px">Gunakan kata sandi minimal 4 karakter dan hindari memakai ulang password lama.</p>
      </div>
    </div>
    <form id="change-pass-form" onsubmit="BCR.submitChangePassword(event)">
      <div class="form-grid" style="grid-template-columns:1fr">
        <div class="field">
          <label class="field-label" for="current_password">Password Lama</label>
          <div class="bcr-pw-wrap">
            <input id="current_password" name="current_password" class="input" type="password" placeholder="Masukkan password lama" autocomplete="current-password" required />
            <button type="button" class="bcr-eye-btn bcr-pw-btn" onclick="BCR.toggleFieldPw('current_password', this)" aria-label="Tampilkan password" title="Tampilkan password"><?= $eyeIcon ?></button>
          </div>
        </div>

        <div class="field">
          <label class="field-label" for="new_password">Password Baru</label>
          <div class="bcr-pw-wrap">
            <input id="new_password" name="new_password" class="input" type="password" placeholder="Minimal 4 karakter" autocomplete="new-password" minlength="4" required />
            <button type="button" class="bcr-eye-btn bcr-pw-btn" onclick="BCR.toggleFieldPw('new_password', this)" aria-label="Tampilkan password" title="Tampilkan password"><?= $eyeIcon ?></button>
          </div>
        </div>

        <div class="field">
          <label class="field-label" for="confirm_password">Konfirmasi Password Baru</label>
          <div class="bcr-pw-wrap">
            <input id="confirm_password" name="confirm_password" class="input" type="password" placeholder="Ulangi password baru" autocomplete="new-password" minlength="4" required />
            <button type="button" class="bcr-eye-btn bcr-pw-btn" onclick="BCR.toggleFieldPw('confirm_password', this)" aria-label="Tampilkan password" title="Tampilkan password"><?= $eyeIcon ?></button>
          </div>
        </div>
      </div>

      <div id="change-pass-msg" class="alert" style="display:none;margin-top:14px"></div>

      <div class="form-actions">
        <a href="<?= base_url($rolePrefix . '/dashboard') ?>" class="btn btn--ghost">Kembali</a>
        <span class="spacer"></span>
        <button type="submit" class="btn btn--primary" id="change-pass-btn">Simpan Password</button>
      </div>
    </form>
  </section>
</div>
<?= $this->endSection() ?>
