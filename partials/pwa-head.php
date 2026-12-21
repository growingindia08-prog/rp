<?php
/**
 * PWA / App-install meta + theme boot.
 * Har public entry point (header, login, intake) ise include karta hai.
 *
 * $pwaTitle optional — document title prefix ke liye nahi, sirf consistency.
 */
if (!defined('CRM_APP')) { exit; }
$pwaBase  = base_url();
$pwaTheme = '#4f46e5';
?>
<meta name="application-name" content="<?= e(setting('app_name', 'RP Master CRM')) ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="RP CRM">
<meta name="mobile-web-app-capable" content="yes">
<meta name="theme-color" content="<?= e($pwaTheme) ?>" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#0b1226" media="(prefers-color-scheme: dark)">
<link rel="manifest" href="<?= e($pwaBase) ?>/manifest.php">
<link rel="apple-touch-icon" href="<?= e($pwaBase) ?>/assets/img/icons/apple-touch-icon.png">
<link rel="icon" type="image/png" sizes="32x32" href="<?= e($pwaBase) ?>/assets/img/icons/icon-32.png">
<script>
  window.RP_BASE = <?= json_encode(base_url() . '/', JSON_UNESCAPED_SLASHES) ?>;
  /* Deploy ke baad purana cache khud saaf ho — user ko Ctrl+F5 dabane ki zarurat na pade.
     CSS/JS ka tag FILE ke content se banta hai, isliye naya upload = naya tag. */
  window.RP_ASSET_TAG = <?= json_encode(asset_tag('css/app.css') . '-' . asset_tag('js/app.js'), JSON_UNESCAPED_SLASHES) ?>;
  (function () {
    try {
      var prev = localStorage.getItem('rp_asset_tag');
      localStorage.setItem('rp_asset_tag', window.RP_ASSET_TAG);
      if (prev && prev !== window.RP_ASSET_TAG && 'serviceWorker' in navigator) {
        navigator.serviceWorker.ready.then(function (reg) {
          var c = navigator.serviceWorker.controller || reg.active;
          if (c) c.postMessage({ type: 'purge' });
        }).catch(function () {});
      }
    } catch (e) {}
  })();
  /* Theme + app-mode — body paint se pehle (koi flash nahi) */
  (function () {
    var root = document.documentElement;
    try {
      var t = localStorage.getItem('rp-theme');
      if (t === 'dark' || (!t && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
        root.classList.add('dark');
      }
    } catch (e) {}
    try {
      var modes = ['standalone', 'window-controls-overlay', 'minimal-ui', 'fullscreen'];
      var isApp = modes.some(function (m) { return window.matchMedia('(display-mode: ' + m + ')').matches; })
        || (window.navigator.standalone === true);
      if (isApp) root.classList.add('app-mode');
      window.matchMedia('(display-mode: standalone)').addEventListener('change', function (ev) {
        root.classList.toggle('app-mode', ev.matches);
      });
    } catch (e) {}
  })();

  /* Install prompt ko jaldi pakad lein (app.js baad me load hota hai) */
  window.__rpInstallPrompt = null;
  window.addEventListener('beforeinstallprompt', function (ev) {
    ev.preventDefault();
    window.__rpInstallPrompt = ev;
    try { document.dispatchEvent(new CustomEvent('rp-installable')); } catch (e) {}
  });
</script>
