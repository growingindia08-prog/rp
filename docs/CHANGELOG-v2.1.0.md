# RP Master CRM — v2.1.0 (Phase 18) — Kya badla

> Base: v2.0.0. Ye update **purane data ko chhua nahi** — sirf naye column/table add hote hain (automatic migration, pehli page load par).

---

## 1. Collection add karte hi client CRM me aa jata hai

Pehle collection sirf `collections` table me entry thi — Clients me client nahi banta tha.
Ab (Settings → Collections me ON, default ON):

1. Form me **client chuna** → usi client se link
2. **Mobile pehle se hai** → usi client se link (naya duplicate nahi)
3. **Naya mobile** → client khud ban jata hai (status `New`), collection usse jud jata hai

- Client profile par collection turant "Payments" card me dikhti hai
- Client ki company/plan khaali ho to collection se bhar jati hai
- Sab kuch `audit_log` + `Edit History` me record hota hai

**Setting:** Settings → Collections → *"Collection se client khud bane / link ho"*

---

## 2. Brought By vs Assigned To (do alag cheezein)

`collections` me naya column: **`assigned_user_id`** (client owner).

| Field | Column | Matlab |
|---|---|---|
| Brought By | `user_id` | Jisne payment li / collection laaya |
| Assigned To | `assigned_user_id` | Client ka owner (jiske naam par client hai) |

- Example: client user 1 ka, collection user 3 laaya → `Brought By = user 3`, `Assigned To = user 1`
- Table, CSV export, filter (dono dropdown) aur edit modal — sab me dono dikhte hain
- Visibility: user ko wo collection dikhti hai jisme wo **brought by** ya **assigned to** ho
- Purane rows ka owner automatic backfill hota hai (linked client ka owner, warna user_id)

**Setting:** Settings → Collections → *"Non-admin Assigned To me doosra user chun sake"* (default OFF)

---

## 3. Collection Edit (jo pehle tha hi nahi)

- Har row par ✏️ **Edit** icon → date, company, client, mobile, plan, amount, brought by, assigned to
- Purani → nayi value **Edit History** me (Admin)
- Delete alag hai aur permission se bandha hai

**Setting:** Settings → Collections → *"Collection edit kaun kar sakta hai"*
`managers` (default) · `own` (user apni entry) · `nobody` (sirf Admin)

**Ek baar ka permission fix:** update ke baad **Editor** ko `collections.edit` default mil jata hai (pehle 0 tha, isliye edit dikhta hi nahi tha). **User role ko nahi** — wo aapke rule ke hisaab se data edit nahi karta. Admin → Settings → Access & Roles se kabhi bhi band kar sakte hain.
Delete: Admin sab kar sakta hai; Editor/User sirf apni banayi entry.

---

## 4. Duplicate client block

| Rule | Kya block hota hai |
|---|---|
| `name_mobile` (default) | Same **naam + same mobile** |
| `mobile` (strict) | Sirf same mobile |

- Clients page (create + update) par hard block — error message me existing client ka naam/# aata hai
- Excel/CSV import bhi wahi rule follow karta hai (pehle mobile-only tha)
- Collection add karte waqt duplicate banega hi nahi — seedha existing client se link

**Setting:** Settings → Collections → *"Duplicate client rule"*

---

## 5. Call logs feature hata diya — Reports naye format me

**Hataya:** Call Log tab, manual call entry, click-to-call (client profile), call CSV import, call talktime stats, call settings toggle, EOD form ka "total calls" field.
**Data:** `call_logs` table aur purana data **database me safe hai** — sirf UI nahi hai (kuch bhi delete nahi hua).

**Naya Reports page** (`?page=reports`, purana `?page=calls` bhi isi par khulta hai):

> **Status select karo → saamne number daalo**

- Entry: Date + **Status dropdown** + **Number** + Note → *Add to report*
- Same status dobara = **update** (duplicate row nahi)
- **Aaj ka sequence**: `# | Status | Number` (number bada aur saaf), Edit/Delete
- **Range summary**: har status ka total + "Auto" column (CRM me bane clients ka current status)
- **User-wise** table (Admin)
- EOD Reports tab jaisa tha waisa (sirf calls field hata)

Naya table: **`status_reports`** (`user_id, report_date, status, qty, note` + UNIQUE user/date/status)

**Settings:** Settings → Reports & EOD
- Backdate days (default 7)
- Team report doosre user ke naam par (default OFF)
- Collection summary dikhe (default ON)
- OUT se pehle EOD report (pehle jaisa)

---

## 6. Permissions (Access & Roles)

- "Call Reports" group ka naam **"Reports & EOD"** — wahi keys (`calls.view_all`, `calls.manage`, `calls.delete`), naye label
- **`collections.view_all`** ab actually kaam karta hai (pehle page Admin par hardcoded tha)
- `collections.edit` + edit scope dono respected

---

## 7. Migration / compatibility

- `ensure_v21()` — pehli page load par:
  - `collections.assigned_user_id` add (agar nahi hai) + backfill
  - `status_reports` table create
  - 7 naye settings defaults
  - `v21_ready = 1`
- Fresh install: `includes/schema.php` me column + table already included; `database/rp_crm_empty.sql` bhi update
- `db_reset()` me `status_reports` drop list me (re-seed clean rehta hai)
- Purana data: clients, collections, chats, events, EOD, call_logs — **sab intact**

---

## 8. Testing (v2.1.0)

| Test | Result |
|---|---|
| Fresh DB seed | 21 tables, 8 users / 30 clients / 29 collections / 6 status rows / 2 EOD / 1 group |
| Purane v2.0 DB par migration (column/table drop karke simulate) | column + table auto bane, 29 collections ka owner backfill |
| 11 routes (admin) | 200, 0 warnings |
| Mobile 390px (collections/reports) | 0 horizontal overflow |
| JS errors | none |
| Collection add (new mobile) | client #31 auto-create + linked |
| Collection add (existing mobile, user 3 brings) | usi client se link, `user_id=3`, `assigned_user_id=1` |
| Collection edit | plan/amount/brought-by change + Edit History rows |
| Duplicate client `same name + same mobile` | blocked, message with existing #id |
| Same mobile + different name (`name_mobile` rule) | allowed (per defined rule) |
| Status report entry | insert + same status par update (koi duplicate row nahi) |
| User role: doosre ki report entry | 403 |
| User role: doosre ki collection edit | 403, edit icon bhi nahi |
| Edit scope `own` | apni entry edit OK, doosre ki 403 |
| EOD submit | OK, `calls_total = 0` |

---

## 9. Files

**Badle:**
`includes/schema.php` · `includes/features.php` · `includes/functions.php` · `includes/db.php` · `includes/init.php` · `includes/perms.php` · `includes/seed.php` · `pages/collections.php` (rewrite) · `pages/clients.php` · `pages/import.php` · `pages/client.php` · `pages/attendance.php` · `pages/settings.php` · `index.php` · `partials/header.php` · `config.php` (2.1.0) · `sw.js` (v7) · `database/rp_crm_empty.sql` · `README.md` · `docs/GUIDE-NEW-FEATURES-v2-HINDI.md`

**Naya:** `pages/reports.php`

**Hataya:** `pages/calls.php`

---

## Deploy

1. Zip upload / extract (purani files overwrite)
2. `config.php` me DB details (jaisa tha waisa)
3. Website kholein — migration khud chal jayegi
4. Ek baar `Ctrl+Shift+R` (service worker v7)

> Zip me `config.local.php` shamil nahi hai (sirf local testing ke liye thi).
