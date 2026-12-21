<?php
/** Offline fallback — internet/server band hone par dikhne wala page. */
define('CRM_APP', true);
require_once __DIR__ . '/includes/functions.php';
?><!DOCTYPE html>
<html lang="hi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Offline · <?= e(cfg('app_name', 'RP Master CRM')) ?></title>
<link rel="icon" href="<?= e(base_url()) ?>/assets/img/favicon.svg" type="image/svg+xml">
<style>
  *{box-sizing:border-box}
  body{margin:0;min-height:100vh;display:grid;place-items:center;padding:22px;font-family:"Segoe UI",system-ui,sans-serif;
       background:radial-gradient(circle at 20% 15%,#e0e7ff,#f8fafc 62%);color:#0f172a}
  html.dark body{background:radial-gradient(circle at 20% 15%,#16204a,#080d1c 62%);color:#eef2ff}
  .card{max-width:460px;width:100%;background:#fff;border:1px solid #e2e8f0;border-radius:22px;padding:38px 32px;text-align:center;
        box-shadow:0 30px 60px -34px rgba(15,23,42,.4)}
  html.dark .card{background:#101830;border-color:#223052}
  .ic{width:74px;height:74px;border-radius:22px;display:grid;place-items:center;margin:0 auto 20px;background:#eef2ff;color:#4f46e5}
  html.dark .ic{background:#1c2350;color:#a5b4fc}
  h1{font-size:20px;margin:0 0 10px}
  p{color:#64748b;font-size:14px;line-height:1.7;margin:0 0 6px}
  html.dark p{color:#94a3b8}
  button,a.btn{margin-top:20px;display:inline-block;border:0;cursor:pointer;text-decoration:none;
        background:#4f46e5;color:#fff;font-size:13.5px;font-weight:600;padding:12px 22px;border-radius:11px}
</style>
</head>
<body>
  <div class="card">
    <div class="ic">
      <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
        <path d="M2 12h4l2-6 3 12 2.5-8 2 4h6.5"/>
      </svg>
    </div>
    <h1>Aap offline hain</h1>
    <p>App ka data live server se aata hai, isliye internet zaroori hai.</p>
    <p>Network wapas aane par neeche wala button dabayein.</p>
    <button type="button" onclick="location.reload()">Dobara try karein</button>
  </div>
  <script>
  try {
    var t = localStorage.getItem('rp-theme');
    if (t === 'dark' || (!t && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark');
  } catch (e) {}
  </script>
</body>
</html>
