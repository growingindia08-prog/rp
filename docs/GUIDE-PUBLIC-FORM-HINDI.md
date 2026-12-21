# GUIDE — Public Client Form (Website Intake) — Hindi

> **Kya hai:** ek public page jahan **client khud apni details bhar sakta hai**.
> Submit hone par wo CRM me **New client** ban jata hai — bilkul automatic.
> Login ki zarurat nahi, network lock bhi nahi lagta.

**Link:** `https://aapki-site.com/intake.php`

---

## 1. Kaise kaam karta hai

```
Client form bharta hai (naam + mobile, baaki optional)
        │
        ▼
CRM me naya client banta hai — status "New"
        │
        ├── Assign: Settings me jo user chuna hai (default: Admin)
        ├── Remark: client ka message / "website form se details bheji hain"
        └── Edit History: "Source: Public form (intake.php)"
```

---

## 2. Form me kya-kya hai

| Field | Zaroori? |
|---|---|
| **Aapka Naam** | ✅ Haan |
| **Mobile Number** | ✅ Haan |
| Company / Firm | Optional |
| Email | Optional |
| State + City | Optional (linked dropdown — state chunne par city options) |
| Kis service me interest hai? | Optional (Plan me jata hai) |
| Aapko kya chahiye? (message) | Optional (remark me jata hai) |

Bas naam + mobile hote hi form submit ho jata hai — client ko poori details dena zaroori nahi.

---

## 3. Setup (2 minute)

1. Admin se login → **Settings**
2. **Public Client Form (Website Intake)** card kholein
3. Settings:
   - ✅ **Form chalu rakhein** — ON
   - **Naya client kis user ko assign ho?** — jo user form se aane wale clients handle karega (default Admin)
   - **Form ka heading** + **message** — apne hisaab se badal lein
4. **Copy** dabakar public link copy karein → apni website / WhatsApp / Instagram par share karein

### Website par button lagane ka tarika

```html
<a href="https://aapki-site.com/intake.php"
   style="background:#4f46e5;color:#fff;padding:12px 22px;border-radius:8px;
          text-decoration:none;font-family:sans-serif;font-weight:600">
  Enquiry bhejein
</a>
```

Ya seedha link text: `https://aapki-site.com/intake.php`

---

## 4. Duplicate ka rule (bahut important)

Agar **wahi mobile number** pehle se CRM me hai:

- ❌ Naya client **nahi** banta
- ✅ Purane client me **naya remark** add ho jata hai (client ka message)
- ✅ Admin ko Edit History me "Public Form Note" dikhta hai

Matlab client galti se 3 baar form bhar de to CRM me 3 duplicate clients nahi banenge.

---

## 5. Spam protection (pehle se laga hua)

| Protection | Detail |
|---|---|
| **Honeypot field** | Hidden field — bot bharega to submission chup-chaap ignore |
| **Time trap** | 2 second se kam me form bharne par ignore (insaan itni jaldi nahi bharta) |
| **Rate limit** | Ek IP se 1 ghante me max 10 forms |
| **CSRF token** | Har form par security token |
| **No index** | Google me page index nahi hoga (`noindex`) |

---

## 6. Network lock ke saath behaviour

- Baaki CRM: office network par hi chalta hai (network lock ON ho to)
- **`intake.php` par lock nahi lagta** — client bahar se, mobile data se bhi form bhar sake

Agar aap chahte hain ki form bhi sirf office network par khule, to bata dein — ek line ka change hai.

---

## 7. Form band karna ho

Settings → Public Client Form → **Form chalu rakhein** ka checkbox OFF → Save.

Link kholne par client ko dikhega: *"Form abhi band hai"* (404 page). Baaki CRM par koi asar nahi.

---

## 8. FAQ

**Q. Kya client ko login karna padega?**
Nahi. Page public hai — koi login/OTP nahi.

**Q. Client form se aaya, par mujhe notification kaise mile?**
Dashboard par client turant dikhta hai; agar assignee aap hain to "My Clients" me. Chats/bell notification email nahi jata.

**Q. Client galat mobile daal de to?**
Client banega, aap profile se mobile edit kar sakte hain. Duplicate check mobile par hota hai.

**Q. Ek hi client do baar form bhare to?**
Naya client nahi banega — purane client me note add ho jayega.

**Q. Form ka design badal sakte hain?**
Heading aur message Settings se badal sakte hain. Colors/branding ke liye `intake.php` ke `<style>` block me change kar sakte hain.

**Q. Kya form se aaye clients par edited history milti hai?**
Haan — Edit History me `Source: Public form (intake.php)` wali entry dikhti hai, user aur time ke saath.

---

## 9. 30-second test

1. Settings → Public Client Form ka link copy karein
2. Browser ke **incognito** window me kholein (taaki pata chale login nahi chahiye)
3. Naam + mobile daal kar submit karein → "Dhanyavaad, <naam>!" + Reference #
4. CRM → Clients → wo client sabse upar, status **New**
5. Wahi form dobara usi mobile se bharein → naya client nahi banega, purane me remark add hoga
