# Naye Features — Hindi Guide (v2.2 + v2.3)

Ye guide naye features ke liye hai — Setting kahan milegi aur kya kaam karti hai, sab yahan.

> **v2.2 me badla:** Report form ab bilkul fixed format me hai — **Total Calls / Incoming / Outgoing / Talk time (HH:MM:SS) / Prospect / Completed / Note**. Attendance me IN/OUT dono khaali = **Absent** (Leave nahi). Calendar me har user apna event bana sakta hai lekin doosre ka edit nahi. Har delete **Recycle Bin** (Admin-only) me jati hai.
>
> (v2.1: call log feature hata diya gaya, collections client se link hote hain.)

---

## 1. Completed lock (sirf jitna chahiye utna lock)

Kahan: **Settings → Client Statuses** (sabse neeche "Completed lock" card)

| Option | Kya hota hai |
|---|---|
| **Completed lock ON** | OFF karne par "Completed" bhi normal status jaisa — koi lock nahi |
| **Lock scope** | 3 choices (neeche table) |
| **Admin lock hata sake** | Client profile par **Unlock (Admin)** button |

### Lock scope ke 3 options

| Scope | Completed ke baad naya remark? | Status badal sakte? |
|---|---|---|
| **Sirf final entry lock** (default) | Haan — kisi bhi status ke saath | Haan, naye remark se client naye stage me |
| **Status freeze** | Haan, lekin sirf note | Nahi — client Completed hi rahega |
| **Poora lock** | Nahi | Nahi |

### Admin unlock kaise kare
1. Client profile kholo
2. Status badge ke paas **Unlock (Admin)** dabao
3. Client pichle status par chala jayega (jaise New/Warm)
4. Ab status/remark edit karo
5. Wapas lock lagana ho to **Re-lock**

> Unlock se purane Completed remarks nahi badalte — history jaisi thi waisi rehti hai.
> Unlock / re-lock dono **Edit History** me dikhte hain.

---

## 2. Calendar — event kisko dikhe

Kahan: **Calendar → Add Event** (ya kisi event par ✏️ Edit)

"Kisko dikhe?" me 3 option:

| Option | Kisko dikhta hai |
|---|---|
| **All staff** | Sabko (purana behaviour) |
| **Personal** | Sirf aapko |
| **Selected staff** | Sirf tick kiye hue logon ko (aap hamesha) |

- Event card par chhota badge dikhta hai — All staff / Personal / Selected staff
- Edit karne par title, date, time, note, color aur visibility sab badal sakte hain
- Dashboard "Today's Schedule" aur bell bhi wahi events dikhate hain jo us user ko visible hain

**Default** change karna ho: **Settings → Calendar & Events** → "Default visibility".

---

## 3. Reports — status select → number

Kahan: sidebar → **Reports** → *Status Report* tab

### Entry kaise karein (roz ka kaam)
1. **Date** chunein (default aaj; pichhle 7 din tak allowed — Settings se badalta hai)
2. **Status** dropdown se chunein — jaise *Expected Closing*
3. Saamne **Number** daalein — jaise `2`
4. Note (optional) → **Add to report**

Example: aaj 5 clients bane → `Expected Closing = 2`, `Prospect = 2`, `Closed = 1`.
Same status dobara daalne par purana number **update** ho jata hai — duplicate row nahi banti.

### Kya dikhta hai
- **Aaj ka sequence** — # | Status | Number | Edit / Delete (right side me number saaf dikhta hai)
- **Range summary** — har status ka total + "Auto" column (CRM me us range me bane clients ka current status — reference ke liye)
- **User-wise** (Admin) — kis user ne kitne count bhare
- Date range: Aaj / 7 din / Is mahine / 30 din

### Call log ka kya hua?
v2.1 me **call log (manual entry, CSV import, click-to-call) hata diya gaya hai**. Purana data database me safe hai — sirf UI nahi hai. Calling ki jagah ab daily status counts use hote hain.

### Report settings
**Settings → Reports & EOD**

| Setting | Kaam |
|---|---|
| Backdate days | Kitne din purani entry bhar sakte hain (0 = sirf aaj) |
| Team report doosre user ke naam par | ON = team reports dekhne wala kisi ki bhi entry kar sakta hai |
| Collection summary dikhe | Reports page par paise ka reference |

---

## 3b. Collections — client se link + Brought by / Assigned to

Kahan: sidebar → **Collections** → **Add Collection** / row par ✏️ **Edit**

### Client khud link / create hota hai
Collection add karte waqt client naam + mobile se:
1. **Existing client mile** → usi se link (naya duplicate nahi banta)
2. **Naya hai** → CRM me client ban jata hai (status **New**), collection usse jud jata hai
3. Client profile par collection turant dikhti hai

> Ye behaviour **Settings → Collections → "Collection se client khud bane / link ho"** se band/chalu hota hai.

### Brought By vs Assigned To
| Field | Matlab |
|---|---|
| **Brought By** | Jisne paisa liya / collection laaya |
| **Assigned To** | Client ka owner (jiske naam par client hai) |

Example: client user 1 ka hai, collection user 3 laaya → **Brought By = user 3**, **Assigned To = user 1**.
Collection user 3 ki list me bhi dikhegi aur client (user 1) ke profile par bhi.

### Edit
- Har row par ✏️ **Edit** icon — date, client, amount, brought by, assigned to sab badal sakte hain
- Purani → nayi value **Edit History** me chali jati hai (Admin dekhta hai)
- Kaun edit kare: **Settings → Collections → "Collection edit kaun kar sakta hai"**
  - *Sirf Admin / Editor* (default) — User role edit nahi kar sakta
  - *Own* — user apni entry khud sudhar sakta hai
  - *Nobody* — sirf Admin

### Duplicate client block
Same **naam + same mobile** ka client dobara nahi ban sakta — Clients page aur Excel import dono par.
Strict chahiye (sirf mobile match ho to bhi block)? **Settings → Collections → Duplicate client rule → "Sirf same mobile"**.

---

## 4. OUT se pehle EOD report

Kahan: **Attendance** page (jahan aapne IN kiya hai)

1. Din khatam hone par **OUT** dabao
2. Form khulega:
   - Aaj naye clients bane
   - Status updates
   - **Status + Requirement** (zaroori — jaise "2 clients Warm, 1 Hot — quote bhejni hai")
3. **Report submit + OUT** → OUT lag jayega

> Report ke bina OUT server par bhi block hai — koi shortcut nahi.
> Report baad me badalni ho: **Reports → EOD Reports** tab.

Admin ko poori team ki EOD dikhti hai. Gate band karna ho: **Settings → Reports & EOD** → "OUT se pehle EOD report zaroori" OFF.

---

## 5. Group chat

Kahan: **Chats** page → **New Group** (sirf Admin)

1. Naam + description
2. Members tick karo
3. Create → group sidebar me "GROUPS" section me aa jayega
4. Group ke andar: **members list** (👥 icon) aur **edit** (✏️ icon)
5. Delete karna ho: Edit → Delete group (messages bhi hat jayenge)

- Non-member ko group nahi dikhta — page aur API dono block
- Unread badge pratyek group par
- Group feature band karna ho: **Settings → Notifications** → "Group chat ON" OFF

---

## 6. Message notification (popup + sound + desktop)

Kahan: **Settings → Notifications**

| Toggle | Kya karta hai |
|---|---|
| **Notifications ON** | Master switch |
| **Popup toast** | Bottom-right me sender + message preview |
| **Sound** | Chhota beep — **Test sound** se sun lo |
| **Desktop notification** | Window background me ho to Windows/Mac alert — pehle "Desktop permission maange" dabao |
| **Group chat ON** | Group feature |

> Browser pehli baar sound nahi baja sakta jab tak aap page par click na karein — ek click ke baad chalu ho jata hai.
> Har 20 second me check hota hai (background tab me bhi).

---

## Permission (kis user ko kya)

**Settings → Access & Roles** me naye switch:

| Permission | Default |
|---|---|
| Poori team ki reports dekhein | Admin only |
| Apni report entry karein (status → number) | Editor + User |
| Report rows delete karein | Admin only |
| Team ki saari collections dekhein | Admin only (Editor ko de sakte hain) |
| Collection edit / delete karein | Admin only (scope Settings → Collections) |
| Group chat banayein / manage karein | Admin only |

Kisi ek user ko dena ho: **Users → shield icon → Allow / Deny / Default**.

---

## 7. Recycle Bin — delete ki safety (naya)

Kahan: **Settings → Recycle Bin** (sirf Admin ko dikhta hai)

Jo bhi delete hoga wo seedha permanent nahi jata — **Recycle Bin** me aata hai:

| Delete kiya | Restore par wapas |
|---|---|
| Client | Client + uske remarks + uski collections (sab kuch, pehle jaisa) |
| Collection | Collection |
| Calendar event | Event |
| Attendance row | Us user+date ki attendance |
| Daily report | Us user+date ki report |
| Status report row | Us user+date+status ki row |
| User | User + uski attendance + chats |
| Chat group | Group + members + read receipts |

**Chalane ka tareeka:**
1. Settings → Recycle Bin
2. Type filter / search se entry dhundo
3. **Restore** → data wapas (Entry `restored_at` se mark ho jati hai)
4. **Delete** = hamesha ke liye, **Empty Bin** = poora khaali

**Settings:**
- Recycle Bin ON/OFF (OFF = delete permanent)
- Client delete par poor data bhi saath
- Retention days (0 = kabhi auto-delete nahi, default 90)

---

## 8. Attendance — Absent / Leave ka naya rule (naya)

| Situation | Ab kya hota hai |
|---|---|
| IN laga, OUT nahi | Present (Late/Early waise hi) |
| Na IN na OUT | **Absent** |
| Admin ne Leave diya | Leave — **timing nahi**, **vajah zaroori** |
| Admin ne Absent kiya | Us din ki IN/OUT hat jati hai |

- **Leave sirf Admin** de sakta hai (Editor/User server-side block)
- Leave ki vajah attendance table me status ke neeche dikhti hai
- Cut-off (default 19:00) ke baad khaali din par auto **Absent** lag jata hai, note me "Auto marked — IN/OUT dono nahi laga tha"

**Settings** (Settings → Attendance): auto-mark ON/OFF, cut-off time, auto status (Absent/Leave), Leave sirf Admin, purani attendance edit window (default 31 din).

---

## 9. Calendar ka naya rule (naya)

- **Har user** (User role bhi) apna event bana sakta hai
- **Doosre ka event edit/delete nahi** — server par bhi block
- Event banate waqt visibility: **Khud ko / Selected users / Full staff**
- **Admin ko sabka event dikhta hai** aur Admin kisi ka bhi event edit/delete kar sakta hai

**Settings** (Settings → Calendar & Events): har-user-add ON/OFF, sirf apna edit ON/OFF, Admin sab dekhe ON/OFF.

---
---

# v2.3 — Naye Features (Hindi Guide)

> **Ek line me:** Ab poora office ek hi system me — 6 roles, teams, task assign, notice board, staff directory, aur **ek mobile number poore CRM me sirf ek baar**.

---

## 1. Roles — kaun kitna dekhega

**Kahan:** Settings → **Roles & Teams**

| Role | Kya dikhta hai |
|---|---|
| Admin | Sab kuch — hamesha |
| Manager / Technical / HR | Sab kuch (Settings se ON/OFF) |
| Team Leader | Sirf apni team (jiske `team_leader_id` = wo) |
| Team Member | Sirf apna data |

### Kaise set karein
1. **Manage → Users** → Add/Edit user.
2. **Role** dropdown (6 roles) + **Department** + **Team** + **Team Leader** bhar dein.
3. Team Leader ko team dena zaroori hai — tab hi uski team usko dikhegi.

### Manager/Tech/HR ko "Admin jaisa" banana
Settings → Roles & Teams → top card me tick lagayein/hatayein. **Admin lock hai** (band nahi ho sakta).
Settings me Manager access ON hai to Manager bhi ye page save kar sakta hai.

⚠️ **Dhyan:** Manager ko admin power dene par wo **saara** data dekh sakta hai — clients, collections, activity, sab.

---

## 2. Teams — team banao, member jodo

**Kahan:** Manage → **Teams**

| Kaam | Kaise |
|---|---|
| Naya team | **+ New Team** → naam, leader, description |
| Member add | Team card me "Member add karein..." dropdown → **+** |
| Member remove | Member row ke aage **×** |
| Team edit / delete | Card ke pencil / dustbin icon |

- Team delete karne par members users list me **bache rehte hain**, sirf team se nikalte hain.
- Team delete **Recycle Bin** me jati hai.
- **Team Leader** ko page dikhta hai par sirf apni team, read-only.

---

## 3. 🔒 Ek mobile = ek client (GLOBAL LOCK) — sabse important

**Bas ek niyam:** Jo number ek baar CRM me aaya, wo dobara nahi aa sakta — **chahe kisi bhi user ne add kiya ho**.

### Add karte waqt
Client add form me number type karo → 1 second me:
- ✅ **"Ye number CRM me nahi hai — aap add kar sakte hain"** → aage badho
- 🔒 **"Ye number pehle se hai. Ye number Vikram Singh ke paas hai, client: Rakesh Gupta"** → submit nahi hoga

### Search karte waqt
Client list ke search me koi number daalo — chhupa hua number bhi **owner ke naam ke saath** dikhega:
> *"Ye number Vikram Singh ke paas hai · Client: Rakesh Gupta (#5)"*

### Delete / Restore
| Action | Number |
|---|---|
| Client delete | Free ho jata hai — koi bhi add kar sakta hai |
| Recycle Bin se restore | Wapas lock ho jata hai |

### Settings (Settings → Roles & Teams)
| Setting | Default | Kya karti hai |
|---|---|---|
| Global mobile lock ON | ✅ | Band karne par duplicate allowed (recommend nahi) |
| Duplicate par "kiske paas hai" dikhe | ✅ | Owner ka naam dikhta hai |
| Owner ka naam chhupao | ❌ | Sirf role dikhega, naam nahi |
| Mobile number se global search | ✅ | Number se poore CRM me search |

---

## 4. Follow-up — future date/time par client chhup jata hai

Ye feature aapke us sawaal ka jawab hai: *"10 din baad follow-up karna hai — abhi list me kyun dikhe?"*

### Kaise use karein
1. Client profile kholo → remark box me **Next follow-up** ka **date + time** daalo (jaise 10 din baad, 11:00 AM).
2. Remark save karo.
3. Ab wo client us user ki list se **gayab** ho jayega.
4. Time aate hi **list me sabse upar** wapas aa jayega.

### Kya dekhne ko milega
| Kahan | Kya |
|---|---|
| Client list | Due follow-up wale clients sabse upar |
| Client list → toggle | `follow=all` se apne hidden clients bhi dikh jate hain |
| Dashboard | **"Aaj ke follow-up"** card — time badge ke saath |
| Admin/Manager/Tech/HR | Sab kuch dikhta hai, kuch hidden nahi |

### Settings
| Setting | Default | Kya karti hai |
|---|---|---|
| Follow-up tak client hide | ✅ | Band karne par sab list me dikhte rehte hain |
| Follow-up me time zaroori | ✅ | Sirf date daalne par default 09:00 |
| Due follow-up sabse upar | ✅ | List sorting |
| Follow-up kitne ghante pehle dikhe | 0 | 2 = 2 ghante pehle hi list me aa jayega |
| Status/remark date future lock | ✅ | Purana rule — status ki date future me nahi |

---

## 5. Tasks — kaam assign karo

**Kahan:** Team → **Tasks**

1. **+ Naya Task** → title, details, **kisko** (user/team), priority, due date/time, client (optional).
2. Row me dropdown se seedha **Open → Doing → Done**.
3. Filters se "mere / team ke / sab" tasks dekho.

**Dashboard:** "Mere tasks" card — Urgent pehle, overdue par ⚠.

**Setting:** `Tasks module ON` (band karne par nav se bhi hat jayega).

---

## 6. Announcements — office noticeboard

**Kahan:** Team → **Announcements**

- Title + body + **audience**: poora office ya ek team.
- **Pin** karo to sabse upar chipka rahega.
- Team member ko sirf apni team ke + sabke announcements dikhte hain.
- Dashboard par latest announcement card.

---

## 7. Directory — staff phone book

**Kahan:** Team → **Directory**

- Sab members ek list me: naam, role, department, team, **mobile (tap to call)**, email.
- Search box — naam, role, mobile, department.
- **Green dot** = 5 minute me active.

---

## 8. Activity feed

Dashboard par **"Office activity"** — kisne kya kiya (client add, task done, announcement, settings change...), time-ago ke saath.

**Setting:** `Activity feed ON/OFF`.

---

## 9. Settings — sab kuch ek jagah

**Settings → Roles & Teams** tab me 4 sections:

| Section | Kya milega |
|---|---|
| Role hierarchy | Manager / Technical / HR ko Admin power |
| Client number ka global lock | Lock, owner dikhana, mask, search |
| Follow-up & status date-time | Hide, time required, sort, grace, date lock |
| Office modules & extra powers | Tasks, Announcements, Activity, HR/Tech/Manager powers, leave, probation |

---

## 10. Purane data ka kya hua

| Purana | Naya |
|---|---|
| Editor role | **Manager** |
| User role | **Team Member** |
| Clients / remarks / collections | Waisa hi — kuch nahi hila |
| Demo clients ke numbers | Automatic `mobile_registry` me lock (30 rows) |

---

## 11. Update ke baad 3 minute ka checklist

1. [ ] Login karke **Users** page kholo — purane users ke role theek hain? (Editor → Manager, User → Team Member)
2. [ ] **Teams** page se ek team banao, usme 2 members daalo.
3. [ ] **Roles & Teams** settings me apne hisaab se Manager/HR/Tech ke tick laga do.
4. [ ] Client add form me apna hi koi purana number daal ke dekho — 🔒 warning aani chahiye.
5. [ ] Ek client par 2 din baad ka follow-up lagao — list se gayab ho jana chahiye.

---

## 12. Deploy (XAMPP → Hostinger)

| Step | XAMPP | Hostinger |
|---|---|---|
| Database | phpMyAdmin → Import → `database/rp_crm_empty.sql` | hPanel → Databases → Import (ya `db-setup.php`) |
| config.php | `localhost`, `root`, khaali password | `localhost`, `uXXXX_rpcrm`, apna password |
| Folder | `htdocs/rp-crm` | `public_html` (ya subfolder) |
| Login | `admin` / `Admin@123` → turant badlein | wahi |
| OTP | demo mode ON (screen par code) | SMTP bharne ke baad **demo mode OFF** |

⚠️ `config.local.php` kabhi upload na karein (sandbox ke liye hai).
