# GUIDE — Attendance (IN / OUT, Edit, Permission) — Hindi

> **Ek line me:** IN 10:00 AM tak = 🟢, baad me = 🔴 | OUT 6:30 PM ke baad = 🟢, pehle = 🔴 |
> OUT sirf IN ke baad | ek date me ek entry | Admin sab kuch edit aur har user ke liye timing control kar sakta hai.

---

## 1. Basic rule (default)

| Event | Kab | Colour |
|---|---|---|
| **IN** | 12:00 AM – **10:00 AM** | 🟢 Green (On time) |
| **IN** | 10:00 AM ke **baad** (kabhi bhi) | 🔴 Red — **Late** |
| **OUT** | **6:30 PM – 11:59 PM** | 🟢 Green (On time) |
| **OUT** | 6:30 PM se **pehle** | 🔴 Red — **Early** |

- OUT ka button **tab tak nahi khulta jab tak IN na laga ho**. Bina IN ke OUT bhejne par message aata hai:
  *"Pehle IN mark karein — OUT sirf IN ke baad hi lag sakta hai."*
- **Ek date me ek hi entry** — dobara IN ya OUT karne par purana time overwrite nahi hota, message aata hai.
- Colour system time se automatic — user khud time nahi chun sakta.

> Timing badalni hai? Settings → **Attendance Rules** (poore office ke liye) ya Attendance page → **Timing & Permission** (sirf ek user ke liye). Neeche dekhein.

---

## 2. User kya karta hai (2 click)

1. Sidebar → **Attendance**
2. Aaj ka card: agar IN pending hai → note (optional) likhein → **"IN mark karein"**
3. Din khatam hone par wahi card → **"OUT mark karein"**

Card par hi dikhta hai:
- IN ka time + "On time / Late (allowed 10:00 AM)"
- OUT ka time + "On time / Early (expected 6:30 PM)"
- **Hours** (IN se OUT tak total)
- Status: `IN pending` → `IN done` → `Complete`

---

## 3. Admin kya kar sakta hai

### 3.1 Kisi bhi entry ko Edit karna
**Attendance → user → Attendance Log → har row par "Edit" button**

- Date, IN time, OUT time, Status (Present / Absent / Leave / Half Day), Note
- Galat time theek karein, bhoola hua OUT bhar dein, Leave ko Present karein — sab possible
- **Har edit Edit History me record hota hai** (kaun, kab, kya purana tha, kya naya hai) — sirf Admin dekh sakta hai
- OUT ke liye IN zaroori — OUT bharke IN khaali chhodne par error aayega (data galat nahi hoga)

### 3.2 Manual / back-date entry
**Attendance → user → "Manual entry"** button (upar right me)

- Purani date ki attendance add karein (jo pehle mark nahi hui)
- Future date allowed nahi
- Us date ki entry pehle se hai to wo **update** ho jayegi (duplicate nahi banegi)

### 3.3 Timing badalna — 2 tarike

**(a) Poore office ke liye — Settings → Attendance Rules**

| Setting | Kya karta hai |
|---|---|
| **IN allowed till** | Is time tak IN = 🟢, baad me 🔴 |
| **OUT green from** | Is time ke baad OUT = 🟢, pehle 🔴 |
| **Users khud apni attendance mark kar sakte hain** | OFF = sirf Admin IN/OUT laga sakta hai (full control) |
| **Auto Leave** | ON = 8:00 PM ke baad khali din auto Leave |

**(b) Sirf ek user ke liye — Attendance → user → Timing & Permission**

1. **Is user ke liye permanent timing** — us user ka apna IN/OUT cutoff + optional **Valid till** date + reason
   *(jaise: Priya 10:45 tak aa sakti hai — "school drop")*
2. **Date-wise special permission** — ek date ya date-range ke liye alag timing
   *(jaise: 12–14 Nov, IN 11:30 tak — "doctor appointment")*
3. **Self-mark override** — "Apni attendance khud mark kar sakta hai?"
   - **Default** = Settings ka rule follow karega
   - **Haan** = sirf ye user khud IN/OUT laga sakta hai (chahe global OFF ho)
   - **Nahi** = sirf Admin laga sakta hai (chahe global ON ho)

Permission ka asar **naye IN/OUT** par hota hai. Purani entries tabhi badalti hain jab unhe Edit karke save karein.

**Reset:** Timing & Permission → dono time khaali karke **Save** = office default wapas.

---

## 4. Kya-kya check kiya gaya (tested)

| Test | Result |
|---|---|
| Bina IN ke OUT | ❌ block + "Pehle IN mark karein" |
| IN 10:38 AM | 🔴 Late (allowed 10:00 AM) |
| OUT 6:10 PM | 🔴 Early (expected 6:30 PM) |
| OUT 7:05 PM | 🟢 Green |
| Dobara IN / dobara OUT | ❌ block, purani entry safe |
| Ek date par 2nd entry (direct POST) | ❌ DB unique + message |
| Admin Edit (IN 11:35 PM → 09:50 AM, OUT 11:35 PM → 07:10 PM) | ✅ saved + Edit History me 4 entries |
| Manual entry 15 Sep | ✅ ban gayi; same date dobara save = update (1 hi row) |
| Manual OUT without IN | ❌ block |
| Future date manual entry | ❌ block |
| User ne Admin edit try kiya | 403 Access Restricted |
| Editor ne doosre ki attendance kholi | 403 Access Restricted |
| Editor ne Settings ka attendance form POST kiya | blocked |
| Self-mark OFF | User ko message: "abhi Admin ke paas hai"; Admin phir bhi mark kar sakta hai |
| User 7 ko date-wise permission (IN 11:59 PM tak) | IN 11:35 PM = 🟢 On time (permission ke saath) |
| Per-user self-mark **Nahi** (global ON) | User blocked, Admin phir bhi mark kar sakta hai |
| Per-user self-mark **Haan** (global OFF) | Sirf wo user mark kar paya |
| Permission ki "valid till" guzar gayi | default timing wapas lagti hai |
| Purana database (naye columns ke bina) | page khulte hi auto-migrate, 369 purani entries safe |

---

## 5. Security / advanced

- **Role control:** edit, manual entry aur permission **sirf Admin** (POST level par bhi 403)
- **Data isolation:** User/Editor doosre ki attendance URL se kholne par 403
- **Audit:** har IN/OUT aur edit `audit_log` me + details `edit_logs` me (Edit History page)
- **IP record:** har IN/OUT ke saath IP save hota hai (kis network se laga)
- **Auto-migration:** purane DB par `attendance`/`users` me naye columns + `attendance_permissions` table automatically add hote hain — koi manual SQL nahi, koi data loss nahi
- **Timezone:** `config.php` → `timezone` (`Asia/Kolkata`) ke hisaab se hi time aur colour decide hota hai

---

## 6. FAQ

**Q. 10:00 AM ke baad IN kiya, entry red hai — kya ye galat hai?**
Nahi, ye rule hai. Admin chahe to Edit se time theek kar sakta hai, ya us user ko permission de sakta hai.

**Q. User ghar se 11 baje aaya, 11:15 par IN laga — roz ke liye adjust ho sakta hai?**
Haan — us user ke **Timing & Permission** me permanent IN cutoff (jaise 11:30) set kar dein.

**Q. OUT lagana bhool gaye?**
Agle din tak bhi Admin **Edit** se OUT add kar sakta hai (IN pehle se hai to).

**Q. Kisi ne bilkul attendance nahi lagayi?**
8:00 PM ke baad us din auto **Leave** lag jata hai (Settings se OFF kar sakte hain). Uske baad bhi Admin Edit se Present + time bhar sakta hai.

**Q. Half day kaise mark karein?**
Admin Edit → Status = **Half Day** (IN/OUT time bhi saath rakh sakte hain), note me likh dein.

**Q. Ek date ki do entry ban gayi to?**
Nahi ban sakti — database level par ek hi entry allowed hai. Dobara save karne par wahi row update hoti hai.
