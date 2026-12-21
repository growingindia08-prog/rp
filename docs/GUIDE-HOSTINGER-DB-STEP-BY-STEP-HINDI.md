# GUIDE — Hostinger par Database Connect (Step-by-Step, Hindi)

> **Kab use karein:** Site par *"Database connect nahi hua"* / *"Database Error"* page aa raha ho,
> ya naya upload kiya ho aur app purana data na dikha rahi ho.
>
> **Time:** 10–15 minute · **Difficulty:** aasan (sab kuch copy-paste)

---

## 0. Pehle ye samajh lein (1 minute)

v1.8.0 se app ka behaviour **bilkul saaf** hai:

| Situation | App kya karti hai |
|---|---|
| MySQL connect **ho gaya** | Normal chalti hai — aapka asli data dikhta hai |
| MySQL connect **nahi hua** | Ek **Database Error page** — error code + wajah + fix button. **Koi demo/fallback data nahi** |
| Database khaali hai | Installer chalta hai → **sirf aapka admin account** banta hai (demo clients nahi, jab tak aap khud "demo data" tick na karein) |

> Matlab: app **kabhi bhi** aapke purane data ke upar demo data nahi daalti.
> Ab sirf ek kaam bacha hai — **sahi DB details config.php me daalna**.

---

## 1. Hostinger hPanel me database banayein

1. **hPanel** kholein → left menu me **Databases → MySQL Databases**
2. **Create new database** par click karein:
   - **Database name:** `rpcrm` likhein → Hostinger khud prefix laga dega
     → banega: **`u12345678_rpcrm`** (aapka number alag hoga)
   - **Username:** `rpcrm` → banega **`u12345678_rpcrm`**
   - **Password:** strong password (ek jagah note kar lein — `#`, `@`, `$` chalte hain)
3. **Create** dabayein.

Ab aapke paas 3 cheezein hain — inhe **notepad me likh lein**:

```
DB NAME : u12345678_rpcrm
DB USER : u12345678_rpcrm
DB PASS : (jo aapne daala)
DB HOST : localhost
DB PORT : 3306
```

⚠️ **Sabse badi galti:** `rpcrm` (bina prefix) daal dena.
Hostinger par poora naam **`u12345678_`** ke saath hi likhna padta hai — warna error `1044 / 1049` aata hai.

---

## 2. Database user ko database se "assign" karein

Bahut log ye step chhod dete hain → **error 1044** aata hai.

1. Usi page (**MySQL Databases**) par apna database dekhein
2. **"Add user" / "Assign user"** (ya database ke aage **Manage**) par click karein
3. User chunein → **All privileges** tick karein → **Save / Assign**

Test: database ke saamne **Users: 1** (ya user ka naam) dikhna chahiye.

---

## 3. Files upload karein

1. **hPanel → Files → File Manager → `public_html`**
2. Zip upload karein (`rp-master-crm.zip`) → right click → **Extract**
3. Dhyan dein: **inner folder `rp-crm/`** hi app hai.
   - Agar site root par hi chahiye: `rp-crm/` ke **andar ki saari files** `public_html` me le aayein
   - Agar subfolder me chahiye: `public_html/rp-crm/` rahe — URL banega `site.com/rp-crm/`
4. `storage/` folder **writable** hona chahiye (permission **755**, files **644**).

---

## 4. `config.php` me DB details daalein

File Manager → `config.php` → **Edit**. Sirf `'db' => [ ... ]` wala hissa badlein:

```php
'db' => [
    'driver'   => 'mysql',
    'host'     => 'localhost',          // Hostinger par hamesha localhost
    'port'     => 3306,
    'database' => 'u12345678_rpcrm',    // POORA naam, prefix ke saath
    'username' => 'u12345678_rpcrm',    // POORA naam
    'password' => 'AapKaPassword',
    'charset'  => 'utf8mb4',
    'create_database' => false,         // Hostinger par FALSE hi rakhein
],

'auto_fallback_sqlite' => false,  // FALSE — warna purani problem wapas
'seed_demo_data'       => false,  // FALSE — purane DB par demo data kabhi na bhare
'debug_db'             => false,  // live site par false (error detail sirf admin ko)
```

Save karein. **Koi quote/comma na hataayein** — ek missing `,` se bhi error aata hai.

---

## 5. Site kholein aur check karein

1. `https://aapki-site.com/` (ya `/rp-crm/`) kholein
2. Pehli baar: **Installer (setup.php)** khud khulega → **Install** dabayein
   - ✅ **"Demo data" tick NA karein** (live CRM ke liye)
   - Bas **aapka admin account** banega (Admin@123) → login karke password badal lein
3. Purana data pehle se hai (migrate kiya hua)? → tab bhi **Install na dabayein**;
   page khud bolega *"Tables already installed"* — seedha login karein.

### Setup ke baad instant verification

| Kahan | Kya dikhna chahiye |
|---|---|
| Login page ka peela box | **Nahi** dikhna chahiye (dikh raha = DB connect nahi hua) |
| Sidebar → Settings → **Database** card | `MYSQL` badge + sahi DB naam + Users/Clients counts |
| Header ka banner | Pehle 14 din ek notice — usme **"Band karein"** (dismiss) button hai |
| Clients page | Aapke **purane clients** (demo nahi) |

---

## 6. Error codes — seedha fix

Database Error page par **exact code** likha hota hai. Table se milayein:

| Code | Matlab | Fix (ek line me) |
|---|---|---|
| **1045** | Access denied — user/password galat | `config.php` me user + password dobara check karein (prefix + spelling) |
| **1044** | User ko database ka access nahi | Section 2 — user ko DB se **All privileges** se assign karein |
| **1049** | Database exist nahi karta | Naam galat (prefix? spelling?) — hPanel me DB banayein / naam copy karein |
| **2002 / 2005** | Host galat / MySQL band | `host` = `localhost` (IP ya `mysql.hostinger.com` nahi), port `3306` |
| **1146** | Table nahi mila | Database galat hai ya install adhoora — `setup.php` kholein (admin login ke baad) |
| **1366 / 1265** | Charset/galat value | `charset` = `utf8mb4` rakhein; purana SQL `utf8mb4` me import karein |
| **2006 / 2013** | Connection drop | Hostinger support se `max_connections` / DB size check karayein |
| **could not find driver** | `pdo_mysql` off | hPanel → **PHP Configuration** → extension `pdo_mysql` ON |

**Ek click wala shortcut:** Admin login karke **DB Doctor** (`check-db.php`) kholein —
  wo batata hai: app kaunsa DB use kar rahi hai, kya error hai, aur server par kaunse database me
  pehle se CRM data (users/clients) pada hai. Wahin se **"Sahi database chunein"** (`db-setup.php`)
  se config 1 click me badal sakta hai.

> **Access:** App me **Admin login** hai to ye dono tools **bina key** khul jate hain
> (error page / Settings ke buttons isi liye kaam karte hain).
> Bina login kholein to access key maangi jati hai — key `README.md` me hai.

---

## 7. Purana data migrate karna (dusre host se)

1. **Purane host** ke phpMyAdmin me: database chunein → **Export** → **Quick / SQL** → Go → `.sql` file download
2. **Hostinger** phpMyAdmin me: apna `u12345678_rpcrm` chunein → **Import** → `.sql` upload → Go
3. `config.php` me wahi DB details daalein (Section 4)
4. Site kholein → login karein (purana user/password chalega)
5. Clients count milayein — sab wahi hona chahiye

⚠️ Import karte waqt **"DROP TABLE"** wali file na chalayein agar us DB me pehle se data hai.

---

## 8. Kaam ke baad (security checklist)

- [ ] Admin ka password badla (`Admin@123` → apna)
- [ ] Settings → **Demo Mode OFF**
- [ ] Settings → **Network Lock ON** (office IP daal kar)
- [ ] `config.php` me `debug_db => false`, `seed_demo_data => false`
- [ ] Server se **delete** karein: `setup.php`, `db-setup.php`, `check-db.php`, `reset-password.php`
      *(inhe sirf DB problem ke waqt wapas upload karein)*
- [ ] HTTPS ON (Hostinger free SSL) — installable app (PWA) ke liye zaroori
- [ ] `storage/` me `php-error.log` khaali karein

---

## 9. 30-second self-test (har upload ke baad)

```bash
1. Login karein (OTP ke saath)
2. Dashboard → Clients → koi client kholein   → data 200
3. Settings → Database card                     → MYSQL + sahi DB naam
4. Notifications / Chats / Attendance           → 200, koi "Unknown Error" nahi
5. Logout → back button                         → login page (session band)
```

Sab ✅ → deployment complete.

---

## 10. Phir bhi na chale to ye 4 line mujhe bhejein

1. Database Error page ka **poora screenshot** (code + "Tried" line)
2. `check-db.php` ka screenshot (Database Doctor)
3. `config.php` ka **`db` block** (password hide karke)
4. hPanel → MySQL Databases ka screenshot (DB name + users)

In 4 cheezon se 99% problem 1 message me pakadi ja sakti hai.

---

*RP Master CRM v1.8.0 · Hostinger + XAMPP dono ke liye ek hi codebase*

---

## 11. Update ke baad CSS / layout toota dikhe (cache problem)

**Symptom:** XAMPP par sab theek, live par naya page purane design me khulta hai — sidebar/tabs bina style,
buttons bade, "thoda sa gadbad" jaisa.

**Wajah:** purani `app.css` / `app.js` browser ya hosting ke cache se aa rahi hai.

**v1.9.1 se ye khud theek ho jata hai** (`?v=` ab file ke content hash se banta hai + service worker purana
cache detect karte hi delete karta hai). Pehli baar ek baar ye karein:

1. hPanel → **Performance / Cache → Clear cache** (ya LiteSpeed Cache → Purge All)
2. Browser me **Ctrl + Shift + R** (Mac: Cmd + Shift + R) — sirf ek baar
3. Installed app (PWA) ho to: app band karke dobara kholein

**Check kaise karein ki naya build chal raha hai:**
`Settings → General → App info` me **CSS / JS build** ka tag dikhta hai.
Aapke browser me jo tag dikhe, wahi server wali file ka hai — dono same = sab theek.

> Update karte waqt `config.php` purani rakhein (DB details wahi rahengi) — cache isse affect nahi hota,
> kyunki ab `?v=` config ke version par depend nahi karta.
