# 📲 Install App Guide — RP Master CRM (Hindi)

**Ek hi CRM, do tarike se:**

| Kaise | Kaisa dikhta hai |
|---|---|
| Browser me kholna (Chrome / Edge) | Normal website — tab, URL bar, bookmarks |
| **Install app** karna | Alag **app window** — URL bar nahi, taskbar / Start Menu / home screen me icon, bilkul **WhatsApp Desktop** jaisa |

Data **ek hi jagah** rehta hai (ek hi server + ek hi database). Install karne se koi alag copy nahi banti — sirf kholne ka tarika badalta hai.

---

## 1. Pehle ye samajh lein (2 zaroori baatein)

**① Install ka option sirf in par aata hai:**
- ✅ `http://localhost/...` (XAMPP) — **chalega**
- ✅ `https://yourdomain.com/...` (Hostinger SSL ke saath) — **chalega**
- ❌ `http://192.168.1.5/rp-crm` (Wi-Fi ka IP) — app chalegi, par **install ka button nahi milega**

> Kyun? Browser ki security (service worker) sirf "secure" address par chalti hai. `localhost` aur `https://` secure maane jate hain, LAN ka IP nahi.
> **Matlab:** office me test karne ke liye `localhost`, aur clients/staff ke phone par install karne ke liye **live HTTPS website** — yahi sahi tarika hai.

**② Browser:** Chrome ya Edge (Windows/Mac/Android). Firefox par "Install" ka support abhi partial hai; iPhone par **Safari** use karein.

---

## 2. Windows par install — 2 tarike

### ✅ Tarika A — Chrome / Edge ka "Install app" (PWA, recommended)

Sirf **HTTPS** ya **localhost** par. 5 step:

1. `http://localhost/rp-crm/login.php` (ya live URL) kholiye aur **login** kariye.
2. Address bar ke **right side** me ek chhota **install icon** (⊕ / monitor-with-arrow) dikhega — us par click karein.
   *Na dikhe to:* Chrome menu **⋮ → Cast, save and share → Install page as app** (naye version me **⋮ → Save and share → Install page as app**).
3. Naam `RP Master CRM` hi rehne dein → **Install** dabayein.
4. Ab ek **naya window** khulega — **URL bar nahi hoga**, sirf aapka CRM. Taskbar me icon bhi aa jayega.
5. Us window ko taskbar par **right click → Pin to taskbar**, aur Start Menu me "RP Master CRM" search karke pin kar lein.

**Keyboard shortcut** bhi bana sakte hain: taskbar icon → right click → *Pin* + desktop shortcut bana lein.

### Edge (Windows) me
1. Login ke baad, address bar ke right me **⊕ App available** icon, ya menu **⋯ → Apps → Install this site as an app**.
2. **Install** → naya window ready.

### 🔧 Tarika B — `tools/Create-Desktop-App.bat` (LAN IP par bhi chalta hai)

Agar install icon nahi aa raha (jaise `http://192.168.1.5/rp-crm/` par) to ye use karein:

1. Server ke folder me `tools/` kholein → **`Create-Desktop-App.bat`** par right click → **Run as administrator** (zaroori nahi, par kabhi Windows rokta hai to).
2. Ye poochhega: *"CRM ka URL"* → `http://localhost/rp-crm/` (ya aapka LAN/live URL) likh kar **Enter**.
3. Bas — **Desktop** par **RP Master CRM** icon ban gaya, aur **Start Menu** me bhi entry aa gayi.

Kya hota hai andar se: script aapke Chrome/Edge ko `--app=<URL>` mode me chalati hai —
- URL bar, tabs, bookmarks: **kuch nahi**
- Apna **alag profile** (`%LOCALAPPDATA%\RPCrmApp`) → browser ke tabs se session mix nahi hota
- App icon, taskbar icon, window size 1440×900
- **HTTP / LAN IP par bhi kaam karta hai** (PWA ke liye HTTPS chahiye — yahan nahi)

Hatana hai? `tools/Remove-Desktop-App.bat` chalayein (session data hata ne ke liye `%LOCALAPPDATA%\RPCrmApp` folder delete karein).

> **Faide/nuksan:** PWA install zyada "real app" hai (Start Menu me proper app entry, apna update, offline shell). Shortcut maker simple hai aur har network par chalta hai. Dono me **data ek hi** rehta hai.

> **Desktop shortcut / real `.exe` chahiye?**
> Chrome/Edge install karne par Start Menu me ek entry + taskbar icon ban jata hai — yahi "app" hai (technically shortcut, par dikhta aur chalta app jaisa hi hai).
> Agar aapko **asli `.exe` installer** chahiye (bina browser ke, kisi bhi PC par `setup.exe` se install), to wo Electron/Tauri wrapper se banta hai — us case me app ko internet + server URL chahiye hota hai, kyunki data server par hi rehta hai. PWA install 95% cases me kaafi hai aur update automatic milta hai.

---

## 3. Android par install (Chrome)

1. Chrome me CRM ka **HTTPS** URL kholiye → login.
2. Upar right me **⋮** menu → **Add to Home screen** / **Install app**.
3. **Install** dabayein → home screen par "RP CRM" icon aa jayega.
4. Icon se kholne par **full-screen app** (browser bar nahi) khulegi.

## 4. iPhone / iPad par install (Safari)

1. **Safari** me HTTPS URL kholiye (Chrome iOS par install support nahi).
2. Neeche **Share** button (⬆️) → **Add to Home Screen** → **Add**.
3. Home screen par icon aa jayega — kholne par full-screen app.

---

## 5. Install ke baad kya hota hai

| Pehle | Baad me |
|---|---|
| Browser tab, URL bar, bookmarks bar | Alag app window, sirf CRM |
| Login session tab ke saath | Session app window me **bana rehta hai** (dobara login nahi) |
| `index.php?r=...` jaise links address bar me | Address bar hi nahi — link privacy aur pakki |
| Update ke liye URL kholna | App khud naya version le leta hai (band karke dobara kholein) |
| Phone par browser kholna | Home screen icon se 1 tap |

**Offline?** App ka **shell** (design + icons) cache rehta hai, par client data live server se aata hai — internet band hone par app "Aap offline hain" page dikhati hai. (Data cache nahi hota — security ke liye.)

---

## 6. App hatani hai (uninstall)

- **Windows:** app ke upar right click → **Uninstall "RP Master CRM"**, ya Settings → Apps → RP Master CRM → Uninstall. (Login data/server ko kuch nahi hota.)
- **Android:** icon long-press → **Uninstall** / **Remove**.
- **iPhone:** icon long-press → Remove App → Delete.

---

## 7. Install button nahi dikh raha? — troubleshooting

| Dikhta hai | Matlab / Fix |
|---|---|
| Address bar me install icon nahi | ① URL `https://` ya `localhost` hai? (LAN IP par nahi milega) ② Ek baar page reload karein, 10–20 sec ruk kar dekhein ③ Chrome/Edge latest version ④ Pehle se installed hai to Chrome menu me "Open in app" milega |
| App install hui par **purana design** | App window band kariye → dobara kholiye. Ya andar `Ctrl + R`. Server par `sw.js` ka version badalna (`rp-crm-v1` → `rp-crm-v2`) browser ko naya cache lene par majboor karta hai |
| App window me **login page** aa raha hai | Cookies clear hui hain — login kariye; session bana rahega |
| Install ke baad bhi address bar dikh raha | Aap browser tab me khol rahe hain. **Taskbar / Start Menu / home screen** wale icon se kholiye |
| iPhone par "Add to Home Screen" nahi mila | Safari use karein (Chrome iOS me nahi), private mode band karein |
| "Site cannot be installed: no matching service worker" | HTTPS nahi hai ya `sw.js` block ho raha hai — `https://domain/sw.js` browser me kholke check karein (code dikhna chahiye, 404 nahi) |
| Hostinger par install icon nahi | SSL active hai? hPanel → SSL → Force HTTPS. Phir `https://` URL se kholiye |
| App ka icon blank/grey | App band karke dobara kholein (icons cache ho rahe hote hain). Android Chrome me: Settings → Site settings → clear |

---

## 8. Light / Dark mode — jo problem fix hui

Pehle do dikkatein thi:

1. **Logo theme ke saath badal jata tha** — logo pehle text + CSS gradient se bana tha, isliye dark mode me shade alag lagta tha.
   ✅ **Ab fix:** logo ek hi `assets/img/brand.svg` image hai — **light aur dark dono me bilkul same**.
2. **Reload ke baad theme icon galat** — dark mode me reload karne par icon "moon" hi dikhta tha (theme dark hone ke bawajood), aur `theme-color` (browser/app ka upar ka colour) bhi nahi badalta tha.
   ✅ **Ab fix:** page load par hi icon sync hota hai (dark me **sun**, light me **moon**) aur `theme-color` bhi theme ke hisaab se update hota hai.

**Theme kahan se badlein:**
- App ke andar: topbar ka **☀️ / 🌙** button
- Login page aur public client form par: upar right corner ka **☀️ / 🌙** button
- Public form ka poora **dark mode** ab bana hua hai (pehle sirf light tha)

Setting browser me yaad rehti hai (per device). Pehli baar OS ki setting follow hoti hai.

---

## 9. Checklist — install ke waqt

- [ ] URL **`https://`** ya **`localhost`** hai (warna `tools/Create-Desktop-App.bat` use karein)
- [ ] Login ho chuka hai (install ke liye login zaroori nahi, par session ke liye better)
- [ ] Chrome/Edge latest version
- [ ] Install ke baad **taskbar / Start Menu / home screen** par pin kiya
- [ ] App window se kholke check kiya — URL bar nahi dikh raha
- [ ] Dark mode toggle karke dekha — logo same, icon sahi
- [ ] Phone par install karna hai to **HTTPS live URL** hai (LAN IP par nahi)
- [ ] Windows par shortcut wala tarika try kiya (`tools/Create-Desktop-App.bat`) agar install icon na mile

---

*Version: 1.7.0 · Detail technical notes: `README.md` → "Install as App" + Changelog*
