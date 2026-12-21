# GUIDE — Link Privacy (URL Hide) — Hindi

> **Ek line me:** ab kisi bhi page ka link dekh kar ye pata nahi chalega ki kaunsa page khula hai,
> kaun sa client/record khula hai, ya search me kya likha tha.
>
> Pehle: `index.php?page=client&id=31&q=Kunal`
> Ab: `index.php?r=K7mQ2xP9aB`

---

## 1. Kya-kya hide hota hai

| Pehle URL me dikhta tha | Ab |
|---|---|
| `page=clients` / `page=settings` / `page=history` | ❌ nahi dikhta |
| `id=31` (client), `user=6` (attendance/user) | ❌ nahi dikhta |
| `q=Kunal Shah` (search) | ❌ nahi dikhta |
| `from=2026-11-01&to=2026-11-30` (filters) | ❌ nahi dikhta |
| `step=otp` / `bye=1` (login flow) | ❌ `login.php?r=...` |
| `check-db.php?key=rpcheck123` | ❌ key URL se hat jati hai (cookie/form) |
| `app.css?v=1.6.0` (version) | ❌ `?v=3591720` (masked) |

Sirf ye dikhta hai:

```
https://aapki-site.com/index.php?r=K7mQ2xP9aB
```

Token ka matlab **sirf server ki database** (`route_tokens` table) me hai. Token me 56 characters
ka set use hota hai, 10 characters = arbon (56¹⁰) combinations — guess karke sahi link banana
practically impossible hai.

---

## 2. Security ka asli hissa (important)

Token **koi access nahi deta**. Wo sirf ye batata hai ki "kaunsa page + kaun se params".

Server par har request par wahi purane checks chalte hain:

- Login hona zaroori (OTP wala)
- Role check — `User` sirf apna data, `Editor` limited, `Admin` sab
- **Doosre user ka data 403** — token se bhi nahi khulega
- CSRF token har form par
- Network lock (office Wi-Fi) waise hi lagu

Matlab: link chhupana **extra layer** hai (information leak kam karne ke liye), asli security
pehle se hi server par thi.

---

## 3. Purane links ka kya hua?

Kuch nahi bigda. `index.php?page=clients` khulte hi app khud usko naye token wale URL par
redirect kar deta hai (302). Isliye:

- Purane bookmarks — chalte rahenge
- WhatsApp/email me bheje purane link — chalenge
- GET filters (search box, date filter) submit karne par URL turant naye token me badal jata hai

---

## 4. Settings → Link Privacy

| Control | Kaam |
|---|---|
| **Opaque links ON (checkbox)** | ON = token wale links, OFF = purane `?page=` wale |
| **Active private links** | Kitne tokens DB me hain |
| **Purane links expire karein** | Saare tokens delete — purane bookmarks invalid ho jayenge, naye automatically ban jayenge |

> OFF karne ki zarurat kab? Sirf debugging ke liye. Live site par hamesha ON rakhein.

---

## 5. "Ye link valid nahi hai" aa raha hai?

Iska matlab:

1. Aapke paas bahut purana link hai (aur Admin ne "Purane links expire karein" dabaya tha), **ya**
2. Link galat/adha copy hua hai, **ya**
3. Kisi ne token badal kar dekha (random guess) — us case me 404 hi sahi jawab hai

Solution: agar aap login hain to app khud **dashboard** khol deta hai (upar warning bhi dikhti hai) —
wahan se page dobara kholein, naya token ban jayega.
Logout hone ki halat me ye page dikhta hai (jisme koi data nahi hota) — login karke dashboard kholein.

> Tokens **90 din** tak zinda rehte hain (aur kam se kam latest 5000 links). Uske baad
> purane bookmark par wahi friendly redirect milta hai — data kabhi galat page par nahi jata.

---

## 6. Extra hardening jo saath me aaya

| Cheez | Kyun |
|---|---|
| `Referrer-Policy: same-origin` | Aap kisi bahar link par click karein to hamara URL bahar na jaye |
| `X-Robots-Tag: noindex, nofollow, noarchive` | Google/archive me koi page na jaye |
| `Cache-Control: no-store` (logged-in) | Logout ke baad **back button** se purana data na dikhe |
| `X-Content-Type-Options: nosniff` | Browser galat file type na samjhe |
| `X-Powered-By` removed + `ServerSignature Off` | PHP/Apache version se pata na chale |
| `Permissions-Policy` | Camera/mic/location band |
| `.htaccess` — `includes/`, `partials/`, `storage/` block | Internal files direct browser me na khulein |
| `data-page` / `data-user-id` hashed | Page source me bhi page/user id na dikhe |
| Setup tools ki key URL se gayab | Key browser history / screenshot me na rahe |

---

## 7. Setup tools (check-db / db-setup / reset-password)

Pehle: `check-db.php?key=rpcheck123` → key URL me dikh jati thi (history, screenshot, shoulder surfing).

Ab do tarike:

1. **Ek baar** `check-db.php?key=rpcheck123` kholein → turant URL saaf ho jata hai (cookie set ho jati hai, 1 ghante valid)
2. Ya seedha `check-db.php` kholein → **form** aayega, key wahan daalein

Dono me key address bar me nahi rehti. Kaam hone ke baad ye files delete kar dein (README me steps hain).

---

## 8. Testing checklist (Admin ke liye)

- [ ] Login ke baad address bar dekhein — `?r=XXXXXXXXXX` dikhna chahiye, `page=` nahi
- [ ] Clients kholein → koi client kholein → URL me `id=` nahi
- [ ] Search box me client ka naam likh kar Enter → URL me naam nahi
- [ ] Collections me date filter lagayein → URL me date nahi
- [ ] Bookmark save karein → logout → login → bookmark kholein → wahi page khule
- [ ] Kisi purane (plain) link se kholein → apne aap naye token wala URL ban jaye
- [ ] `index.php?r=WRONGTOKEN1` kholein → "Ye link valid nahi hai" page
- [ ] Settings → Link Privacy OFF → links purane format me; wapas ON
- [ ] Editor/User se doosre user ka data kholein → 403 (token se bhi)

---

## 9. FAQ

**Q. Token badalne se koi doosra page khul jayega?**
Nahi. Token DB me hona zaroori hai; warna 404. Aur us page ki permission bhi aapke role par depend karti hai.

**Q. Link kisi ko bhej di to?**
Wo link sirf page kholta hai — usme login/OTP ke bina kuch nahi dikhta. Permission checks server par hain.
Kuch sensitive ho to Settings → Link Privacy → **Purane links expire karein** dabayein: wo link mar jayega.

**Q. SEO par asar?**
CRM public nahi hona chahiye — `noindex` laga hua hai, isliye koi page search me aayega hi nahi.

**Q. Speed par asar?**
Har unique link par ek chhota DB lookup. Page load par farak mehsoos nahi hota; tokens cache bhi hote hain
(same link = same token, dobara insert nahi hota).

**Q. Kya ye password-protected links hain?**
Nahi — ye **opaque** links hain (address bar se info leak rokte hain). Asli protection login + role
permissions hai. Agar aap chahte hain ki ek link sirf ek hi user khole, to wo alag feature hai — bata dein.
