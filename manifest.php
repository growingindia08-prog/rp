<?php
/**
 * Web App Manifest — "Install as app" ke liye.
 * Phone/desktop browser isi file se naam, icon, colour aur window mode leta hai.
 */
define('CRM_APP', true);
require_once __DIR__ . '/includes/functions.php';
/* Link Privacy ke liye (token wale shortcuts). DB na ho to bhi app na toote. */
try {
    require_once __DIR__ . '/includes/db.php';
    if (function_exists('db')) { db(); }          // connection lazy hai — yahan kho jata hai
    if (is_file(__DIR__ . '/includes/links.php')) require_once __DIR__ . '/includes/links.php';
} catch (Throwable $e) { /* plain links fallback */ }

/** Shortcut URL — privacy ON ho to opaque token, warna plain */
$shortcut = function (string $page) use ($base): string {
    try {
        if (function_exists('route_token')) {
            $u = url($page);
            if ($u !== '') return $u;
        }
    } catch (Throwable $e) {}
    return $base . '/index.php?page=' . rawurlencode($page);
};

/* Naam DB setting se (admin badal sakta hai), warna config se */
$appName = 'RP Master CRM';
try {
    if (function_exists('setting')) $appName = (string) (setting('app_name') ?: cfg('app_name', 'RP Master CRM'));
} catch (Throwable $e) {
    $appName = (string) cfg('app_name', 'RP Master CRM');
}
$short    = 'RP CRM';
$base     = base_url();
$iconPath = $base . '/assets/img/icons/';

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=3600');

$manifest = [
    'id'               => $base . '/?app=1',
    'name'             => $appName,
    'short_name'       => $short,
    'description'      => 'Clients, status pipeline, collections, attendance aur team chat — ek hi app me.',
    'start_url'        => $base . '/index.php?source=pwa',
    'scope'            => $base . '/',
    'display'          => 'standalone',
    'display_override' => ['window-controls-overlay', 'standalone', 'minimal-ui'],
    'orientation'      => 'any',
    'background_color' => '#0b1226',
    'theme_color'      => '#4f46e5',
    'lang'             => 'hi-IN',
    'dir'              => 'ltr',
    'categories'       => ['business', 'productivity'],
    'prefer_related_applications' => false,
    'icons' => [
        ['src' => $iconPath . 'icon-32.png',  'sizes' => '32x32',   'type' => 'image/png'],
        ['src' => $iconPath . 'icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => $iconPath . 'icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => $iconPath . 'icon-maskable-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
        ['src' => $iconPath . 'icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
    'shortcuts' => [
        ['name' => 'Clients',     'short_name' => 'Clients',     'url' => $shortcut('clients'),     'icons' => [['src' => $iconPath . 'icon-192.png', 'sizes' => '192x192']]],
        ['name' => 'Attendance',  'short_name' => 'Attendance',  'url' => $shortcut('attendance'),  'icons' => [['src' => $iconPath . 'icon-192.png', 'sizes' => '192x192']]],
        ['name' => 'Collections', 'short_name' => 'Collections', 'url' => $shortcut('collections'), 'icons' => [['src' => $iconPath . 'icon-192.png', 'sizes' => '192x192']]],
        ['name' => 'Chats',       'short_name' => 'Chats',       'url' => $shortcut('chats'),       'icons' => [['src' => $iconPath . 'icon-192.png', 'sizes' => '192x192']]],
    ],
];

echo json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
