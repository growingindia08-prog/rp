# RP Master CRM — v2.3.0 — Kya badla (Roles, Teams, Mobile Lock, Follow-ups)

> Base: v2.2.0. Purana data **safe** hai — update par sirf naye table/column add hote hain (`ensure_v23()` automatic migration, pehli page load par). Har naya rule **Settings → Roles & Teams** se ON/OFF ho sakta hai.

---

## 1. Role system — 6 roles, ek seedhi ladder

| Role | Kya dekhta hai | Kya kar sakta hai |
|---|---|---|
| **Admin** | Poora CRM | Sab kuch (hamesha — ise band nahi kar sakte) |
| **Manager** | Poora CRM | Admin jaisa (Settings se ON/OFF) |
| **Technical** | Poora CRM | Admin jaisa (Settings se ON/OFF) |
| **HR** | Poora CRM | Admin jaisa (Settings se ON/OFF) |
| **Team Leader** | Sirf apni **team** ka data | Apne + team members ke clients/collections/attendance |
| **Team Member** | Sirf **apna** data | Apne clients, apni collections, apni attendance |

- Purane roles automatic map ho gaye: **Editor → Manager**, **User → Team Member**. Kisi user ka data nahi hila.
- Users page par naye fields: **Department**, **Team**, **Team Leader**.
- `Settings → Roles & Teams` me checkboxes: Manager / Technical / HR ko "Admin jaisa" banana ya band karna. Admin box lock hai (hamesha full).
- Team Leader + Team select karne par us user ko `teams.leader_id` me set kar diya jata hai — hierarchy automatic.

## 2. Teams page (`?page=teams`)

- Team banao: naam, leader, description. Team card me members dikhte hain, "TL" badge leader par.
- **Member add / remove** ek click me. "User Team ke bahar" table se unassigned log seedha team me.
- Team delete karne par members sirf team se nikalte hain (users delete nahi hote) aur entry **Recycle Bin** me jati hai.
- Team Leader ko sirf apni team dikhti hai (read-only — edit/add/remove buttons nahi). Team Member ko page band (403).

## 3. Ek mobile = poore CRM me ek hi client (GLOBAL LOCK)

**Yahi sabse bada fix hai.**

- Har mobile number `mobile_registry` table me **UNIQUE** hai. Ek baar kisi bhi user ne number add kiya, doosra user wahi number **kabhi add nahi kar sakta**.
- Add-client form par number type karte hi live check chalta hai (450ms debounce): 🔒 *"Ye number pehle se hai — Ye number Vikram Singh ke paas hai, Client: Rakesh Gupta"*. Input par browser validation bhi lag jati hai (submit hi nahi hoga).
- Server side bhi hard lock hai — form bypass karke bhi duplicate nahi banega. Bulk import aur public intake form bhi same lock se guzarte hain.
- **Search me bhi milta hai:** client list ke search box me koi bhi number daalo — agar number aapke scope se bahar hai to bhi card dikhega: *"Ye number Vikram Singh ke paas hai · Client: Rakesh Gupta (#5)"*. (Setting: `rp_search_by_mobile`.)
- Client delete karne par number **release** hota hai (dobara add ho sakta hai). Recycle Bin se restore karne par number **wapas lock** ho jata hai.
- Registry purane clients se automatic backfill hota hai (30 demo clients = 30 registry rows).

**Settings:** `Global mobile lock ON`, `Duplicate par "kiske paas hai" dikhe`, `Owner ka naam chhupao (sirf role dikhe)`, `Mobile number se global search`.

## 4. Follow-up — future date/time par client chhup jata hai

- Client profile → remark box me **"Next follow-up"** date + time. Jaisa aapne bola: *"10 din baad follow-up"* → 10 din baad ka date/time.
- Jab tak follow-up ka time nahi aata, wo client us user ki list se **hide** rehta hai.
- Time aate hi client **list me sabse upar** aa jata hai (due follow-up sort top).
- Admin / Manager / Technical / HR ko **sab kuch** dikhta hai — kuch bhi hidden nahi. `?follow=all` se member bhi apne hidden clients dekh sakta hai (toggle).
- Dashboard par **"Aaj ke follow-up"** card — time ho gaya wale clients, one-click open.
- Status/remark ki **date future me nahi** ja sakti (v2.2 ka lock ab bhi). Follow-up ka date-time future me ja sakta hai — yahi intent hai.

**Settings:** `Status/remark ki date future me na ja sake`, `Follow-up tak client list se hide rahe`, `Follow-up me time zaroori`, `Due follow-up wale clients sabse upar`, `Follow-up kitne ghante pehle dikhe` (grace), `Client "purana" kab mane (din)`.

## 5. Tasks — kaam assign karo, track karo

- Task banao: title, details, **kisko** (user ya poori team), priority (Low/Normal/High/Urgent), due date + time, client link.
- Status: **Open → Doing → Done / Cancelled**. Row me hi dropdown se status badal sakte ho.
- Filters: mine / team / all, status, priority, search. Stat cards: Open / Doing / Done (aaj) / Overdue.
- Dashboard par "Mere tasks" — priority order me, overdue ⚠ mark ke saath.
- Delete → Recycle Bin (Admin restore).
- (Setting: `rp_tasks_enabled` — band karne par nav se bhi hat jata hai.)

## 6. Announcements — office noticeboard

- Title + body + audience: **poora office** ya **specific team**. Pin karo to list me sabse upar.
- Team member ko sirf apni team ke + "all" wale announcements dikhte hain.
- Dashboard par latest announcement card + 📌 pin mark.
- (Setting: `rp_announce_enabled`.)

## 7. Directory — staff phone book

- `?page=directory` — poore office ke members: naam, role, department, team, **mobile**, email.
- Search (naam/role/mobile/dept) + department filter.
- **Online badge** — 5 minute me active user green dot. Mobile se seedha `tel:` link.

## 8. Activity feed — kisne kya kiya

- Har important action log hota hai: client add/edit/delete, task create/status, announcement, user add, settings change.
- Dashboard par "Office activity" — avatar + kaam + time-ago.
- (Setting: `rp_activity_feed`.)

## 9. Settings → "Roles & Teams" (naya tab)

Ek jagah se ye sab control hota hai:

- **Role hierarchy** — Manager / Technical / HR ko all-admin power.
- **Client number ka global lock** — lock ON/OFF, duplicate par owner dikhana, owner mask.
- **Follow-up & status date-time** — hide until due, time required, sort top, grace hours, future-date lock.
- **Office modules** — Tasks, Announcements, Activity feed ON/OFF.
- **Extra powers** — Manager ko Settings access, HR/Tech ko User management, leave approval + max days, probation reminder.

## 10. Dashboard naye widgets

- Aaj ke follow-up (due) — red left border, time badge.
- Mere tasks (Open/Doing) — priority + status.
- Latest announcement card (pinned mark).
- Office activity feed.
- Team presence ab team member ki jagah **role label** dikhata hai.

## 11. Fixes / technical

- `is_admin()/is_editor()` ab role-aware — Manager/Tech/HR ko poora Manage menu + settings save milta hai (pehle sirf Admin ko).
- Team Leader `teams` page (read-only), collections/attendance/reports me team scope.
- `scoped_user_id()` — TL ko page-level scope, Member ko apna id.
- Recycle Bin `rb_restore` me do purane bugs fix:
  - `IN ()` invalid SQL jab client ke collections na ho.
  - Restore ke baad mobile number registry me wapas register nahi hota tha.
- `$allLeaders` ordering bug (edit-user modal me empty Team-Leader dropdown) fix.
- Settings `save_role_rules` me `rp_probation_reminder` ka checkbox missing tha — save par 0 ho jata tha. Ab checkbox hai.
- Roles & Teams sidebar link ka text overlap fix.
- Chats/Collections/Users me purane "Editor" hardcoded labels ab `rp_role_label()` se.
- New tables: `teams`, `tasks`, `announcements`, `activity_feed`, `mobile_registry`.
- New columns: `users.department/team_id/team_leader_id/must_change_pass`, `clients.source/last_contact_at`, `client_remarks.next_follow_at/follow_note`.

---

## Update kaise karein (v2.2.0 → v2.3.0)

1. **Backup:** purana folder + database ka dump le lein.
2. **Zip upload:** naya code purane folder me overwrite karein (purani `config.php` / `config.local.php` chhodein).
3. Pehla page load — `ensure_v23()` khud tables/columns bana dega aur registry backfill karega.
4. Login karke `Settings → Roles & Teams` ek baar dekh lein — defaults already set hain.
5. Purane "Editor" user ab **Manager** hain — naam badalna ho to Users page se.

**Fresh install** (naya setup): `database/rp_crm_empty.sql` import karein — 27 tables + 38 settings + admin user ready. (User: `admin` / `Admin@123` — login ke baad turant badlein.)

---

## Hostinger / XAMPP notes

- **XAMPP:** `config.php` me `root` + khaali password chalega (default). Database `rp_crm` phpMyAdmin se import karein.
- **Hostinger:** hPanel → Databases me apna DB + user banao (`u12345678_rpcrm` jaisa). Wahi 3 values `config.php` me daalein — ya `db-setup.php` kholein aur ek click me save karein.
- `config.local.php` **deploy na karein** (zip me bhi nahi hai).
- Login OTP: live par SMTP settings bhar dein (`Settings → Email & OTP`); abhi tak demo mode ON hai to OTP screen par hi code dikh jata hai — **live jane se pehle demo mode OFF karein**.
