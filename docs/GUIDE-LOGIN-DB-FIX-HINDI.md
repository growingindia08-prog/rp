# GUIDE — "Purane Credentials Se Login Nahi Ho Raha" (Hindi)

> ### 🔄 v1.8.0 update (pehle ye padhein)
> Ab app **chup-chaap SQLite par nahi jati**. MySQL connect fail hote hi ek saaf **Database Error page**
> aata hai (exact MySQL code + wajah + fix buttons) — purana data gum hone ka koi risk nahi.
> Neeche jo bhi "fallback SQLite" ki baat likhi hai wo **v1.7.x tak** ki thi (reference ke liye).
> **Naya step-by-step guide:** [`GUIDE-HOSTINGER-DB-STEP-BY-STEP-HINDI.md`](GUIDE-HOSTINGER-DB-STEP-BY-STEP-HINDI.md)

> **Kab use karein:** Naya code upload karne ke baad website par purana User ID / Password kaam na kare,
> ya app khul jaye lekin andar ka data naya/demo wala dikhe.

---

## 1. Sabse pehle: asli wajah samajh lein (30 second)

Aap ka data **gayab nahi hua**. 99% cases me sirf ek cheez hui hai —

> **App aapke purane MySQL database se connect nahi ho pa raha, isliye wo chup-chaap ek temporary file (SQLite) par chal raha hai jisme demo users hain.**

Uss temporary file me aapke purane users nahi hain, isliye login fail hota hai.

Isi liye ab app me **3 jagah warning** aa gayi hai:

| Kahan | Kya dikhta hai |
|---|---|
| Login page | Peela box: *"Database setup note — server MySQL se connect nahi ho pa raha…"* |
| Admin ke andar (har page) | Peela/laal banner + **"Database check karein"** button |
| Settings → Database card | `SQLITE` badge + MySQL error |

Agar aapko ye warning **nahi** dikh rahi, aur phir bhi login nahi ho raha →
seedha [Section 5](#5-agar-banner-nahi-aa-raha-to) dekhein (matlab DB connect to hai, password hi galat hai).

---

## 1.5 SABSE AASAN TARIKA — Database Setup Wizard (2 minute)

Agar aapko DB details type karna/guess karna nahi hai, to seedha ye kholein:

```
> **Note (v1.6.0):** key ab URL me nahi rehti — ek baar `?key=rpcheck123` se khulne par URL apne aap saaf ho jata hai
> (cookie 1 ghante ke liye), ya aap seedha `check-db.php` kholein aur form me key daalein.

https://aapki-site.com/db-setup.php?key=rpcheck123
```

Ye 3 step me sab kar deta hai:

1. **Server login** — host (`localhost`), DB username, DB password daalein → *Connect*
2. **Database chunein** — aapke account ki **saari databases list** aayegi, aur har ek ke saamne
   **Users / Clients ki ginti** likhi hogi. Jis database me aapke purane clients dikhein, wahi select karein.
   (Ye sabse bada fayda hai — guess nahi karna padta ki purana data kahan hai.)
3. **Save** — users ki list confirm karke *config.php save karein*. Tool khud `config.php` update kar deta hai,
   purani file ka backup `storage/config-backup-*.txt` me rakh deta hai, aur chaahein to
   temporary `storage/crm.sqlite` (demo wali) delete kar deta hai.

Save ke baad site kholein → purane credentials se login karein.
Kaam ke baad **`db-setup.php` delete kar dein**.

> Agar step 1 par hi *"Access denied"* aaye → DB password galat hai (Hostinger account ka password nahi,
> **Databases** section ka password). hPanel me *Change password* se naya set karein.

---

## 2. Check tool chalayein (detail dekhne ke liye)

Upload ke baad browser me kholein:

```
https://aapki-site.com/check-db.php?key=rpcheck123
```

Ye page turant batata hai:

* `config.php` me kaun sa **database name / user / host** set hai
* **MySQL connect** hua ya nahi — aur agar nahi hua to **exact error** (jaise `Access denied`, `Unknown database`)
* MySQL ke andar **kaun-kaun se users** hain (ID, naam, role)
* App ka fallback **SQLite file** bana hai ya nahi, aur usme kaun se users hain
* PHP version + PDO drivers

### Result padhne ka tarika

| Screen par jo dikhe | Matlab | Fix |
|---|---|---|
| **CONNECTED** + aapke purane users list me | DB sahi hai | Problem password me hai → [Section 5](#5-agar-banner-nahi-aa-raha-to) |
| **CONNECTED** lekin users sirf `admin / priya.editor / amit.mehta…` (demo) | App **naye/dusre database** par chal raha hai | [Section 3](#3-sahi-database-name-kya-hai) |
| **CONNECTED** lekin users **0** | Khaali database | Galat DB name, ya purana dump import karna hai |
| **FAILED** + `Access denied` | Username/password galat | [Section 4](#4-configphp-ki-db-details-sahi-karein) |
| **FAILED** + `Unknown database` | Database name galat | [Section 3](#3-sahi-database-name-kya-hai) |
| **FAILED** + `could not find driver` | `pdo_mysql` extension off | Hostinger support se on karwayein (ya PHP version change karein) |

> **Kaam ke baad `check-db.php` file server se delete kar dein** — ye sensitive info dikhati hai.

---

## 3. Sahi database name kya hai

Hostinger par database ka naam aksar **`u12345678_rpcrm`** jaisa hota hai — **sirf `rp_crm` nahi**.
XAMPP par `rp_crm` sahi hota hai, Hostinger par nahi.

Kahan check karein:

1. Hostinger panel → **Databases → MySQL Databases**
2. Wahan list me aapka database (`uXXXXXXX_....`) aur uske saamne **username** (`uXXXXXXX_....`) milega
3. Wahi naam `config.php` me daalein

`config.php` (project ke root me):

```php
'db' => [
    'driver'   => 'mysql',
    'host'     => 'localhost',
    'port'     => 3306,
    'database' => 'u12345678_rpcrm',   // <-- yahan Hostinger wala poora naam
    'username' => 'u12345678_rpcrm',   // <-- DB user bhi poora naam
    'password' => 'aapka-DB-password', // <-- Hostinger DB password (cPanel/pata ka password nahi)
    ...
],
```

**Dhyan dein:**

* Hostinger ka **MySQL password** alag hota hai — Hostinger account/cPanel login password **nahi**.
  Bhool gaye to hPanel me DB user ke saamne **Change password** se naya set kar dein, phir config.php me wahi daalein.
* DB user ka database se **attached** hona zaroori hai (hPanel me "Users" column me dikhta hai).
* File save karke browser me `check-db.php` refresh karein — **CONNECTED** aa jana chahiye.

---

## 4. config.php ki DB details sahi karein

`config.php` sirf ek jagah edit karni hai. Save karke page refresh — bas, koi restart nahi chahiye.

Useful switches:

```php
'auto_install'         => true,   // pehli baar chalane par tables ban jayengi (purane data ko chhua nahi jata)
'seed_demo_data'       => true,   // sirf tab demo data aata hai jab database BILKUL khaali ho
'auto_fallback_sqlite' => false,  // Hostinger par FALSE rakh dein (optional)
```

* `auto_fallback_sqlite => true` (default): MySQL fail hua to app chalta rahega SQLite par — banner ke saath.
* `auto_fallback_sqlite => false`: MySQL fail hua to seedha **error** dikhega — debugging aasan, par site band.
  **Suggestion:** pehle `check-db.php` se fix karein, stability ke liye baad me `false` kar dein.

---

## 5. Agar banner nahi aa raha to (DB connect hai, password galat hai)

Matlab app **sahi database** par hai, par credentials match nahi kar rahe. Wajah:

1. **Password bhool gaye / change ho gaya** → neeche reset tool se naya password set karein.
2. **User ID galat** — User ID email nahi hai. `check-db.php` (ya phpMyAdmin → `users` table) me
   `userid` column dekhein, wahi daalein (jaise `admin`, `priya.editor`).
3. **User ka status `Inactive`** hai → phpMyAdmin me:
   ```sql
   UPDATE users SET status = 'Active' WHERE userid = 'admin';
   ```
4. **Too many wrong attempts** — 6 galat try ke baad 15 minute block:
   ```sql
   DELETE FROM login_attempts;
   ```
5. **OTP email nahi aa rahi** (password sahi hai par step 2 par atak rahe hain):
   * Settings → **Email / SMTP** me Hostinger SMTP daalein
     (`smtp.hostinger.com`, port `465`, SSL, wahi email + password)
   * Ya temporarily **Demo Mode ON** rakhein — OTP screen par hi code dikh jayega
   * `check-db.php` me bhi ek line hai: kya OTP table me entry ban rahi hai

### Password reset tool (browser se)

```
https://aapki-site.com/reset-password.php?key=rpcheck123
```

* Pehle **is database ke saare users** list karta hai — dekh lein ki aapka user wahan hai ya nahi
* Phir User ID + naya password daal kar **Reset** — turant login kar sakte hain
* Ye **active database** me hi reset karta hai (MySQL ya fallback SQLite — upar badge me likha hota hai)
* **Kaam ke baad file delete kar dein**

---

## 6. Agar purane DB me data hai par app naya DB bana raha hai

Do database ek saath ban gaye honge (jaise `rp_crm` aur `u1234_rpcrm`). Aisa tab hota hai jab
config.php me naam galat tha (XAMPP wala `rp_crm`) aur app ne auto-create kar diya.

**Fix:**

1. phpMyAdmin kholein → **dono** databases me `users` / `clients` table ka count dekhein
2. Jis database me **purana data** hai (zyada rows, aapke client names) — wahi naam `config.php` me daalein
3. Doosra (naya/khaali demo) database **drop** kar dein — ya chhod dein, koi nuksan nahi
4. `check-db.php` refresh → users list me aapka purana user dikhna chahiye

---

## 7. Data jo is beech SQLite me chala gaya (agar aapne kuch add kiya ho)

Agar purane DB se connect na hone ki wajah se 1-2 din app SQLite par chala aur aapne clients/collections
add kiye, to wo `storage/crm.sqlite` file me hain. Hostinger par ye file **download** ho sakti hai
(File Manager → `storage/crm.sqlite`).

Isse MySQL me laane ka 2 tarika:

* **Aasan:** jo naya data hai use manually dubara add kar dein (mostly 2-5 records hote hain), ya
* **Migration script chahiye** to mujhe bolein — main `storage/crm.sqlite` ko padh kar MySQL me copy
  karne wala one-click tool bana dunga.

⚠️ `storage/crm.sqlite` ko browser se mat kholein / public mat rakhein — ye database file hai.

---

## 8. Deploy checklist (dobara aisa na ho)

- [ ] Zip extract karke andar ka `rp-crm` content `public_html` me upload kiya
- [ ] `config.php` me **Hostinger wala** database name + user + password daala
- [ ] `check-db.php?key=rpcheck123` → **CONNECTED** aur users me aapka purana admin dikh raha hai
- [ ] Purane credentials se login + OTP verify hua
- [ ] `setup.php` **reset** nahi chalaya (wo purana data mita deta hai!) — sirf pehli install par
- [ ] `db-setup.php` se DB details save kiye (ya manual `config.php` edit kiya)
- [ ] Settings → Email/SMTP set kiya, Demo Mode **OFF**
- [ ] `setup.php`, `check-db.php`, `reset-password.php`, `db-setup.php` delete kiye
- [ ] `storage/` folder me `.htaccess` maujood hai (direct access block)
- [ ] DB ka **backup** export kar liya (phpMyAdmin → Export)

---

## 9. Yaad rakhne wali 4 baatein

1. **Purana data delete nahi hota** jab tak aap phpMyAdmin me `DROP` na karein ya `setup.php` se
   "Reset database" na chalayein. Code upload karne se database ko kuch nahi hota.
2. **`setup.php` sirf pehli baar.** Baad me chalane par tables drop ho jati hain (demo ke liye theek, live me nahi).
3. Hostinger par DB naam **`uXXXXXXX_` prefix** ke saath aata hai — `rp_crm` nahi.
4. Jab bhi login issue aaye: **`check-db.php` sabse pehle**. 30 second me wajah pata chal jati hai.
