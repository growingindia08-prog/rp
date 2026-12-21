# RP Master CRM — v2.2.0 (Phase 19) — Kya badla

> Base: v2.1.0. Ye update **purane data ko chhua nahi** — sirf naye column/table add hote hain (automatic migration, pehli page load par). Settings me har naye rule ka apna switch hai.

---

## 1. Daily Report form — bilkul aapke diye format me

Reports page par ab **sirf wahi fields** hain jo aapne diye:

| # | Field | Type |
|---|---|---|
| 1 | Total Calls | number |
| 2 | Incoming | number |
| 3 | Outgoing | number |
| 4 | Talk time | HH:MM:SS |
| 5 | Prospect | number |
| 6 | Completed | number |
| 7 | Note | textarea (detail & note) |

- **Koi extra field nahi** — purana "status select → number" form page se hata diya gaya hai.
- Ek din ki **ek hi report** hoti hai — dobara save karne par update (naya row nahi).
- Validation: Incoming + Outgoing, Total Calls se zyada nahi ho sakte; talk time `HH:MM:SS` format me.
- Upar 4 stat cards (Total Calls / Talk time / Prospect / Completed), side me range summary, neeche **Report sheet** table + **CSV export**.
- **Delete** karne par report Recycle Bin me jati hai (Admin restore kar sakta hai).
- Purana status-count sequence ab bhi `Reports → tab mate` ki chhoti "Status counts" card me dikhta hai (agar data hai) — form me nahi.

**Settings** (Settings → Reports & EOD):
- `Daily Report form ON/OFF`
- `Kitne din purani report entry allowed` (default 7)
- `Team report doosre user ke naam par bhar sake`
- `OUT se pehle EOD report zaroori`

---

## 2. Calendar — apna event sab, doosre ka koi nahi

| Rule | Behaviour |
|---|---|
| **Har user event add kar sakta hai** | User role bhi apna event bana sakta hai |
| **Doosre ka event edit/delete nahi** | Sirf apna event edit/delete hota hai |
| **Visibility** | Event banate waqt: *Khud ko (Personal)* / *Selected users* / *Full staff* |
| **Admin sab dekhta hai** | Admin ko har user ke personal/selected event bhi dikhte hain aur edit bhi kar sakta hai |

Server-side enforce hota hai — sirf button chhupana nahi (POST par bhi block, tested).

**Settings** (Settings → Calendar & Events):
- `Har user event add kar sakta hai`
- `Sirf apne event ko edit kare`
- `Admin ko sabke events dikhein`
- `Event visibility control ON/OFF` + `Default visibility`

---

## 3. Recycle Bin — har delete yahan, sirf Admin

Delete hui cheezein turant gayab nahi hoti — **Recycle Bin** me jati hain. Jagah: **Settings → Recycle Bin** (sirf Admin).

| Type | Restore hone par |
|---|---|
| Client | Client + uske saare remarks + uski collections (cascade, jaise the) |
| Collection | Collection row |
| Event | Calendar event |
| Attendance | Us user + date ki row |
| Daily Report | Us user + date ki report |
| Status Report | Us user + date + status ki row |
| User | User + uski attendance + chats |
| Chat group | Group + members + read receipts |

- **Filter** type se + search, **Restore**, **Permanently delete**, **Empty Bin**.
- `Restore` karne par **bilkul wahi data** wapas aata hai (payload snapshot se), aur entry `restored_at` ke saath mark ho jati hai.
- Purani entries **retention days** ke baad auto-delete (cron nahi — page load par cleanup).

**Settings** (Settings → Recycle Bin):
- `Recycle Bin ON/OFF` (OFF = delete seedha permanent)
- `Client delete par uska poora data bhi Recycle Bin me`
- `Kitne din tak Recycle Bin me rakhein` (0 = kabhi auto delete nahi)

---

## 4. Client delete = poora cascade

Client delete karne par:
1. Client row
2. Uski saari **remarks**
3. Uski saari **collections**

…sab ek hi snapshot me Recycle Bin me jaati hain. **Restore** karne par sab kuch pehle jaisa — ID, phone, status, remarks ki dates, collections ke amounts — sab wapas.

---

## 5. Attendance — no IN/OUT = Absent (Leave nahi)

| Situation | Result |
|---|---|
| IN lagaya, OUT nahi | Present (Late/Early rules waise hi) |
| IN/OUT dono nahi | **Absent** (pehle "Leave" lagta tha — ab nahi) |
| Admin ne Leave kiya | **Leave** — timing bilkul nahi, **vajah (reason) zaroori** |
| Admin ne Absent kiya | Us din ki IN/OUT timing hat jati hai |

- **Leave sirf Admin** mark kar sakta hai (User/Editor ko server-side block).
- Leave me IN/OUT **kabhi** save nahi hote (chahe form me time bhar diya ho).
- Leave ki vajah attendance table me dikhti hai (status ke neeche chhoti line) aur Edit modal me prefilled aati hai.
- **Auto mark**: cut-off time (default **19:00**) ke baad jis din IN/OUT dono na ho → **Absent** auto lag jata hai. Note me likha aata hai "Auto marked — IN/OUT dono nahi laga tha".

**Settings** (Settings → Attendance):
- `IN/OUT dono na ho to auto mark ON/OFF`
- `Cut-off time` (default 19:00)
- `Auto mark ka status` — Absent (recommended) / Leave (purana behaviour)
- `Leave sirf Admin mark kar sake`
- `Leave/Attendance pichhle kitne din tak edit` (default 31, 0 = no limit)

---

## 6. Chhoti technical fixes (is release me)

- `set_setting()` ke baad wahi request me purani value milne ka bug fix (static cache).
- Calendar ke POST handlers me purana `can_edit_records() || created_by` logic hata kar naye 3 rules lagaye.
- Admin ko calendar list me sab events dikhane ke liye `event_scope_sql()` me Admin bypass.
- Reports settings ka dead checkbox (`collection summary`) hata diya — jo dikhta tha wo kaam nahi karta tha.
- Version `2.2.0`, service-worker cache `rp-crm-v8`.

---

## Naye DB objects (automatic)

| Object | Kya |
|---|---|
| `daily_reports` table | user_id + report_date UNIQUE, calls_total/incoming/outgoing, talk_seconds, prospect, completed, note |
| `recycle_bin` table | entity_type, entity_id, title, subtitle, payload JSON, deleted_by/at, restored_by/at |
| `attendance.leave_reason` | Leave ki vajah |
| `attendance.marked_by` | Kisne mark kiya |

Migration guard: `v22_ready` — sirf ek baar chalti hai. Existing settings/rows safe rehte hain.

---

## Upgrade kaise karein

1. Purana folder ka **backup** lein (ya kam se kam `config.php` + DB export).
2. Naya zip upload/extract karein — `config.php` me DB details wahi rakhein.
3. Pehli page load par migration khud chal jayegi.
4. Login karke **Settings → Recycle Bin** aur **Settings → Attendance** ek baar dekh lein.
5. Reports page kholen — naya form dikhega (agar purana data hai to neeche Status counts card bhi milega).
