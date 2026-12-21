<?php
/**
 * RP Master CRM — Main configuration
 * -------------------------------------------------
 * XAMPP / Hostinger par deploy karne se pehle sirf is file me
 * database details change karni hai.
 *
 * XAMPP default:  host=localhost, user=root, password="" , database=rp_crm
 * Hostinger:      host=localhost, user=uXXXXXX_rpcrm, password=***, database=uXXXXXX_rpcrm
 *
 * !! LOGIN NA HO TO SABSE PEHLE: /db-setup.php?key=rpcheck123  (wizard: DB test + select + auto-save)
 *    Detail diagnostic: /check-db.php?key=rpcheck123
 *    (30 second me wajah pata chal jaati hai — detail guide: GUIDE-LOGIN-DB-FIX-HINDI.md)
 *
 * NOTE: Hostinger par database ka naam aksar "u12345678_rpcrm" hota hai — sirf "rp_crm" nahi.
 *       Galat details par app koi naya database/demo data nahi banati — saaf "Database Error"
 *       page aata hai (exact code + fix). Aapka purana data safe rehta hai.
 *
 * SECURITY (2026-12-21): Asli Hostinger credentials is file se HATA diye gaye hain
 * (pehle yahan hard-coded the aur zip ke saath GitHub par chale gaye the).
 * !! Purana DB password ROTATE karein hPanel se — wo expose ho chuka hai. !!
 * Ab values environment variables se aati hain (RP_DB_NAME / RP_DB_USER / RP_DB_PASS),
 * ya Hostinger par /db-setup.php?key=... wizard se yahan save karwayein,
 * ya local testing ke liye config.local.php banayein (gitignored, upload na karein).
 */

$rp_config = [
    'app_name'    => 'RP Master CRM',
    'version'     => '2.3.0',
    'timezone'    => 'Asia/Kolkata',

    // ---------------- Database ----------------
    // XAMPP:    host=localhost  database=rp_crm   username=root  password=""
    // Hostinger: host=localhost database=u12345678_rpcrm username=u12345678_rpcrm password=***
    //           (poora naam copy karein — sirf "rpcrm" nahi)
    // Test karne ke liye: /db-setup.php   (wizard)  ya  /check-db.php  (doctor)
    'db' => [
        'driver' => 'mysql',
        'host'     => 'localhost',          // XAMPP: localhost · Hostinger: localhost
        'port' => 3306,
        'socket'   => '',                  // shared hosting par kabhi zaroori hota hai (khaali chhod dein)
        // Real credentials yahan kabhi COMMIT na karein — env vars ya config.local.php use karein.
        'database' => getenv('RP_DB_NAME') ?: 'rp_crm',
        'username' => getenv('RP_DB_USER') ?: 'root',
        'password' => getenv('RP_DB_PASS') ?: '',

        // IMPORTANT:
        // false = MySQL fail hone par saaf ERROR dikhega (recommended — data
        //         kahin aur na chala jaye).
        // true  = MySQL fail hone par app chup-chaap storage/crm.sqlite par chal
        //         jayegi (sirf demo/preview ke liye — ASLI data wahan nahi hota).
        'auto_fallback_sqlite' => false,
        'sqlite_path'          => __DIR__ . '/storage/crm.sqlite',

        // Database apne aap banane ki koshish (sirf jab database na mile).
        // Hostinger par database hPanel se banega, isliye false.
        'create_database' => false,
    ],

    // Pehli baar chalane par tables + admin user auto-create honge.
    'auto_install'     => true,

    // false = khaali CRM (sirf admin user, koi fake client nahi) — LIVE ke liye yahi sahi hai.
    // true  = 8 demo users + 30 demo clients bhi bhar do (sirf practice/demo ke liye).
    // Setup page (setup.php) se bhi demo data kabhi bhi load ho sakta hai.
    'seed_demo_data'   => false,

    // Database ki technical detail error page par dikhayein (Hostinger par
    // setup ke waqt true rakhein, live jaane se pehle false kar dein).
    'debug_db'         => true,

    // Demo mode = OTP screen par dikhega (email server set nahi hai to useful).
    // Hostinger par SMTP set karne ke baad Settings se band kar dena.
    'demo_mode'        => true,

    // Login OTP
    'otp_expiry_minutes' => 10,
    'otp_resend_seconds' => 45,
    'login_max_attempts' => 6,

    // Default network lock (Settings page se on/off ho sakta hai)
    'network_lock' => [
        'enabled'           => false,
        'allowed_prefixes'  => '192.168.,10.,172.16.,172.17.,172.18.,172.19.,172.2,127.,::1',
    ],

    // Default SMTP (Settings page se override hota hai)
    'smtp' => [
        'enabled'   => false,
        'host'      => '',
        'port'      => 587,
        'secure'    => 'tls',       // tls | ssl | none
        'username'  => '',
        'password'  => '',
        'from'      => 'no-reply@rpmaster.local',
        'from_name' => 'RP Master CRM',
    ],
];

/* ------------------------------------------------------------------
   LOCAL / DEV OVERRIDE (optional)
   ------------------------------------------------------------------
   Agar isi folder me `config.local.php` rakhi ho to uski values
   upar wali values ko override kar deti hain — sirf local testing ke
   liye. Ye file server par UPLOAD NA karein (deploy karte waqt
   chhod dein), aur .htaccess ise block karta hai.
   ------------------------------------------------------------------ */
$__localCfg = __DIR__ . '/config.local.php';
if (is_file($__localCfg)) {
    $__override = @include $__localCfg;
    if (is_array($__override)) {
        if (isset($__override['db']) && is_array($__override['db'])) {
            $rp_config['db'] = array_merge($rp_config['db'], $__override['db']);
            unset($__override['db']);
        }
        $rp_config = array_merge($rp_config, $__override);
    }
    unset($__override);
}
unset($__localCfg);

return $rp_config;
