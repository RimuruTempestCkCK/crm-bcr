<!doctype html>
<html lang="id">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <meta name="theme-color" content="#103d35" />
    <title><?= esc($title ?? 'Masuk | BCR CRM & Penjualan') ?></title>
    <link rel="icon" type="image/png" href="<?= base_url('img/favicon.png') ?>?v=<?= @filemtime(FCPATH . 'img/favicon.png') ?: 1 ?>" />
    <link rel="apple-touch-icon" href="<?= base_url('img/favicon.png') ?>?v=<?= @filemtime(FCPATH . 'img/favicon.png') ?: 1 ?>" />
    <?php foreach (['css/base-layout.css', 'css/auth.css'] as $cssFile): ?>
      <link rel="stylesheet" href="<?= base_url($cssFile) ?>?v=<?= @filemtime(FCPATH . $cssFile) ?: 1 ?>" />
    <?php endforeach; ?>
  </head>
  <body class="auth-page">
    <div class="auth-shell">
      <section class="auth-card" aria-labelledby="loginTitle">
        <div class="auth-brand">
          <div class="auth-logo-box">
            <img
              class="auth-logo"
              src="<?= base_url('logo-bcr.png') ?>"
              alt="Logo Bumi Citra Regency"
            />
          </div>
          <div class="auth-brand-text">
            <b>Bumi Citra Regency</b>
            <span>Sistem CRM &amp; Penjualan</span>
          </div>
        </div>

        <div class="auth-head">
          <h1 id="loginTitle">Masuk ke Akun</h1>
          <p class="sub">Masukkan email dan kata sandi untuk melanjutkan.</p>
        </div>

        <?php if (session()->getFlashdata('error')): ?>
          <div class="auth-alert auth-alert-error" role="alert">
            <?= esc(session()->getFlashdata('error')) ?>
          </div>
        <?php endif; ?>

        <?php if (session()->getFlashdata('success')): ?>
          <div class="auth-alert auth-alert-success" role="status">
            <?= esc(session()->getFlashdata('success')) ?>
          </div>
        <?php endif; ?>

        <?php if (session()->getFlashdata('errors')): ?>
          <div class="auth-alert auth-alert-error" role="alert">
            <?php foreach ((array) session()->getFlashdata('errors') as $err): ?>
              <div><?= esc($err) ?></div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <form action="<?= base_url('login') ?>" method="post" class="auth-form">
          <?= csrf_field() ?>

          <div class="auth-field">
            <label for="email">Email</label>
            <input
              id="email"
              type="email"
              name="email"
              value="<?= esc(old('email') ?? '') ?>"
              placeholder="nama@bcr.id"
              autocomplete="email"
              required
            />
          </div>

          <div class="auth-field">
            <label for="password">Kata Sandi</label>
            <div class="pass-wrap">
              <input
                id="password"
                type="password"
                name="password"
                placeholder="Masukkan kata sandi"
                autocomplete="current-password"
                required
              />
              <button
                type="button"
                class="pass-toggle"
                onclick="togglePassword()"
                aria-label="Tampilkan kata sandi"
                aria-pressed="false"
                title="Tampilkan kata sandi"
              >
                <svg
                  class="icon-eye"
                  width="18"
                  height="18"
                  viewBox="0 0 24 24"
                  fill="none"
                  stroke="currentColor"
                  stroke-width="1.8"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  aria-hidden="true"
                >
                  <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" />
                  <circle cx="12" cy="12" r="3" />
                </svg>
                <svg
                  class="icon-eye-off"
                  width="18"
                  height="18"
                  viewBox="0 0 24 24"
                  fill="none"
                  stroke="currentColor"
                  stroke-width="1.8"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  aria-hidden="true"
                  hidden
                >
                  <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24" />
                  <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c6.5 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68" />
                  <path d="M6.61 6.61A13.53 13.53 0 0 0 2 12s3.5 7 10 7a9.74 9.74 0 0 0 5.39-1.61" />
                  <line x1="2" y1="2" x2="22" y2="22" />
                </svg>
              </button>
            </div>
          </div>

          <button type="submit" class="btn primary auth-submit">Masuk</button>
        </form>
      </section>
      <p class="auth-foot">&copy; <?= date('Y') ?> Bumi Citra Regency</p>
    </div>

    <script>
      function togglePassword() {
        const input = document.getElementById('password');
        const btn = document.querySelector('.pass-toggle');
        const eye = btn.querySelector('.icon-eye');
        const eyeOff = btn.querySelector('.icon-eye-off');
        const show = input.type === 'password';

        input.type = show ? 'text' : 'password';
        eye.hidden = show;
        eyeOff.hidden = !show;
        btn.setAttribute('aria-pressed', String(show));
        btn.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
        btn.title = show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi';
      }
    </script>
  </body>
</html>
