<?php
  $statusCode = (int) ($code ?? 500);
  $heading    = (string) ($title ?? 'Terjadi Kesalahan');
  $desc       = (string) ($message ?? 'Permintaan Anda tidak dapat diproses saat ini. Silakan coba beberapa saat lagi.');
  $homeUrl    = function_exists('base_url') ? base_url('/') : '/';
  $loginUrl   = function_exists('base_url') ? base_url('login') : '/login';
  $isAuth     = function_exists('session') && session()->get('logged_in');
  $rolePrefix = $isAuth ? strtolower((string) (session()->get('user_role') ?? '')) : '';
  $dashUrl    = ($isAuth && $rolePrefix !== '' && function_exists('base_url'))
      ? base_url($rolePrefix . '/dashboard')
      : $loginUrl;
  $ctaLabel   = $isAuth ? 'Kembali ke Dashboard' : 'Halaman Masuk';
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <title><?= $statusCode ?> &middot; <?= htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') ?> | Bumi Citra Regency</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" />
    <style>
      *, *::before, *::after { box-sizing: border-box; }
      body {
        margin: 0;
        min-height: 100dvh;
        font-family: 'Inter', system-ui, -apple-system, sans-serif;
        background: #f5f7f6;
        color: #11241f;
        display: grid;
        place-items: center;
        padding: 24px;
      }
      .bcr-err-card {
        width: min(480px, 100%);
        background: #ffffff;
        border: 1px solid #dfe6e3;
        border-radius: 18px;
        padding: 36px 32px;
        text-align: center;
        box-shadow: 0 12px 32px rgba(17, 59, 49, 0.06);
      }
      .bcr-err-brand {
        font-size: 13px;
        font-weight: 700;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: #113b31;
        margin-bottom: 22px;
      }
      .bcr-err-icon {
        width: 56px;
        height: 56px;
        margin: 0 auto 14px;
        border-radius: 14px;
        background: #e6f2ee;
        color: #113b31;
        display: grid;
        place-items: center;
      }
      .bcr-err-code {
        font-size: clamp(2.6rem, 8vw, 3.6rem);
        font-weight: 800;
        line-height: 1;
        letter-spacing: -0.04em;
        color: #113b31;
        margin: 0 0 8px;
      }
      .bcr-err-title {
        font-size: 1.25rem;
        font-weight: 700;
        margin: 0 0 10px;
        color: #11241f;
      }
      .bcr-err-desc {
        font-size: 14px;
        line-height: 1.6;
        color: #526760;
        margin: 0 0 26px;
      }
      .bcr-err-actions {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        flex-wrap: wrap;
      }
      .bcr-err-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        height: 40px;
        padding: 0 18px;
        border-radius: 10px;
        font-size: 13.5px;
        font-weight: 600;
        text-decoration: none;
        border: 1px solid transparent;
        cursor: pointer;
        transition: background 0.15s ease, border-color 0.15s ease;
      }
      .bcr-err-btn--primary {
        background: #113b31;
        color: #ffffff;
      }
      .bcr-err-btn--primary:hover {
        background: #0d2f27;
      }
      .bcr-err-btn--ghost {
        background: #ffffff;
        color: #113b31;
        border-color: #cbd7d2;
      }
      .bcr-err-btn--ghost:hover {
        background: #f2f6f4;
      }
      @media (max-width: 480px) {
        .bcr-err-card { padding: 28px 20px; }
        .bcr-err-actions { flex-direction: column; align-items: stretch; }
      }
    </style>
  </head>
  <body>
    <main class="bcr-err-card" role="main">
      <div class="bcr-err-brand">Bumi Citra Regency</div>
      <div class="bcr-err-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
          <path d="M3 9.5 12 3l9 6.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V9.5z"/>
        </svg>
      </div>
      <div class="bcr-err-code"><?= $statusCode ?></div>
      <h1 class="bcr-err-title"><?= htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') ?></h1>
      <p class="bcr-err-desc"><?= htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') ?></p>
      <div class="bcr-err-actions">
        <button type="button" class="bcr-err-btn bcr-err-btn--ghost" onclick="history.back()">Kembali</button>
        <a href="<?= htmlspecialchars($dashUrl ?: $homeUrl, ENT_QUOTES, 'UTF-8') ?>" class="bcr-err-btn bcr-err-btn--primary"><?= htmlspecialchars($ctaLabel, ENT_QUOTES, 'UTF-8') ?></a>
      </div>
    </main>
  </body>
</html>
