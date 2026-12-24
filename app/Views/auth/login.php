<!doctype html>
<html lang="id">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <meta name="theme-color" content="#0f4c3a" />
    <title><?= esc($title ?? 'Masuk | BCR CRM & Penjualan') ?></title>
    <link rel="icon" type="image/png" href="<?= base_url('img/favicon.png') ?>?v=<?= @filemtime(FCPATH . 'img/favicon.png') ?: 1 ?>" />
    <link rel="apple-touch-icon" href="<?= base_url('img/favicon.png') ?>?v=<?= @filemtime(FCPATH . 'img/favicon.png') ?: 1 ?>" />
    <?php foreach (['css/base-layout.css', 'css/auth.css'] as $cssFile): ?>
      <link rel="stylesheet" href="<?= base_url($cssFile) ?>?v=<?= @filemtime(FCPATH . $cssFile) ?: 1 ?>" />
    <?php endforeach; ?>
  </head>
  <body class="auth-page">
    <!-- Background Layers -->
    <div class="auth-bg" aria-hidden="true">
      <div
        class="auth-bg-photo"
        style="background-image: url('<?= base_url('img/login-bg.jpg') ?>?v=<?= @filemtime(FCPATH . 'img/login-bg.jpg') ?: 1 ?>');"
      ></div>

      <!-- Top-left curved green wave -->
      <svg class="auth-wave-top-left" viewBox="0 0 360 320" fill="none" preserveAspectRatio="xMinYMin slice">
        <path d="M0 0H340C240 50 132 108 64 214C34 260 14 294 0 320V0Z" fill="#4f8b75" fill-opacity="0.82" />
        <path d="M0 0H285C192 38 100 94 42 192C18 232 6 266 0 296V0Z" fill="#0b4635" />
      </svg>

      <!-- Subtle faded botanical leaf silhouettes on the right -->
      <svg class="auth-leaves-right" viewBox="0 0 640 760" fill="none" preserveAspectRatio="xMaxYMid meet">
        <path
          d="M520 55C405 110 315 215 280 355C395 335 495 250 538 125C544 102 548 78 520 55Z"
          fill="#d7e7de"
          fill-opacity="0.6"
        />
        <path
          d="M615 220C485 235 375 305 312 420C432 435 545 385 615 278V220Z"
          fill="#e0eee6"
          fill-opacity="0.65"
        />
        <path
          d="M640 430C525 412 415 448 338 538C452 578 568 552 640 478V430Z"
          fill="#d7e7de"
          fill-opacity="0.52"
        />
      </svg>

      <!-- Bottom sweeping green wave -->
      <svg class="auth-wave-bottom" viewBox="0 0 1440 200" fill="none" preserveAspectRatio="none">
        <path
          d="M0 165C150 112 315 116 490 148C690 185 885 182 1085 128C1230 89 1350 38 1440 0V200H0V165Z"
          fill="#6fa590"
          fill-opacity="0.58"
        />
        <path
          d="M0 182C160 128 330 132 515 162C725 196 925 192 1125 138C1260 101 1368 56 1440 26V200H0V182Z"
          fill="#0c4d3a"
        />
      </svg>
    </div>

    <!-- Main Two-Column Layout -->
    <main class="auth-layout">
      <!-- Left Branding & Hero Panel -->
      <section class="auth-hero" aria-label="Bumi Citra Regency">
        <div class="auth-brand">
          <div class="auth-logo-box">
            <img
              class="auth-logo"
              src="<?= base_url('logo-bcr.png') ?>?v=<?= @filemtime(FCPATH . 'logo-bcr.png') ?: 1 ?>"
              alt="Logo Bumi Citra Regency"
            />
          </div>
          <div class="auth-brand-text">
            <strong>Bumi Citra Regency</strong>
            <span>Sistem CRM &amp; Penjualan</span>
          </div>
        </div>

        <div class="auth-headline">
          <p>Solusi Terbaik untuk</p>
          <p><strong>Pengelolaan Penjualan</strong></p>
          <p>dan Pelanggan</p>
          <span class="auth-accent-bar" aria-hidden="true"></span>
        </div>
      </section>

      <!-- Right Login Card -->
      <section class="auth-card" aria-labelledby="loginTitle">
        <div class="auth-card-head">
          <div class="auth-card-icon" aria-hidden="true">
            <svg
              width="24"
              height="24"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              stroke-width="1.9"
              stroke-linecap="round"
              stroke-linejoin="round"
            >
              <rect x="4" y="11" width="16" height="10" rx="2" />
              <path d="M8 11V7a4 4 0 0 1 8 0v4" />
              <circle cx="12" cy="16" r="1" fill="currentColor" stroke="none" />
            </svg>
          </div>
          <div class="auth-card-title">
            <h1 id="loginTitle">Masuk ke Akun</h1>
            <p class="sub">Masukkan email dan kata sandi untuk melanjutkan.</p>
          </div>
        </div>

        <hr class="auth-divider" />

        <?php if (session()->getFlashdata('error')): ?>
          <div class="auth-alert auth-alert-error" role="alert">
            <span class="auth-alert-icon" aria-hidden="true">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor">
                <circle cx="12" cy="12" r="10" />
                <rect x="11" y="7" width="2" height="6" rx="1" fill="#ffffff" />
                <circle cx="12" cy="16.5" r="1.2" fill="#ffffff" />
              </svg>
            </span>
            <span><?= esc(session()->getFlashdata('error')) ?></span>
          </div>
        <?php endif; ?>

        <?php if (session()->getFlashdata('success')): ?>
          <div class="auth-alert auth-alert-success" role="status">
            <span class="auth-alert-icon" aria-hidden="true">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor">
                <circle cx="12" cy="12" r="10" />
                <path
                  d="M8.5 12.2l2.3 2.3 4.7-5"
                  fill="none"
                  stroke="#ffffff"
                  stroke-width="2"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                />
              </svg>
            </span>
            <span><?= esc(session()->getFlashdata('success')) ?></span>
          </div>
        <?php endif; ?>

        <?php if (session()->getFlashdata('errors')): ?>
          <div class="auth-alert auth-alert-error" role="alert">
            <span class="auth-alert-icon" aria-hidden="true">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor">
                <circle cx="12" cy="12" r="10" />
                <rect x="11" y="7" width="2" height="6" rx="1" fill="#ffffff" />
                <circle cx="12" cy="16.5" r="1.2" fill="#ffffff" />
              </svg>
            </span>
            <div>
              <?php foreach ((array) session()->getFlashdata('errors') as $err): ?>
                <div><?= esc($err) ?></div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <form action="<?= base_url('login') ?>" method="post" class="auth-form">
          <?= csrf_field() ?>

          <div class="auth-field">
            <label for="email">Email</label>
            <div class="input-wrap">
              <span class="input-icon" aria-hidden="true">
                <svg
                  width="18"
                  height="18"
                  viewBox="0 0 24 24"
                  fill="none"
                  stroke="currentColor"
                  stroke-width="1.8"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                >
                  <rect x="3" y="5" width="18" height="14" rx="2" />
                  <path d="m3 7 9 6 9-6" />
                </svg>
              </span>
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
          </div>

          <div class="auth-field">
            <label for="password">Kata Sandi</label>
            <div class="input-wrap pass-wrap">
              <span class="input-icon" aria-hidden="true">
                <svg
                  width="18"
                  height="18"
                  viewBox="0 0 24 24"
                  fill="none"
                  stroke="currentColor"
                  stroke-width="1.8"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                >
                  <rect x="4" y="11" width="16" height="10" rx="2" />
                  <path d="M8 11V7a4 4 0 0 1 8 0v4" />
                  <circle cx="12" cy="16" r="1" fill="currentColor" stroke="none" />
                </svg>
              </span>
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
                  width="19"
                  height="19"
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
                  width="19"
                  height="19"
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

          <button type="submit" class="auth-submit">
            <svg
              width="20"
              height="20"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              stroke-width="2"
              stroke-linecap="round"
              stroke-linejoin="round"
              aria-hidden="true"
            >
              <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4" />
              <polyline points="10 17 15 12 10 7" />
              <line x1="15" y1="12" x2="3" y2="12" />
            </svg>
            <span>Masuk</span>
          </button>
        </form>

        <div class="auth-card-foot">
          &copy; <?= date('Y') ?> Bumi Citra Regency
        </div>
      </section>
    </main>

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
