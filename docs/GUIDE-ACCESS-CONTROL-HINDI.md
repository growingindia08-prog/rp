# GUIDE — Access Control (Kaun kya kar sakta hai) · v1.9.0

> **Kahan milega:** CRM → **Settings → Access & Roles**
> **Kaun badal sakta hai:** sirf **Admin**. Admin ka apna access kabhi kam nahi hota.

---

## 1. Do level ka control hai

| Level | Kahan | Kis par lagta hai |
|---|---|---|
| **1. Role wise** | Settings → Access & Roles | Saare **Editor** ya saare **User** — ek hi rule |
| **2. Ek user** | Users → shield icon → Allow/Deny/Default | Sirf us ek bande par (role ka rule override) |

> Rule simple hai: **Admin > per-user setting > role setting > default**

---

## 2. Role matrix kaise use karein (2 minute)

1. **Settings → Access & Roles** kholein
2. Har row me do switch hain — **Editor** aur **User**
3. Jo **ON** (purple) hai = allowed · **OFF** = blocked (uski screen par button bhi nahi dikhega)
4. Neeche **Save Access** dabayein ✅

**Groups (25 permissions):**

| Group | Kya control hota hai |
|---|---|
| **Clients** | Sabhi clients dekhna, naya add, edit, delete, status/remark, bulk import, export, kisi aur ko assign |
| **Collections** | Team ki collections dekhna, add, edit/delete, kisi aur ke naam par entry |
| **Attendance** | Team ki attendance dekhna, apni IN/OUT, kisi ki bhi edit, late/early permission dena |
| **Team & Chats** | Chat use karna, message delete, team directory, users add/edit/delete |
| **Reports & History** | Team stats (dashboard), Edit History (audit trail) |
| **System** | Settings page, client statuses — aur **Access Control** (ye hamesha sirf Admin) |

⚠️ **Galti se sab band na ho jaye:** har cheez OFF karte waqt ek baar soch lein — kisi ko Settings band kiya to
wo apni team ki settings bhi nahi badal payega. **Default par reset** ka button sab kuch wapas laa deta hai.

---

## 3. Ek specific user ko alag access dena

Maan lijiye **Amit** ko client edit karna hai (jabki baaki Users nahi kar sakte):

1. **Users** page kholein
2. Amit ke row me **🛡 shield icon** dabayein
3. Row me **Allow** chunein — `Default (Deny)` / `Allow` / `Deny`
   - **Default** = role ka rule hi lagega
   - **Allow** = is user ko haan (chahe role me OFF ho)
   - **Deny** = is user ko na (chahe role me ON ho)
4. **Save Access** ✅

Ab Users list me uske naam ke saath **🛡 1** jaisa badge dikhega — matlab uske custom permissions hain.
Wapas default karna ho to **Default** chun kar save kar dein.

---

## 4. Ab permissions sirf dikhawa nahi — server par bhi lagti hain

Agar koi URL/POST se jugaad kare to bhi data nahi milega:

| Kya band kiya | Kya hota hai |
|---|---|
| `Naya client add karein` OFF | Add Client button, modal aur POST — sab block (audit log me entry) |
| `Client delete karein` OFF | Delete button dikhega hi nahi; direct POST par "permission nahi hai" |
| `Bulk import` OFF | Bulk Import menu hi nahi; page bhi redirect |
| `Team ki collections dekhein` OFF | `collections?user=2` → **403 Access Restricted** |
| `Kisi ki bhi attendance edit` OFF | Manual entry/delete block, sirf dekhne ka option |
| `Team chat` OFF | Chat page + `api.php` (send/fetch) dono 403 |
| `Users page` OFF | Sidebar me Users nahi; URL par bhi redirect |
| `Edit History` OFF | History nav nahi; URL par redirect |
| `Settings` OFF | Koi bhi role settings page nahi khol sakta |

---

## 5. Default settings (jo bina chhed ke chalti hain)

| Permission | Editor | User |
|---|---|---|
| Sabhi clients dekhein | ✅ | ❌ |
| Naya client add | ✅ | ✅ |
| Client edit | ✅ | ❌ |
| Client delete | ❌ | ❌ |
| Status / remark | ✅ | ✅ |
| Bulk import | ✅ | ❌ |
| Export | ✅ | ❌ |
| Team collections dekhna | ❌ | ❌ |
| Collection add | ✅ | ✅ |
| Collection edit/delete | ❌ | ❌ |
| Team attendance dekhna | ❌ | ❌ |
| Apni IN/OUT | ✅ | ✅ |
| Attendance edit (kisi ki bhi) | ❌ | ❌ |
| Chat | ✅ | ✅ |
| Users page | ❌ | ❌ |
| Team stats / Edit History / Settings | ❌ | ❌ |

> Ye defaults **pehle wale behaviour** jaise hi hain — purane install update karne par kuch nahi badlega.
> Purana `Settings → Role Permissions → Editor all clients` checkbox automatic naye matrix me migrate ho jata hai.

---

## 6. Security tips

- **Kam se kam 2 Admin** rakhein (ek bhool jaye to doosra sambhal le)
- Collection edit/delete aur attendance edit **sirf bharose wale** ko dein — paisa/records ka mamla hai
- Har badlav **Edit History** me nahi, par **Settings save** ka audit log `storage/activity.log` me jata hai
- Kisi ka access band karne ke baad usse **logout/login** karwayein — permission turant lagti hai (session naya hote hi)
- Employee chhod de to: `Users` → us user ko **Offline/Delete** ya role `User` + minimum permissions

---

*RP Master CRM v1.9.0 · Access Control*
