# RP Master CRM — Complete CRM System (PHP + MySQL)

> **Repository note (2026-12-21):** Ye repo ab source-first hai — `rp-crm.zip` hata diya gaya hai.
> Zip me asli Hostinger DB credentials (`config.php`) aur live `storage/activity.log` + `php-error.log`
> the, jo public-ish ho gaye the. **DB password hPanel se rotate karein.**
> Ab `config.php` credentials environment variables (`RP_DB_NAME`/`RP_DB_USER`/`RP_DB_PASS`) se leta hai,
> local files gitignored hain (`.gitignore` dekhein), aur deploy zip `tools/build-deploy-zip.sh` se banta hai.
> Neeche ki poori guide (features/install) asal app ki hai — waisi ki waisi rakhi hai.

---

PDF specification ke hisaab se bana hua **ready-to-use CRM**. XAMPP par localhost test ke liye aur Hostinger par direct live website ke liye — dono ke liye tayyar.

> **Ek line me (v2.3):** Clients + Status Pipeline + Remarks + **Follow-ups (auto hide / top)** + **6-role hierarchy + Teams** + **Task assign** + **Announcements** + **Staff Directory** + **Global mobile lock** + Attendance + Collections + Calendar + Chats + Reports + EOD + Group chat + Dashboard + Email-OTP login — sab kuch ek hi system me.
>
> **Install bhi ho sakta hai:** Chrome/Edge me "Install app" dabakar yehi CRM Windows/Mac par alag app window me chalti hai (WhatsApp Desktop jaisa), aur phone par home-screen app ban jati hai. Ek hi codebase, ek hi data.

---

## 1. Demo Login

| Role | User ID | Password | Kya kar sakta hai |
|---|---|---|---|
| **Admin** | `admin` | `Admin@123` | Sab kuch — users, clients, settings, delete |
| **Editor** | `priya.editor` | `Editor@123` | Clients add/edit (team-wide, configurable), remarks, events, apni attendance/collections |
| **User** | `amit.mehta` | `User@123` | **Sirf apna data** — apne clients, apni collections, apni attendance, chat |

**Login flow:** User ID + Password → **Email OTP** → Dashboard.

`demo_mode` ON hone par OTP screen par demo code bhi dikh jata hai (kyunki localhost par email server nahi hota). SMTP configure karne ke baad demo mode OFF kar dein — phir OTP sirf email par jayega.

---

## 2. Features (PDF ke har point ke hisaab se)

### Dashboard
- Clients: New / Cold / Warm / Hot / Prospect / Expected Closing / Closed / Active / Completed — har status ka count + pipeline %
- Users: Active / Offline / Total (live heartbeat se)
- Attendance: Present / Absent / Leave / Not marked (aaj ka)
- Calendar: Yesterday / Today / Tomorrow + **Upcoming events** (calendar me add kiya event dashboard par automatic)
- Collection: Today / Week / Month / Year / Total
- Extra: 7-din collection trend chart, top performers, recent clients, recent remarks, team presence

### Users
- Add User — Username (only alphabets), Mobile (only numbers), Email, User ID, Password, **Role (Admin / Editor / User)**
- User list — har row clickable (profile), Edit, Chat
- **User Profile** — username, mobile, email, user clients count, total collection, chat button, client table (status/date/time/remark), attendance summary, recent collections

### Clients
- Add Client — **sirf Client Name + Mobile zaroori**; Company, Email, **State + City (linked dropdown)**, Plan, Assign user aur Client User ID + Password sab **optional** (details baad me edit se bhar sakte hain)
- Naya client **New** status se start hota hai
- Client list — Status, Client name, Assigned username, Edit (sirf Admin/Editor)
- Filters: search, status, assigned user, sort, Table/Pipeline board
- **Client Profile** — saari details + **Add Status/Remark** (status dropdown + calendar date + time + remark) + remark table (latest sabse upar) + collections
- **Status Edit** — har status/remark entry par **Edit** button (status + date + time + remark badal sakte hain). Client ka current status uske latest remark se auto-sync hota hai
- **Final status lock** — jis entry ka status **Completed** hai wo **locked** (koi edit nahi). Client Completed hone ke baad uske status entries bhi lock — sirf naya note add hota hai. Admin Settings se final status badal sakta hai
- **Edit History (Admin only)** — kaun, kab, kya badla (purana → naya). Client profile par mini card + poora **Edit History** page (filters: type, user, date, search)

### Bulk Import (Excel / CSV)
- **Sidebar → Bulk Import** (Admin + Editor). Ek saath 2000 clients tak.
- **Sirf 2 columns zaroori** — Client Name + Mobile. Company / Email / State / City / Plan khaali ho to bhi row import ho jati hai (baaki columns optional)
- **Excel (.xlsx) ya CSV** — dono. Pure PHP reader (koi composer/PhpSpreadsheet dependency nahi), `ZipArchive` + `SimpleXML` par.
- **Template download** — formatted .xlsx (header colors, State/Status/Plan dropdowns, 3 sample rows, alag "Kaise bharein (Hindi)" sheet) + .csv version
- **Preview pehle, import baad me** — har row ka status: ✅ Ready / ⚠ Duplicate / ❌ Error + exact reason, filter buttons (All / Ready / Duplicate / Errors)
- **Smart parsing** — `+91 98765-43210` → `9876543210`, `01-11-2026` / `2026-11-01` / Excel serial date, `6.45 pm` → `18:45`, State khaali ho to **City se auto-detect**, Assign To me userid/naam/ID, Status galat ho to `New`
- **Duplicate protection** — same mobile (DB me ya file ke andar) ya same Portal User ID = skip (error nahi)
- **Partial import** — valid rows add ho jati hain, galat rows skip + report me list; baad me sirf galat rows wali file dobara upload kar dein
- **Report (.csv) download** — har row ka result + reason
- Imported clients par **normal status remark** banta hai, **Edit History** me "Source: Bulk import · file.xlsx" ke saath entry, aur Completed/final status ka lock bhi lagta hai
- **Editor** sirf khud ko assign kar sakta hai (baaki rows auto self-assign + preview me note). **User** role ke paas bulk import nahi.
- Limits: 8 MB / 2000 rows per file
- 📘 **Poori Hindi guide:** [`docs/GUIDE-BULK-IMPORT-HINDI.md`](docs/GUIDE-BULK-IMPORT-HINDI.md) (sirf 2 columns zaroori kaise)

### Public Client Form (Website Intake)
- **`intake.php`** — login ke bina khulne wala form. Client khud naam, mobile aur (chaahe to) company/email/state/city/requirement bhar deta hai → CRM me **New** client ban jata hai, remark ke saath.
- **Settings → Public Client Form** — form ON/OFF, kis user ko assign ho, heading aur intro text, public link copy button, aur pichhle 30 din ke submissions ka count.
- **Network lock is page par lagu nahi** — client kisi bhi network se bhar sake (baaki app waise hi office network tak limited).
- **Duplicate-safe** — wahi mobile pehle se ho to naya client nahi banta, purane client me note add hota hai.
- **Spam protection** — honeypot field + minimum 2-second fill time + per-IP limit (10 forms / hour).
- Sirf **naam + mobile** mandatory — baaki sab optional, isliye client aadha-adhoora form bhi bhej sakta hai.
- Har submission **Edit History** me `Source: Public form (intake.php)` ke saath dikhta hai.
- 📘 **Poori Hindi guide:** [`docs/GUIDE-PUBLIC-FORM-HINDI.md`](docs/GUIDE-PUBLIC-FORM-HINDI.md)

### Link Privacy (URL Hide)
- **Har internal link opaque token banta hai** — `index.php?r=K7mQ2xP9aB`
  - URL me **page ka naam nahi** (`clients`, `settings`, `history`…)
  - URL me **record id nahi** (`id=31`, `user=6`…)
  - URL me **search/filter nahi** (`q=Kunal`, `from=2026-11-01`…)
- Token ka matlab sirf server ke `route_tokens` table me hota hai — 56^10 combinations, guess karna practically impossible
- **Access control waisa hi** — token sirf "kaunsa page + kaunsa param" batata hai; login, role aur data-permission checks server par pehle jaise chalte hain (token se koi bypass nahi)
- **Purane links tootenge nahi** — `index.php?page=clients` khulte hi automatically naye token par redirect ho jata hai
- **GET filters bhi cover** — search/filter submit karte hi URL naye token me badal jata hai
- **Settings → Link Privacy** — ON/OFF + "Purane links expire karein" (tokens reset)
- Extra hardening: `Referrer-Policy: same-origin`, `X-Robots-Tag: noindex`, `Cache-Control: no-store` (back button se purana data na dikhe), `X-Powered-By` hide, `?v=` me asli version nahi
- **Setup tools** (`check-db.php`, `db-setup.php`, `reset-password.php`) — key ab URL me nahi rehti; ek baar `?key=` khulne par cookie set hoti hai aur URL saaf ho jata hai, ya form se key daalein
- 📘 **Poori Hindi guide:** [`docs/GUIDE-LINK-PRIVACY-HINDI.md`](docs/GUIDE-LINK-PRIVACY-HINDI.md)

### Install as App (Desktop / Mobile — PWA)

- ✅ **Ek hi codebase, do avatar** — browser tab me website, aur "Install app" ke baad **apni window** me app (URL bar/back button nahi)
- ✅ `manifest.php` — naam, short name, icons (192/512 + **maskable**), `display: standalone`, `window-controls-overlay`, shortcuts (Clients / Attendance / Collections / Chats)
- ✅ `sw.js` service worker — app-shell (CSS/JS/icons) cache, **PHP/data pages kabhi cache nahi**, `offline.php` fallback
- ✅ **Install button** topbar me (jab browser support kare) + **Settings → Install as App** card (Windows / Android / iPhone steps)
- ✅ Windows taskbar / Start Menu / desktop shortcut, Android home screen, iPhone "Add to Home Screen"
- ✅ App-mode CSS — safe-area insets (notch), drag region, browser-chrome spacing hataya gaya, install button app ke andar hide
- ✅ **Session wahi rehti hai** — install karne ke baad dobara login ki zarurat nahi (same browser profile)
- ✅ **Windows shortcut maker** — `tools/Create-Desktop-App.bat`: Chrome/Edge ka app-mode shortcut banata hai (desktop + Start Menu, apna icon aur alag session). **LAN IP par bhi chalta hai** (PWA install ke liye HTTPS chahiye, is shortcut ke liye nahi)
- ⚠️ Install prompt sirf **HTTPS** ya **localhost** par aata hai. `http://192.168.x.x` par app chalegi, par install ka option nahi milega (service worker secure context me hi chalta hai)

### Attendance
- Users attendance overview — Present / Absent / Leave / **Late** counts, per user
- User's attendance page — Aaj ke **IN / OUT / Hours** cards, bade Mark buttons, poora log with Edit (Admin)
- Date & time **auto locked** (system time) — koi back-date entry user khud nahi kar sakta
- **IN colour rule:** 12:00 AM – **10:00 AM** tak IN = 🟢 Green · 10:00 AM ke baad IN = 🔴 Red (**Late**)
- **OUT colour rule:** **6:30 PM – 11:59 PM** OUT = 🟢 Green · 6:30 PM se pehle OUT = 🔴 Red (**Early**)
- **OUT sirf IN ke baad** — bina IN ke OUT ka button hi nahi khulta; direct POST par bhi block + message
- **Ek date me ek hi entry** — same din dobara IN/OUT karne par purana time overwrite nahi hota (DB me `UNIQUE (user_id, att_date)`)
- **Admin Edit** — table me har row par **Edit** button: date, IN, OUT, status (Present / Absent / Leave / Half Day), note. Manual back-date entry bhi. Har edit **Edit History** me (sirf Admin ko dikhta hai)
- **Timing & Permission (Admin)** — kisi user ke liye timing kam/zyada:
  - **Permanent** — us user ka apna IN/OUT cutoff, optional "valid till" date + reason
  - **Date-wise** — ek date ya date-range ke liye alag timing (late arrival, night shift, doctor appointment)
  - **Self-mark override** — Default / Haan / Nahi (per user)
  - Global default Settings → **Attendance Rules** se, per-user exceptions yahan se
- **Admin controls (Settings → Attendance Rules):** IN cutoff, OUT cutoff, **Users khud attendance mark kar sakte hain ON/OFF** (OFF = sirf Admin), **Auto Leave ON/OFF**
- **Per-user self-mark override** — kisi ek user ko global rule se alag permission: "Haan, khud mark kar sakta hai" / "Nahi, sirf Admin" / Default
- **Auto Leave:** jis din IN/OUT dono mark nahi hue, 8:00 PM ke baad us din Leave auto mark ho jata hai (band kiya ja sakta hai)
- 📘 **Poori Hindi guide:** [`docs/GUIDE-ATTENDANCE-HINDI.md`](docs/GUIDE-ATTENDANCE-HINDI.md)

### Collections
- Filters (From date – To date) + Apply
- Today / Yesterday / Week / Month / Last 6 Month / Year / Total
- Add Collection — Date, Company, Client, Mobile, Plan, Amount, Collection By
- User's Collection List — har user ka total + us user ki collection entries
- CSV export

### Calendar
- Month calendar (Sun–Sat), today highlight, event add/delete, colors
- Kisi bhi date par note/event add → Dashboard par automatic dikhta hai

### Chats
- Team members ki list (online/offline, unread count, last message)
- Real-time polling (6 sec), day separators, Enter = send
- Floating chat drawer har page par

### Settings (Admin only) — 10 tabs
- **Overview** — DB, OTP, network lock, attendance rule + data counts + quick actions (ek nazar me sehat)
- **General** — App name, Demo mode
- **Access & Roles** — **25 permissions ka matrix** (Editor + User alag-alag) + per-user access (Allow/Deny/Default)
- **Attendance** — IN/OUT timing, self-mark, auto-leave + sync button
- **Client Statuses** — status add/delete + final (locked) status
- **Email & OTP** — SMTP + test email
- **Public Form** — link, naam, text, assignee
- **Privacy & Network** — link privacy (URL hide) + Single Network Lock (office Wi-Fi/LAN)
- **Install as App** — Windows / Android / iPhone steps
- **Database** — connection info, counts, DB Doctor / Wizard / Reset shortcuts
- Sab **server-side** enforce hota hai — URL se bhi bypass nahi ho sakta

### Login / Security
1. **Database** — proper tables + relations + indexes (MySQL)
2. **OTP login** — email OTP ke bina login nahi
3. **Logout** — session completely destroy; back button se protected page nahi khulta (`no-store` headers)
4. **Role based** — User kisi bhi tarah data edit nahi kar sakta; sirf naye client / collections / remarks / attendance add kar sakta hai
5. **Network lock** — ek hi Wi-Fi par chalega, dusre network par "Unknown Error"

Extra security: CSRF token on every form, hashed passwords (`password_hash`), OTP hashed + expiry + attempt limit, login rate-limit (6 attempts / 15 min), prepared statements (SQL injection safe), XSS escaping, session fixation protection.

---

## 3. Requirements

| Cheez | Version |
|---|---|
| PHP | 8.0+ (XAMPP 8.x me built-in) |
| MySQL / MariaDB | 5.7+ / 10.3+ |
| PHP extensions | `pdo_mysql`, `mbstring`, `openssl` (XAMPP me pehle se hote hain) |
| Browser | Chrome / Edge / Firefox / Safari |

> `pdo_sqlite` optional hai — agar MySQL na mile to system automatically SQLite file par chal jata hai (preview/testing ke liye). Live site par MySQL hi use karein.

---

## 4. XAMPP (localhost) par install — 5 steps

1. **XAMPP** install karein → Control Panel me **Apache** + **MySQL** dono **Start** karein.
2. Is folder (`rp-crm`) ko yahan copy karein: **`C:\xampp\htdocs\rp-crm`**
3. Browser me kholein: **`http://localhost/rp-crm/setup.php`**
   - Automatic tables create ho jayengi + demo data seed ho jayega.
   - (Manually karna ho to `phpMyAdmin` → **Import** → `database/rp_crm_demo.sql` → Go)
4. `http://localhost/rp-crm/` kholein → **admin / Admin@123** se login → OTP screen par demo code dikhega (demo mode ON hai).
5. Database details change karni ho to **`config.php`** me:
   ```php
   'host'     => 'localhost',
   'database' => 'rp_crm',
   'username' => 'root',
   'password' => '',       // XAMPP default blank
   ```

**Test OTP email (optional):** Settings → SMTP section → Gmail App Password ya Hostinger mailbox details daalein → **Send Test Email** → SMTP enable karke demo mode OFF.

---

## 5. Hostinger par live — step by step

### A. Files upload
1. hPanel → **Websites → Manage → File Manager** kholein (`public_html`).
2. Is project ki saari files `public_html` me upload karein (`rp-crm` folder ke andar ki files, folder khud nahi).
   - Ya ZIP upload karke **Extract** kar dein.
3. `storage/` folder ki permission **755** (agar error aaye to **775**) set karein.

### B. Database banayein
1. hPanel → **Databases → MySQL Databases** → naya database + user banayein (password note kar lein).
2. `config.php` me ye details daalein:
   ```php
   'host'     => 'localhost',
   'database' => 'u123456789_rpcrm',
   'username' => 'u123456789_rpcrm',
   'password' => 'AapKaStrongPassword',
   'auto_fallback_sqlite' => false,
   ```
3. **Sabse aasan (recommended):** app me **Admin login** karke **Settings → Setup / Reset DB** se `db-setup.php` kholein (bina login: `?key=rpcheck123`) *(key ek baar lagti hai, phir URL se hat jati hai — ya seedha `db-setup.php` kholkar form me key daalein)* →
   DB user/password daalein → list me se **sahi database chunein** (har DB ke saamne users/clients ki ginti
   dikhti hai) → **config.php save karein**. Bas, manual edit ki zarurat nahi.
4. **Sabse pehle verify karein:** `https://aapkidomain.com/check-db.php?key=rpcheck123` kholein —
   **CONNECTED** aur users list me aapka admin dikhna chahiye. Agar `FAILED` / `Unknown database` aaye to
   DB naam ya password galat hai (Hostinger par naam **`u123456789_` prefix** ke saath aata hai).
   Poori step-by-step guide: [`docs/GUIDE-HOSTINGER-DB-STEP-BY-STEP-HINDI.md`](docs/GUIDE-HOSTINGER-DB-STEP-BY-STEP-HINDI.md)
   (purana troubleshooting: [`docs/GUIDE-LOGIN-DB-FIX-HINDI.md`](docs/GUIDE-LOGIN-DB-FIX-HINDI.md))
5. **Do me se ek** tarika:
   - **Easy:** `https://aapkidomain.com/setup.php` kholein → **Install / Repair Tables** (demo checkbox OFF karein agar khaali CRM chahiye) — ya
   - **phpMyAdmin:** hPanel → Databases → phpMyAdmin → apna DB select → **Import** → `database/rp_crm_empty.sql` (khaali CRM) **ya** `rp_crm_demo.sql` (demo data ke saath) → Go.

### C. Live settings (zaroori)
1. `https://aapkidomain.com/` → `admin` / `Admin@123` se login karein → **turant password badlein** (Users → profile → Edit → New Password).
2. **Settings → SMTP** bharein (Hostinger: `smtp.hostinger.com`, port `465`, SSL) → **Send Test Email** → safal hone par **Demo mode OFF**.
3. **Settings → Single Network Lock** ON karein (office IP prefixes). Apna current IP auto add ho jata hai.
4. `setup.php` live par reset ke liye admin login maangta hai — fir bhi live jaane ke baad `setup.php` ka naam badal dena ya delete karna best practice hai.
5. **`setup.php`, `check-db.php`, `reset-password.php`** — teeno tools live jaane ke baad **delete** kar dein (ye sensitive info dikhate hain).

### D. SSL
hPanel → **SSL** → free SSL install karein. Uske baad `.htaccess` me HTTPS force wala block uncomment kar dein.

---

## 6. Folder structure

```
rp-crm/
├── index.php              ← router (index.php?page=...)
├── login.php              ← ID + Password + OTP login
├── intake.php             ← PUBLIC client form (login nahi chahiye)
├── logout.php             ← session destroy
├── setup.php              ← installer (XAMPP + Hostinger)
├── db-setup.php           ← DB Setup Wizard (key: rpcheck123) — DB test + select + config auto-save
├── check-db.php           ← DB diagnostic tool (key: rpcheck123) — baad me delete
├── reset-password.php     ← password reset tool (key: rpcheck123) — baad me delete
├── api.php                ← chat polling / send / notifications
├── manifest.php           ← PWA manifest (installable app ka naam/icon/window mode)
├── sw.js                   ← service worker (app-shell cache + offline)
├── offline.php             ← internet band hone par dikhne wala page
├── config.php             ← DATABASE + SMTP + network config (yahi edit karna hai)
├── .htaccess              ← security + caching
├── tools/                 ← Windows desktop-app shortcut maker (Create-Desktop-App.bat)
├── assets/templates/      ← Bulk import ke ready-made templates (.xlsx + .csv)
├── includes/
│   ├── init.php           ← bootstrap, CSRF, session
│   ├── excel.php          ← XLSX (ZipArchive+SimpleXML) + CSV reader, date/time/mobile parsing
│   ├── functions.php      ← helpers, icons, formatting
│   ├── db.php             ← MySQL connect + SQLite fallback + auto-install
│   ├── schema.php         ← tables + indexes (MySQL/SQLite)
│   ├── seed.php           ← default statuses, admin, demo data
│   ├── auth.php           ← OTP, sessions, network lock
│   ├── mailer.php         ← SMTP mailer (composer-free)
│   └── locations.php      ← States + Cities
├── pages/                 ← dashboard, users, clients, client, attendance,
│                            collections, calendar, chats, settings
├── partials/              ← header (sidebar/topbar), footer (chat drawer), pwa-head.php
├── assets/
│   ├── css/app.css        ← poora design system (light + dark)
│   ├── js/app.js          ← modals, dropdowns, chat, filters
│   ├── img/favicon.svg
│   ├── img/brand.svg       ← app logo (light/dark dono me same)
│   └── img/icons/          ← app icons (192/512, maskable, apple-touch)
├── database/
│   ├── rp_crm_demo.sql    ← structure + demo data (phpMyAdmin import)
│   └── rp_crm_empty.sql   ← structure + admin only
└── storage/               ← logs + optional sqlite db (web se blocked)
```

---

## 7. Roles, Access Control & Data Isolation — kaun kya kar sakta hai

> **v1.9.0 se poora control aapke haath me hai:** `Settings → Access & Roles` me **25 permissions** ka
> matrix hai (Editor aur User ke liye alag-alag switch). Aur `Users → Access` se **kisi ek user** ko
> extra ya kam access de sakte hain. **Admin ke paas hamesha sab kuch rehta hai.**
> Poori guide: [`docs/GUIDE-ACCESS-CONTROL-HINDI.md`](docs/GUIDE-ACCESS-CONTROL-HINDI.md)

> **v2.3 ke naye features** (6 roles + Teams, 🔒 global mobile lock, follow-up hide/top, Tasks, Announcements, Directory, Activity feed): [`docs/CHANGELOG-v2.3.0.md`](docs/CHANGELOG-v2.3.0.md) · poori Hindi guide: [`docs/GUIDE-NEW-FEATURES-v2-HINDI.md`](docs/GUIDE-NEW-FEATURES-v2-HINDI.md)
>
> (v2.2: fixed Daily Report form, Attendance Absent/Leave rules, Calendar per-user rules, Recycle Bin — [`docs/CHANGELOG-v2.2.0.md`](docs/CHANGELOG-v2.2.0.md))

**Default behaviour** (jo bina kuch badle chalta hai): koi bhi non-admin user kisi doosre user ka data **nahi** dekh sakta — na clients, na collections, na attendance, na profile. Ye sirf buttons hide nahi, **server-side** (URL + POST level) enforce hota hai.

| Access | Admin | Editor | User |
|---|---|---|---|
| Dashboard (apna data) | ✅ team-wide | ✅ limited | ✅ sirf apna |
| Team-wide clients list / edit | ✅ | ⚙️ Settings se ON/OFF (default ON) | ❌ sirf apne |
| Doosre user ka **collection data** | ✅ | ❌ | ❌ |
| Doosre user ki **attendance** | ✅ | ❌ | ❌ |
| Doosre user ka **profile** | ✅ | ❌ | ❌ |
| **Top performers / team ranking** | ✅ | ❌ | ❌ |
| **Users attendance overview** (team table) | ✅ | ❌ | ❌ |
| User's Collection List (team totals) | ✅ | ❌ | ❌ |
| Online/offline + last seen | ✅ | ❌ | ❌ |
| Client add | ✅ (kisi ke naam) | ✅ (kisi ke naam) | ✅ (sirf apne naam) |
| Client edit / delete | ✅ / ✅ | ✅ / ❌ | ❌ |
| Status / Remark add | ✅ | ✅ | ✅ (sirf apne clients) |
| **Status / Remark edit** | ✅ | ✅ | ❌ |
| **Edit History (audit trail)** | ✅ | ❌ | ❌ |
| Attendance mark | ✅ (sabki) | ✅ (sirf apni) | ✅ (sirf apni) |
| Attendance **edit / manual entry** | ✅ | ❌ | ❌ |
| Attendance **timing / permission** | ✅ | ❌ | ❌ |
| Collection add | ✅ (kisi ke naam) | ✅ (sirf apne naam) | ✅ (sirf apne naam) |
| Collection delete | ✅ | ❌ | ❌ |
| Calendar events | ✅ | ✅ | ✅ |
| Chats | ✅ | ✅ | ✅ |
| Users page / Settings | ✅ / ✅ | ❌ / ❌ | ❌ / ❌ |

**Status rules:** `Settings → Status Rules` me final (locked) status chunein — default **Completed**. Ek baar final status lagne ke baad us entry ka status badla nahi ja sakta; baaki sab status editable hain. Poori detail: [`docs/GUIDE-STATUS-HISTORY-HINDI.md`](docs/GUIDE-STATUS-HISTORY-HINDI.md)

**Access control kaise badlein:** `Settings → Access & Roles` → **Sabhi clients dekhein** (Editor/User) switch off
karne par wo sirf apne assigned clients dekhenge. Isi tarah har permission (client edit, delete, import, export,
collections, attendance, users, chat, history, settings) alag-alag ON/OFF ho sakti hai.
Kisi **ek** user ke liye alag rule chahiye to `Users` → uske naam ke saamne **shield icon** → `Allow / Deny / Default`.

**Kya-kya hide/block hota hai (non-admin ke liye):**
- Dashboard: "Top Performers", "Team Presence", team collection totals — nahi dikhte
- Clients page: "Assigned User" column + All-users filter — nahi dikhte
- Collections: doosre users ki list/totals nahi, "Collected By" dropdown nahi (khud ke naam par save hota hai)
- Attendance: sirf apni history; `/index.php?page=attendance&user=2` jaise URL par **403 Access Restricted**
- Users: sirf apna profile; doosre ka profile URL par **403**
- Calendar/Chats: doosre users ke naam/online status nahi (Admin ko dikhta hai)
- Direct URL ya dugne POST requests se bhi data nahi nikal sakta — sab endpoints par role check hai

> Agar URL me `?user=2` ya `?id=5` badal kar try karein to **"Access Restricted (403)"** page aayega aur activity log me entry ho jayegi.

## 8. Network lock (PDF point #5)

`Settings → Single Network Lock` ON karein aur allowed prefixes daalein, e.g.:

```
192.168.1., 10.0.0., 127.
```

- Us network ke andar → CRM normal chalega
- Kisi dusre network / mobile data se kholne par → **"Unknown Error" (403)** page, code `ERR_NETWORK_NOT_ALLOWED`
- Hostinger live site par: office ka public IP prefix daalein (e.g. `103.21.58.`)

📘 **Poori Hindi guide (set/change/recovery/troubleshooting):** [`docs/GUIDE-NETWORK-LOCK-HINDI.md`](docs/GUIDE-NETWORK-LOCK-HINDI.md)

---

## 9. Troubleshooting

| Problem | Solution |
|---|---|
| "Database se connection nahi ho paya" | XAMPP me MySQL start karein; `config.php` me user/pass check karein; `setup.php` kholein |
| OTP email nahi aa rahi | Settings → SMTP bharein → **Send Test Email**; ya demo mode ON rakhein (code screen par) |
| OTP "expired" | 10 min ke andar daalein; **Resend OTP** dabayein |
| Login ke baad wapas login page | Cookies block ho rahi hain — browser me cookies allow karein |
| Link me `page=` / `id=` dikh raha hai | Settings → **Link Privacy** check karein (ON hona chahiye). OFF karne par purane khule links wapas aa jate hain |
| "Ye link valid nahi hai" aa raha hai | Link purana/expire ho gaya. Login hone par app khud dashboard khol deta hai (warning ke saath); login nahi hai to ye page aata hai. Page dashboard se dobara kholein |
| Attendance colours nahi dikh rahe | System time/timezone check karein (`config.php` me `Asia/Kolkata`). Rule: IN 10:00 AM tak green, OUT 6:30 PM ke baad green — Settings → Attendance Rules me badal sakte hain |
| "Pehle IN mark karein" aata hai | Ye sahi hai — OUT sirf IN ke baad lagta hai |
| User ko apni attendance ka button nahi dikh raha | Settings → Attendance Rules me "Users khud apni attendance mark kar sakte hain" ON karein |
| Kisi ek user ka time alag karna hai | Us user ke Attendance page → **Timing & Permission** → permanent ya date-wise permission |
| "Unknown Error" sab pages par | Network lock ON hai aur aapka IP allow-list me nahi — office network se kholein ya admin se prefix add karwayein |
| Live site par 500 error | PHP 8.0+ hona chahiye; `.htaccess` me `Options -Indexes` Hostinger par supported hai |
| Demo data hatana hai | `setup.php` → **Reset Database** (Admin login ke baad) → demo checkbox OFF |
| **Live par layout/CSS thoda toota dikh raha hai** (XAMPP par theek tha) | Purana cache. v1.9.1 me automatic fix hai — phir bhi ek baar: browser me **Ctrl + Shift + R**, aur hPanel → **Performance/Cache → Clear cache**. Detail: `docs/GUIDE-HOSTINGER-DB-STEP-BY-STEP-HINDI.md` (Section 11) |
| **Purane credentials se login nahi ho raha** | Admin login ke baad `/db-setup.php` kholein (bina login: key `rpcheck123`) — DB details test karke sahi database chun lein (har DB me users/clients ki ginti dikhati hai) aur `config.php` auto-save ho jayega. Detail: `/check-db.php` + guide **`docs/GUIDE-HOSTINGER-DB-STEP-BY-STEP-HINDI.md`** |
| Login page / admin panel par peela **"Database setup note"** banner | App ka MySQL connection fail hai, isliye temporary SQLite par chal raha hai. `config.php` me db name / user / password sahi karein (Hostinger par naam `u12345678_rpcrm` jaisa hota hai) |
| `Unknown database` error | `config.php` me database name galat — hPanel → Databases se poora naam copy karein |
| `could not find driver` | Hostinger par `pdo_mysql` extension off hai — support se on karwayein ya PHP version badlein |
| Password bhool gaye / match nahi kar raha | `/reset-password.php?key=rpcheck123` se reset karein (kaam ke baad file delete) |
| Public form par "Form abhi band hai" | Settings → Public Client Form → **Form chalu rakhein** ON karein |
| Public form se client CRM me nahi aaya | Settings me "Naya client kis user ko assign ho" check karein; agar wahi mobile pehle se hai to naya client nahi banta (purane me note jata hai) |
| Bulk import me "XLSX padhne ki suvidha nahi hai" | Server par PHP `zip` extension off hai — Hostinger support se on karwayein, ya file ko **CSV UTF-8** me save karke upload karein |
| Bulk import me "columns missing" error | Header row ke naam template wale rakhein (Client Name, Company, Mobile, City, Plan). Order kuch bhi ho sakta hai |
| **Install app** ka button nahi dikh raha | Install sirf **HTTPS** ya **localhost** par milta hai. `http://192.168.1.5/rp-crm` par service worker block hota hai — Hostinger SSL ke baad live URL se install karein, ya localhost par test karein. Chrome me ek baar site reload karke 10–20 second wait karein |
| Install ke baad app purana design dikha rahi hai | App window band karke dobara kholein (service worker naya version le lega). Ya `sw.js` ka version badal dein (`rp-crm-v1` → `v2`) |
| App window me login dobara maang raha hai | Normal hai jab cookie clear ho. App wahi browser profile use karti hai, isliye pehli baar login ke baad session bani rehti hai |
| Installed app hatani hai | Windows: Settings → Apps → RP CRM → Uninstall (ya app ke ⋮ menu → Uninstall). Phone: icon long-press → Uninstall |
| Login page par **do peele banner** (fresh DB + DB connect nahi hua) | Matlab app SQLite fallback par hai — `/db-setup.php?key=rpcheck123` se MySQL details save karein |

---

## 10. Live jaane se pehle checklist

- [ ] `admin` ka password badla
- [ ] SMTP configure + test email pass
- [ ] **Demo mode OFF**
- [ ] **Network lock ON** (office IP)
- [ ] SSL (HTTPS) active
- [ ] `setup.php` delete/rename
- [ ] `storage/` writable (755/775), `config.php` me strong DB password
- [ ] Chrome + mobile par quick test

---

**Version:** 2.3.0 · **Tech:** PHP 8 + MySQL (PDO) + vanilla JS/CSS (koi CDN dependency nahi — internet ke bina bhi design sahi chalta hai)

---

## 11. Changelog

### v2.3.0 — Roles, Teams, Mobile Lock, Follow-ups

- **6 roles:** Admin · Manager · Technical · HR (sab Admin jaisa) · Team Leader (sirf team) · Team Member (sirf apna). Editor → Manager, User → Team Member automatic.
- **Teams page:** team banao, leader set karo, member add/remove. TL ko sirf apni team (read-only).
- **🔒 Global mobile lock:** ek number poore CRM me ek hi baar. Add form par live warning ("Ye number Vikram Singh ke paas hai"), server-side hard block, import/intake bhi covered, search me owner ka naam, delete par release, restore par re-lock.
- **Follow-up date/time:** future follow-up wala client list se hide, time aane par sabse upar. Admin ko sab dikhta hai. Dashboard "Aaj ke follow-up" card.
- **Tasks, Announcements, Directory, Activity feed** — naye modules, dashboard widgets ke saath.
- **Settings → Roles & Teams:** har naya rule switch ke saath (role powers, mobile lock, follow-up rules, modules, HR/Tech/Manager powers).
- Team scope collections/attendance/reports me bhi; `is_admin()` role-aware (Manager/Tech/HR ko poora Manage menu).
- Fix: Recycle Bin restore (`IN ()` SQL + registry re-lock), users page `$allLeaders` empty dropdown, probation reminder checkbox.
- **Docs:** [`docs/CHANGELOG-v2.3.0.md`](docs/CHANGELOG-v2.3.0.md) · Hindi guide [`docs/GUIDE-NEW-FEATURES-v2-HINDI.md`](docs/GUIDE-NEW-FEATURES-v2-HINDI.md) (v2.3 section).

### v2.2.0 — Phase 19 (Reports format, Absent rule, Calendar rules, Recycle Bin)

- **Daily Report form** bilkul fixed: Total Calls / Incoming / Outgoing / Talk time (HH:MM:SS) / Prospect / Completed / Note. Extra fields hataye. CSV export + report sheet.
- **Attendance**: IN/OUT dono khaali = **Absent** (pehle Leave lagta tha). Leave ab **sirf Admin**, **vajah zaroori**, **timing nahi**. Admin kisi din ko Absent kar de to timing hat jati hai. Cut-off (default 19:00) ke baad auto-mark.
- **Calendar**: har user apna event bana sakta hai; doosre ka edit/delete nahi (server-side); visibility Khud ko / Selected / Full staff; **Admin sab dekhta + edit karta hai**.
- **Recycle Bin**: naya **Settings → Recycle Bin** (sirf Admin) — client (cascade remarks + collections), collection, event, attendance, daily report, status report, user, chat group. Restore / permanent delete / empty bin / retention days.
- Naye settings: `rp_report_form_enabled`, `rp_absent_*`, `rp_only_admin_leave`, `rp_leave_edit_days`, `rp_rb_*`, `rp_cal_*`.
- Fix: `set_setting()` ke baad same request me purani value (static cache bug).
- Fix: reports me dead "collection summary" checkbox hata diya.
- Version 2.2.0 · service-worker cache `rp-crm-v8`.


### v1.9.1 — Live par CSS purana dikhne wala bug (cache) fix

- 🐞 **Asli wajah:** update ke baad HTML naya aata tha par **CSS/JS purana cache se** — isliye naya Settings
  layout "thoda toota hua" dikhta tha (XAMPP par test me nahi dikhta kyunki wahan cache saaf hota hai).
  Do galtiyan thi: (1) `?v=` **config.php ke version** se banta tha — update me log purani config.php rakhte hain,
  to `?v=` wahi reh jata tha; (2) service worker `ignoreSearch: true` se **bare URL** wali purani CSS match kar leta tha.
- ✅ **`?v=` ab file ke content hash se** banta hai (`asset_tag()`) — file badli to URL turant badla.
  Config.php purani ho ya na ho, koi farak nahi.
- ✅ Service worker: exact-URL cache, css/js precache hataya, purani caches activate par delete, aur
  **purana build detect hote hi auto-purge** (`pwa-head.php`) — user ko Ctrl+F5 dabane ki zarurat nahi.
- ✅ `.htaccess`: CSS/JS par `Cache-Control: no-cache, must-revalidate` — hosting/CDN bhi har baar revalidate karega.
- ✅ Settings → General → App info me **CSS / JS build tag** dikhta hai (support ke liye: dono side same hona chahiye).

### v1.9.0 — Naya Settings layout + poora Access Control

- 🎨 **Settings pura naya layout** — pehle 10 bade cards ek hi scroll me (confusing). Ab **left sidebar + 10 tabs**
  (Overview, General, Access & Roles, Attendance, Client Statuses, Email & OTP, Public Form, Privacy & Network,
  Install as App, Database). Save karne par wahi tab khulta hai, URL me `#tab` rehta hai — page reload par bhi wahi section.
- 🆕 **Settings → Overview** — ek nazar me DB / OTP / Network lock / attendance rule + data counts + quick actions.
- 🔐 **Access Control (naya)** — **25 permissions**, 6 groups me: Clients, Collections, Attendance, Team & Chats,
  Reports & History, System. **Editor** aur **User** ke liye alag-alag switch. Default par reset ka button bhi.
- 🔐 **Per-user access** — `Users → shield` par kisi ek user ko `Allow / Deny / Default` (role ke rule ko override).
  Users list me custom access ka badge bhi dikhta hai. Admin ka access kabhi kam nahi ho sakta.
- 🧱 **Permissions ab sach me server-side lagti hain** — buttons chhupne ke saath POST/URL level par bhi block:
  client add/edit/delete, bulk import, export, collections (add/edit/delete/others), attendance (view-all/edit/permission),
  chat, users, history, settings. Naye `includes/perms.php`, `user_perms` table (auto-migrate, purane DB par bhi).
- 🧹 **Cleanup** — dead `editor_team_finance()` hataya, duplicate status/DB/attendance-sync cards merge kiye,
  `Settings → Role Permissions` ka purana checkbox naye matrix me migrate ho gaya.

### v1.8.1 — Live hosting par DB setup ab 2 field ka kaam

- ✅ **Setup Wizard khud hosting prefix pehchan leta hai** (jaise `uXXXXXXX`) — path se detect hota hai.
  Username pehle se `uXXXXXXX_rp...` (aapka asli hPanel username) bhara aata hai; sirf `rpcrm` likhne par bhi prefix apne aap lag jata hai.
- ✅ Wizard ke Step 1 par **exact hPanel raasta** likha hai (Websites → Manage → Management → Databases →
  “Create a New MySQL Database And Database User”).
- ✅ Sirf ek database ho to Step 2 me wo **apne aap select** ho jata hai.
- ✅ Error page ab `root` + khaali password wali XAMPP-default condition pehchan kar seedha bolta hai
  *"config.php abhi XAMPP ke default par hai"* (pehle "username galat hai" aata tha).
- 🧹 **Cleanup:** 9 guides root se `docs/` me shift, demo seed SQL (`rp_crm_demo.sql`) hata di — deploy folder saaf.
- ℹ️ Naya optional `config.local.php` (sirf local testing; server par upload na karein — zip me nahi hota).

### v1.8.0 — "DB connect nahi ho raha" ka asli fix + full audit

- 🔴 **Root cause hata diya:** pehle MySQL fail hone par app **chup-chaap SQLite (demo file)** par chal padti thi —
  isliye purana data gayab lagta tha aur login fail hota tha. Ab **koi fallback nahi**: saaf **Database Error page**
  (exact MySQL code + wajah + fix buttons). Purane data par demo data **kabhi** nahi bharta.
- ✅ **Auto-create sirf local XAMPP par** (localhost + root). Hostinger par galat naam se naya khaali DB nahi banta —
  seedha error `1049` + "hPanel se banayein".
- ✅ **DB Doctor + Setup Wizard** ab **Admin login ke saath bina key** khulte hain (error page / Settings ke buttons
  kaam karte hain). Bina login key hi maangi jati hai. Key page par key print hona band.
- ✅ **`reset-password.php` me CSRF token** (pehle nahi tha) — bina token POST par "Form expire ho gaya".
- ✅ **PHP 8 se purana server?** Guard page: "PHP 8.0+ chahiye" + hPanel → PHP Configuration link.
- ✅ **`.htaccess`** ab `.ps1 .bat .cmd .sh .yml .yaml .dist .lock` bhi block karta hai.
- ✅ **Naya (khaali) database banner** ab sach bolta hai — demo bhara to "demo data", nahi bhara to "sirf admin account".
- ✅ **Charset/strict-mode/role isolation** dobara test: 11 pages × 3 roles = 200, 0 warnings; User/Editor ko dusre ka data 403.
- 📘 **Naya guide:** [`docs/GUIDE-HOSTINGER-DB-STEP-BY-STEP-HINDI.md`](docs/GUIDE-HOSTINGER-DB-STEP-BY-STEP-HINDI.md)
  (hPanel me DB banana → user assign → config → 8 error codes ki table → migrate → security checklist)

### v1.7.2 — Public form par company ka naam "RP INFOTECH"

- ✅ Public form ke **top par sirf "RP INFOTECH"** — pehle "RP Master CRM" + "Client details form" subtitle tha, dono hata diye
- ✅ Naam badalna ho to **Settings → Public Client Form → "Form ke upar company ka naam"** (default `RP INFOTECH`)
- ✅ Browser tab title aur page footer bhi RP INFOTECH dikhate hain
- ℹ️ Poori app (sidebar, login, installed app ka naam) badalna ho to **Settings → General → App name** me `RP INFOTECH` kar dein

### v1.7.1 — Public form ka upar wala hissa simple

- ✅ Public client form (`intake.php`) ke top par ab **sirf ek line**: *"Kripya yaha apni details add kare, hum jald hi aapko contact karege!"* — bada heading + lamba intro hata diya
- ✅ Text **Settings → Public Client Form** se badal sakte hain ("Form ke upar ka message"), khaali chhodne par yahi default line aati hai
- ✅ Page title (`<title>`) bhi chhota: "Apni details"
- ✅ Light + dark dono me same, mobile par bhi ek line me fit

### v1.7.0 — Installable app (Windows / Mac / phone) + theme logo fix

- ✅ **PWA install** — `manifest.php` + `sw.js` + `offline.php`. Chrome/Edge → "Install app" → CRM apni window me (WhatsApp Desktop jaisa). Android/iOS par home-screen app
- ✅ **Topbar install button** (jab browser prompt de) + **Settings → Install as App** card with per-platform steps
- ✅ **App-mode polish** — `@media (display-mode: standalone)` safe-area insets, `window-controls-overlay` drag region, install button app window me hidden, overscroll band
- ✅ **Theme logo fix** — logo ab `assets/img/brand.svg` image hai; light aur dark me bilkul same dikhta hai (pehle text + CSS gradient theme ke saath shade badal deta tha)
- ✅ **Theme toggle icon fix** — reload ke baad dark mode me bhi sahi (sun) icon; pehle hamesha moon dikhta tha. `theme-color` meta bhi theme ke saath update hota hai
- ✅ **Login + public form** par theme toggle button, aur `intake.php` ka **poora dark mode** (pehle hardcoded light gradients the)
- ✅ Service worker **sirf app-shell cache** karta hai — authenticated HTML/CSV/XLSX kabhi cache nahi (data leak nahi)
- ✅ `.htaccess` — manifest mime, `sw.js` no-cache + `Service-Worker-Allowed`, offline page headers
- ✅ **Windows shortcut maker** (`tools/`) — `.bat` double click → desktop + Start Menu par app icon, Chrome/Edge app-mode (`--app=`) me khulti hai, apna alag profile/session. PWA se **alag** tarika — **HTTP/LAN IP par bhi kaam karta hai**
- ✅ Guide: **`docs/GUIDE-INSTALL-APP-HINDI.md`** (Windows / Android / iPhone steps + shortcut maker)

### v1.6.0 — Link Privacy (URL hide + security headers)
- ✅ **Opaque URLs** — har page ka link random token (`index.php?r=K7mQ2xP9aB`), page ka naam / id / search term URL me nahi
- ✅ **Auto redirect** — purane `?page=...` links aur GET filters naye token par redirect ho jate hain (kuch tootta nahi)
- ✅ **Invalid/expired token** ke liye alag "Ye link valid nahi hai" page (404)
- ✅ **Settings → Link Privacy** — ON/OFF + purane links expire karne ka button
- ✅ **Security headers** — Referrer-Policy same-origin, X-Robots-Tag noindex, Cache-Control no-store, X-Powered-By hide, asset `?v=` masked
- ✅ **HTML source me bhi mask** — `data-page` / `data-user-id` hashed
- ✅ **Setup tools ki key URL se hata di** — cookie ya form se, address bar/history me key nahi
- ✅ `.htaccess` — internal folders (`includes/`, `partials/`, `storage/`) direct block, `ServerSignature Off`

### v1.5.0 — Attendance rules, Admin edit & per-user permission
- ✅ **IN rule:** 12:00 AM – 10:00 AM = green · 10:00 AM ke baad = red (Late)
- ✅ **OUT rule:** 6:30 PM – 11:59 PM = green · pehle = red (Early)
- ✅ **OUT sirf IN ke baad** — button tab hi khulta hai jab IN laga ho; direct POST bhi blocked
- ✅ **Ek date me ek hi attendance entry** (DB-level unique) — duplicate IN/OUT ab possible nahi
- ✅ **Admin Edit** har row par — IN/OUT/status/note change, manual back-date entry; sab **Edit History** me record
- ✅ **Timing & Permission** — per-user permanent cutoff (valid-till + reason) aur **date-wise special permission**
- ✅ **Settings → Attendance Rules** — global IN/OUT cutoff, self-mark ON/OFF, auto-leave ON/OFF
- ✅ Aaj ki attendance ke 3 cards (IN / OUT / Hours), "IN pending / OUT pending / Complete" state, Late/Early badges
- ✅ Dashboard par "Aaj IN pending" / "OUT pending" hint
- ✅ Auto migration — purane database me naye columns + `attendance_permissions` table automatically ban jate hain (koi data loss nahi)

### v1.4.0 — Sirf Name + Mobile zaroori + Public client form
- ✅ **Add/Edit Client form**: sirf **Client Name + Mobile** mandatory — Company, Email, State, City, Plan sab optional (server + HTML dono jagah)
- ✅ **State/City optional**: dono khaali = client "Details pending" ke saath save; City diya aur State khaali = State auto-detect; galat city par hi error
- ✅ **Excel import**: sirf 2 columns (Client Name, Mobile) wali file bhi chalegi — Company/City/Plan missing ho to koi error nahi
- ✅ **Naya public form `intake.php`** — client khud details bhejta hai → CRM me New client (assigned user, remark, edit-log ke saath)
  - Settings → **Public Client Form** card: ON/OFF, assignee, heading/message, public link copy, 30-din ka count
  - Network lock se exempt (client kisi bhi network se bhar sake), honeypot + time-trap + 10/hour IP limit
  - Duplicate mobile = naya client nahi, purane client me note
- ✅ Client profile/table me khaali fields ke liye clean fallback (`—`, "Details pending")
- ✅ Template (xlsx + csv) update: sirf Name/Mobile required; ek sample row sirf naam+mobile wali

### v1.3.0 — Bulk Client Import (Excel / CSV)
- ✅ **Naya `?page=import`** (Bulk Import) — Admin + Editor. XLSX/CSV upload → preview → import
- ✅ **Composer-free XLSX reader** (`includes/excel.php`) — shared strings, inline strings, rich text, dates, Excel serial numbers; sirf `ZipArchive` + `SimpleXML`
- ✅ **Template files** — `assets/templates/RP-CRM-Clients-Import-Template.xlsx` (dropdowns + sample rows + Hindi instructions sheet) aur `.csv`
- ✅ **Row-level validation** — client form ke hi rules (alpha name, 10-digit mobile, State↔City match, plan, portal creds optional), + duplicate mobile/portal-ID detection (DB aur file ke andar dono)
- ✅ **Smart parsing** — `+91`/`0`/space wale mobile, 3 date formats + Excel serial, `6.45 pm`, State auto-detect from City, Assign To by userid/naam/ID
- ✅ **Confirm step transactional** — sab rows ek transaction me; galat row skip, baaki import; `ensure_edit_logs()` pehle (MySQL implicit-commit bug se bacha)
- ✅ **Import report (.csv)** + done screen par error/duplicate rows ki list
- ✅ Clients page par **Bulk Import** button, sidebar nav item, Edit History me import source entry

### v1.2.2 — Database Setup Wizard
- ✅ **Naya `db-setup.php`** (key protected) — 3 step ka wizard:
  1. host / DB user / password test
  2. aapki **saari databases list** + har DB me **users & clients ki ginti** (purana data turant pehchanein)
  3. chune hue DB ke **users ki list** confirm karke **`config.php` auto-save** (backup `storage/config-backup-*.txt` me)
- ✅ Wizard me options: **SQLite fallback band karein** (silent fallback khatam) + **temporary `crm.sqlite` delete** (demo file)
- ✅ Login page + admin banner + `check-db.php` se wizard ka direct button
- ✅ Guide `docs/GUIDE-LOGIN-DB-FIX-HINDI.md` me "Section 1.5 — Setup Wizard" add

### v1.2.1 — "Login nahi ho raha" fix + DB diagnostics
- ✅ **Naya `check-db.php`** (key protected) — 30 second me pata: kaunsa database use ho raha hai, MySQL connect hua ya nahi (exact error ke saath), us database me **kaun se users** hain, SQLite fallback file bani hai ya nahi, PHP version + PDO drivers
- ✅ **Naya `reset-password.php`** (key protected) — active database ke users list + kisi bhi User ID ka password reset (purana password bhool jaane par)
- ✅ **Silent SQLite fallback ab visible hai** — MySQL set hone par bhi connect fail ho to:
  - login page par warning note
  - admin ke har page par banner + "Database check karein" button + exact MySQL error
  - Settings → Database card me red note
- ✅ **Fresh-install notice** — agar galat DB name ki wajah se naya khaali database ban gaya, to app bata deta hai ki "naya database setup hua, purane records kisi doosre DB me ho sakte hain"
- ✅ Naya Hindi guide: **`docs/GUIDE-LOGIN-DB-FIX-HINDI.md`** (9 sections — check tool, Hostinger DB naming, config fix, password reset, data recovery, deploy checklist)
- ✅ `config.php` header me warning + Hostinger naming note

### v1.2.0 — Status edit + Final lock + Edit History
- ✅ **Status/Remark Edit** — har remark row par Edit button (Admin + Editor). Modal me status, date, time, remark — sab editable
- ✅ **Current status auto-sync** — client ka status ab uske sabse latest remark se sync hota hai (`sync_client_status()`)
- ✅ **Final status lock** — `Completed` (configurable) ek baar submit hone ke baad:
  - us remark entry ka status/remark **edit nahi** hota (server-side block + UI me "Locked" badge)
  - client ka status kisi bhi form se change nahi hota — sirf **note** add ho jata hai
  - baaki saare status (New, Cold, Warm, Hot, Prospect, Expected Closing, Closed, Active) hamesha editable
- ✅ **Edit History (Admin only)** — naya `edit_logs` table + audit trail:
  - kya cover hota hai: client details (naam, company, mobile, email, state, city, plan, assign, portal ID/password), status/remark edit, user account edit/reset, collection add/delete, client add/delete
  - har record me: field, **purana → naya** value, kis user ne, kab, IP
  - **Client profile** par mini "Edit History" card (last 8) + **Manage → Edit History** page (filters: type, edited by, date range, search; pagination)
  - Editor/User ko ye kabhi nahi dikhta (page 302, nav hidden, card hidden)
- ✅ **Settings → Status Rules** — final/locked status kaun sa hoga (default `Completed`)
- ✅ Demo data me 8 sample history entries (feature turant dikh jaye)
- ✅ SQL dumps + seed me `final_status` default row

### v1.1.1 — Bug-fix round (Client form)
- ✅ **State → City dropdown fix** — state select karne par ab city options turant load hoti hain (pehle JS me `change` listener hi missing tha). Har state ke liye 3–12 cities.
- ✅ **Server-side city fallback** — JS load na ho paye to bhi selected state ki cities PHP se render hoti hain
- ✅ **City validation** — city selected state ke andar honi chahiye (invalid combination reject)
- ✅ **Edit modal prefill** — state + city dono sahi pre-selected khulte hain; state badalne par city reset
- ✅ **Client User ID / Password ab OPTIONAL** — blank chhodne par client normal create hota hai; Client Profile par "Not set · Add portal login" dikhta hai
- ✅ **Portal pair rule** — ID aur Password dono bharein ya dono khaali chhodein (adha-adhura login nahi banta); edit me ID khaali karne par password bhi clear
- ✅ **Assign To default** — Add Client / Add Collection me apna naam pehle se selected (browser validation dead-end nahi)
- ✅ **Edit form error flow** — validation fail hone par wahi Edit modal submitted values ke saath khulta hai (pehle Add modal galat khul jata tha)
- ✅ **Editor edit scope** — `editor_all_clients` OFF hone par editor doosre user ka client `?edit=` / POST se bhi nahi khol/edit kar sakta (403) + assignment bhi khud par lock
- ✅ **Collections client picker scoped** — User/restricted Editor ko dropdown me sirf apne clients dikhte hain (pehle saare team clients dikhte the)
- ✅ **Client profile "Add Collection"** — modal ab client ki company/name/mobile/plan prefill karke khulta hai (pehle blank)
- ✅ Client profile par non-admin ko sirf apni collections dikhti hain (amount leak band)
- ✅ **Attendance duplicate guard** — ek hi din IN/OUT dobara mark karne par purana time overwrite nahi hota
- ✅ Dead attendance JS hata (unused `#attStatus` handlers), JS console clean
- ✅ SQL dumps me `editor_all_clients` default row add (MySQL import ke baad bhi setting present)
- ✅ Re-tested: SQLite + MySQL dono par 3 roles × 9 pages, 0 PHP warnings; fresh zip auto-install test pass

### v1.1.0 — Data isolation & role hardening
- ✅ **User role: 100% apna data only** — dashboard, clients, collections, attendance, profile
- ✅ Naye guards: `can_view_client()`, `can_view_all_clients()`, `scoped_user_id()`, `deny_access()` (403 page)
- ✅ Doosre user ka client / profile / attendance / collection URL kholne par **403 Access Restricted**
- ✅ Client remark author non-admin ko "team" dikhta hai (dusre users ke naam hide)
- ✅ Dashboard se "Top Performers" / "Team Presence" / team totals non-admin ke liye hataye
- ✅ Collections: Editor/User ka "Collected By" khud par lock + team list sirf Admin
- ✅ Attendance overview table + per-user attendance sirf Admin
- ✅ Chats: online / last-seen / role info sirf Admin ko
- ✅ Comments: calendar me event creator sirf Admin ko
- ✅ `Settings → Role Permissions` — Editor ka client scope Admin control karta hai
- ✅ Server-side POST bypass tests pass (attendance/collection/client-edit inject nahi hota)

### v1.0.0
- Complete CRM as per PDF spec
