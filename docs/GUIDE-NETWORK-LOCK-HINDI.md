# Network Lock — पूरी गाइड (हिंदी)

**RP Master CRM · Version 1.1.1**

यह गाइड बताती है कि CRM का **Network Lock** क्या है, इसे कैसे **चालू/बंद** करना है, और किसी नए network (ऑफिस / घर / नया Wi-Fi) पर जाने पर **allowed IP list कैसे बदलनी** है।

---

## 1. एक नज़र में (TL;DR)

| काम | कहाँ से | कैसे |
|---|---|---|
| Lock चालू / बंद करना | **Settings → General → Single Network Lock** | checkbox + Save General |
| Allowed network बदलना | उसी card में **Allowed IP prefixes** field | comma से अलग prefixes लिखें → Save General |
| अपना current IP देखना | उसी card के नीचे hint में | "Aapka current IP: …" |
| Lock लगने के बाद खुद को बाहर कर दिया? | **phpMyAdmin** | `UPDATE settings SET value='0' WHERE key_name='network_lock_enabled';` |
| Fresh install पर default set करना | `config.php` | `network_lock` block |

> **सबसे ज़रूरी बात:** Lock चालू करते समय CRM आपका **current IP अपने आप list में जोड़ देता है** (safety feature)। इसलिए गलत prefix लिखने पर भी आप बाहर नहीं फँसते — पर बाकी staff तुरंत ब्लॉक हो सकते हैं, इसलिए पहले पूरी list तैयार करें, फिर Save करें।

---

## 2. Network Lock क्या है और कैसे काम करता है

- यह एक **server-side IP check** है। हर request पर CRM देखता है कि request किस IP से आई है।
- अगर वह IP **allowed prefixes** में से किसी से शुरू होता है → page खुलता है।
- अगर नहीं → **403 "Unknown Error"** page दिखता है (code: `ERR_NETWORK_NOT_ALLOWED`), साथ में ब्लॉक हुआ IP भी दिखता है।
- यह check **हर जगह** लगता है — login page, dashboard, `api.php` (chat/heartbeat), और `setup.php` भी। यानी lock चालू होने पर बाहर के network से कोई भी page नहीं खुलेगा।
- ब्लॉक होने पर `storage/activity.log` में `network_blocked` entry बनती है (कौन सा IP, कब)।
- Sidebar के नीचे status दिखता है:
  - **Network lock active** → lock चालू है
  - **Network lock off (demo)** → lock बंद है
- Settings page सिर्फ **Admin** खोल सकता है (Editor/User को dashboard पर भेज दिया जाता है)।

**यह कैसे match करता है (technical):** simple string prefix match — `str_starts_with($ip, $prefix)`.
`::1` को `127.0.0.1` में बदल दिया जाता है, और `::ffff:192.168.1.5` जैसा mapped IPv6 साफ कर दिया जाता है। बाकी सब character-by-character तुलना है।

---

## 3. Setting कहाँ रहती है (priority समझ लें)

CRM दो settings use करता है:

| Key | Value | मतलब |
|---|---|---|
| `network_lock_enabled` | `1` / `0` | lock चालू या बंद |
| `network_allowed_prefixes` | `192.168.1.,10.,127.` | allowed IP prefixes, comma separated |

**Priority:**

1. **Database (`settings` table)** — अगर row मौजूद है तो यही value चलेगी। Settings page यहीं save करता है।
2. **`config.php`** — सिर्फ तब चलेगी जब DB में वह row **नहीं** है (यानी बिल्कुल नया install)।

इसका मतलब: **install के बाद `config.php` बदलने से lock बंद नहीं होगा**, क्योंकि DB की value ऊपर है। बाद में बदलना है तो Settings page या phpMyAdmin use करें (section 8/9)।

`config.php` में default:

```php
'network_lock' => [
    'enabled'          => false,
    'allowed_prefixes' => '192.168.,10.,172.16.,172.17.,172.18.,172.19.,172.2,127.,::1',
],
```

---

## 4. तरीका 1 — Settings page से lock चालू करना (recommended)

1. **Admin** account से login करें (`admin` / `Admin@123`).
2. Sidebar में नीचे **Settings** पर क्लिक करें।
3. **General** card खोलें — उसमें नीचे **"Single Network Lock"** section मिलेगा (नारंगी Wi-Fi icon के साथ)।
4. **"Network lock enable karein"** checkbox पर tick करें।
5. **"Allowed IP prefixes (comma separated)"** field में अपने networks लिखें।
   - नीचे hint में **"Aapka current IP: 103.21.58.44"** जैसा दिखेगा — यही आपका असली IP है।
   - उदाहरण: `103.21.58.,192.168.1.,127.`
6. नीचे दाईं ओर **Save General** बटन दबाएँ।
7. **Verify करें:**
   - Sidebar के नीचे **"Network lock active"** दिखने लगे।
   - उसी Wi-Fi से CRM पहले की तरह खुले।
   - **मोबाइल डेटा (hotspot)** से खोलकर देखें → **Unknown Error** page आना चाहिए, जिसमें `ERR_NETWORK_NOT_ALLOWED` और आपका मोबाइल IP लिखा हो।

> **Auto-safety:** अगर Save करते समय आपका current IP list में नहीं है, तो CRM आपका `/24` network (जैसे `103.21.58.`) अपने आप जोड़ देता है और warning flash दिखाता है — ताकि आप खुद बाहर न हो जाएँ।

---

## 5. सही IP prefix कैसे चुनें

Prefix का मतलब: **IP का शुरुआती हिस्सा**। जितना छोटा prefix, उतना बड़ा access।

| आप कहाँ से चलाते हैं | IP कैसा दिखेगा | Prefix जो डालें | नोट |
|---|---|---|---|
| XAMPP, उसी PC पर `localhost` | `127.0.0.1` | `127.` | हमेशा रखें |
| ऑफिस Wi-Fi, एक router | `192.168.1.37` | `192.168.1.` | सबसे सही — पूरा ऑफिस चलेगा |
| ऑफिस में कई subnets | `192.168.0.x`, `192.168.1.x` | `192.168.` | थोड़ा ढीला, पर सुविधाजनक |
| कॉर्पोरेट LAN | `10.24.5.11` | `10.` | बड़ा network |
| Docker / VM internal | `172.17.0.2` | `172.17.` | default list में पहले से है |
| Hostinger पर static public IP | `103.21.58.44` | `103.21.58.` | सिर्फ उस ऑफिस का बाहरी IP |
| सिर्फ एक ही मशीन को देना है | `103.21.58.44` | `103.21.58.44` | पूरा IP — सबसे सख़्त |
| दो ऑफिस | `103.21.58.44`, `49.36.12.7` | `103.21.58.,49.36.12.` | comma से अलग |
| IPv6 network | `2409:40d0:12ab::5` | `2409:40d0:` | IPv6 में भी prefix ही लगता है |

### ⚠️ इन गलतियों से बचें

| गलती | क्या होगा |
|---|---|
| `1.` या `0.` जैसा बहुत छोटा prefix | दुनिया भर के बहुत से IP खुल जाएँगे — lock बेकार |
| `192.168.1.37` (पूरा IP, जबकि router DHCP से बदलता है) | अगली बार IP बदलते ही आप ब्लॉक हो जाएँगे |
| list खाली छोड़ देना | lock चालू + list खाली = **सब बंद** (Settings auto-add इसे रोकता है) |
| `127.` हटा देना (XAMPP पर) | localhost से भी CRM नहीं खुलेगा |
| `http://` या space/नई line डालना | prefix match नहीं होगा — सिर्फ comma और IP अक्षर |

---

## 6. Network बदलने पर lock कैसे "change" करें

### A) नया Wi-Fi/ऑफिस जोड़ना (पुराना भी चालू रखना है)

1. Settings → Single Network Lock खोलें।
2. **Allowed IP prefixes** field में पुराने prefixes के आगे comma लगाकर नया जोड़ें:
   `192.168.1.,103.21.58.,127.`
3. **Save General** दबाएँ — बस, दोनों जगह से चलेगा।

### B) पुराना network हटाना (सिर्फ नया allow करना है)

1. नए network से CRM खोलें और Settings में जाएँ (या पुराने network से ही कर लें)।
2. Hint में दिख रहा current IP पढ़ें।
3. Field में सिर्फ नया prefix रखें, पुराना हटा दें → Save General।

### C) अस्थायी रूप से lock बंद करना (travel / किसी को बाहर से access देना है)

1. Settings → Single Network Lock।
2. **checkbox un-tick** करें → Save General।
3. Sidebar में **"Network lock off (demo)"** दिखेगा। दुनिया भर से खुलेगा — जितनी देर ज़रूरत हो उतनी देर ही रखें, फिर वापस ON कर दें।

### D) पूरा ऑफिस एक साथ (router बदल गया, नया subnet आ गया)

- नया subnet जोड़ें जैसे `10.0.5.` और पुराना हटा दें।
- अगर IP बार-बार बदलता है (Jio/Airtel fiber, PPPoE, dynamic IP) तो **पूरा IP न दें**, उसका subnet ही दें: `49.36.` वग़ैरह — या lock बंद रखें और असली सुरक्षा OTP + strong password पर छोड़ दें।

---

## 7. तरीका 2 — `config.php` से (सिर्फ fresh install के लिए)

नया installation करने से पहले `config.php` में:

```php
'network_lock' => [
    'enabled'          => true,                        // true = पहली बार install होते ही lock ON
    'allowed_prefixes' => '103.21.58.,192.168.1.,127.',
],
```

फिर `setup.php` से install करें — यही values DB में seed हो जाएँगी।

> पहले से चल रहे CRM पर सिर्फ `config.php` बदलने से कुछ नहीं होगा (DB value ऊपर है)। उसके लिए नीचे section 8 या 9 देखें।

अगर आप चाहते हैं कि `config.php` की value फिर से लागू हो, तो पहले DB की row हटाएँ:

```sql
DELETE FROM settings WHERE key_name IN ('network_lock_enabled','network_allowed_prefixes');
```

---

## 8. तरीका 3 — phpMyAdmin से बदलना / बंद करना

Settings page खुल नहीं रहा (lock की वजह से) — तो यही रास्ता है।

### Step 1 — database खोलें

- **Hostinger:** hPanel → Databases → phpMyAdmin → अपनी database (`uXXXXXX_rpcrm`) चुनें।
- **XAMPP:** `http://localhost/phpmyadmin` → left side में `rp_crm` चुनें।

### Step 2 — current value देखें

phpMyAdmin → **SQL** tab → यह चलाएँ:

```sql
SELECT * FROM settings WHERE key_name LIKE 'network%';
```

### Step 3 — lock बंद करें

```sql
UPDATE settings SET value = '0' WHERE key_name = 'network_lock_enabled';
```

### Step 4 — नया network जोड़ें

```sql
-- पुरानी list में नया prefix जोड़ना
UPDATE settings
SET value = CONCAT(value, ',103.21.58.')
WHERE key_name = 'network_allowed_prefixes';
```

या पूरी list एक बार में सेट करना:

```sql
UPDATE settings
SET value = '103.21.58.,192.168.1.,127.'
WHERE key_name = 'network_allowed_prefixes';
```

### Step 5 — verify

```sql
SELECT * FROM settings WHERE key_name LIKE 'network%';
```

Value बदली दिखे → browser में CRM refresh करें। **कोई restart की ज़रूरत नहीं** — हर request fresh value पढ़ता है।

### अगर row ही मौजूद न हो (बहुत पुराना install)

```sql
-- पहले UPDATE चलाएँ; अगर "0 rows affected" आए तो INSERT चलाएँ
INSERT INTO settings (key_name, value) VALUES ('network_lock_enabled', '0');

INSERT INTO settings (key_name, value) VALUES ('network_allowed_prefixes', '192.168.1.,127.');
```

### SQLite (XAMPP fallback / preview) में

- File: `storage/crm.sqlite`
- Tool: **DB Browser for SQLite** → `settings` table → row edit करें, या Execute SQL:

```sql
UPDATE settings SET value = '0' WHERE key_name = 'network_lock_enabled';
```

> ध्यान: MySQL में column का नाम **`key_name`** है (`key` reserved word है, इसलिए ऐसा रखा गया है)। `key` लिखने पर error आएगा।

---

## 9. खुद का access बंद हो गया — lockout recovery

अगर गलती से ऐसी list save हो गई जिसमें आपका IP नहीं है, और अब "Unknown Error" ही दिख रहा है:

| स्थिति | उपाय |
|---|---|
| **Hostinger / remote server** | hPanel → phpMyAdmin → section 8 की SQL चलाकर `network_lock_enabled = '0'` कर दें। तुरंत खुल जाएगा। |
| **XAMPP (अपना laptop)** | उसी PC से `http://localhost/phpmyadmin` खोलें — localhost पर lock लगा हो तो `127.` जोड़ें; वरना SQL से बंद करें। |
| **फिजिकल ऑफिस से** | जिस network में CRM server है, उसी Wi-Fi से खोलें — allowed prefix वही होगा। |
| **Unknown Error page पर IP दिख रहा है** | उसी IP का prefix phpMyAdmin से list में जोड़ दें, जैसे `CONCAT(value, ',49.36.12.')`। |
| **बिल्कुल भी DB access नहीं है** | hosting support से कहें कि `settings` table में `network_lock_enabled` को `0` कर दें — यह 1 minute का काम है। |

**भूलें नहीं:** lock बंद करने के बाद अपनी list सही करें, फिर दोबारा ON करें — वरना CRM हमेशा खुला रहेगा।

---

## 10. टेस्टिंग चेकलिस्ट (lock ON करने के बाद)

- [ ] Sidebar में **"Network lock active"** दिख रहा है
- [ ] ऑफिस Wi-Fi से login + dashboard खुल रहा है
- [ ] मोबाइल hotspot से खोलने पर **Unknown Error** page आ रहा है (`ERR_NETWORK_NOT_ALLOWED`)
- [ ] उस error page पर जो IP दिख रहा है, वही आपने किसी गलत जगह allow नहीं किया
- [ ] कोई दूसरा staff अपने system से login कर पा रहा है
- [ ] `storage/activity.log` में `network_blocked` entry बन रही है (block काम कर रहा है)
- [ ] chat/heartbeat जैसी API भी उसी नेटवर्क से काम कर रही है

---

## 11. आम समस्याएँ और समाधान

| समस्या | कारण | समाधान |
|---|---|---|
| सबको Unknown Error | Prefix गलत/अधूरा, या list खाली | phpMyAdmin में सही prefix डालें (section 8) |
| ऑफिस से किसी-किसी को ही खुलता है | अलग subnet (जैसे 2.4GHz vs 5GHz, या guest Wi-Fi) | दोनों prefixes जोड़ें: `192.168.1.,192.168.2.` |
| Hostinger पर सबका IP एक जैसा दिख रहा है | **Cloudflare/CDN proxy** — server को proxy का IP दिखता है | नीचे section 12 पढ़ें |
| Staff VPN चालू करते ही ब्लॉक | VPN बाहरी IP देता है | VPN बंद करें, या VPN का exit IP prefix जोड़ें |
| IP रोज़ बदलता है | Dynamic IP (fiber/broadband) | `/24` subnet prefix दें, या lock बंद रखें |
| localhost से भी नहीं खुलता | `127.` list में नहीं है | `127.` जोड़ें (XAMPP में ज़रूरी) |
| Save करते ही warning आई "auto add kar diya" | आपका IP list में नहीं था | यह safety है — warning पढ़ें, list में अपना network confirm करें |
| Error page पर IPv6 जैसा लंबा IP | IPv4 नहीं, IPv6 से आ रहा है | उसी IPv6 का prefix जोड़ें, जैसे `2409:40d0:` |
| Lock ON है पर बाहर से कुछ दिख रहा है | Browser cache | Incognito/हार्ड refresh से जाँचें |

---

## 12. Hostinger पर 3 ज़रूरी बातें

1. **Cloudflare proxy (orange cloud) ON है?**
   तब server को असली visitor IP नहीं, Cloudflare का IP मिलता है (क्योंकि CRM `REMOTE_ADDR` पढ़ता है, `X-Forwarded-For` नहीं)। ऐसे में:
   - या तो Cloudflare में domain को **DNS only (grey cloud)** कर दें,
   - या network lock का भरोसा छोड़कर `.htaccess` से IP allow/deny करें,
   - या lock बंद रखें और OTP + strong password + HTTPS पर निर्भर रहें।

2. **VPN / प्रॉक्सी** — staff अगर VPN चलाते हैं तो उनका IP बदल जाएगा और वे ब्लॉक होंगे। ऐसे में घर से काम करने वालों का VPN exit IP prefix list में जोड़ें।

3. **Dynamic public IP** — घर/छोटे ऑफिस का IP कुछ दिनों में बदल सकता है। दो रास्ते: subnet prefix (`49.36.`) रखें, या IP बदलने पर phpMyAdmin से update करें।

---

## 13. सुरक्षा नोट (ईमानदार बात)

Network lock का मक़सद **PDF की requirement पूरी करना और गलती से बाहरी लोगों को रोकना** है — यह bank-जैसी सुरक्षा नहीं है:

- IP address **spoof** हो सकता है, और उसी ऑफिस Wi-Fi पर बैठा कोई भी व्यक्ति अंदर आ सकता है।
- असली सुरक्षा ये तीन चीज़ें देती हैं: **OTP login (पहले से लगा है)**, **मज़बूत password**, और **HTTPS**।
- इसलिए recommendation: office network पर lock **ON** रखें, `demo_mode` **OFF**, `setup.php` deploy के बाद **delete** करें, और Admin का password बदल लें।

---

## 14. Quick reference card

```
लोकेशन:      Admin → Settings → General → "Single Network Lock"
चालू/बंद:     checkbox + Save General
IP देखें:     उसी card का hint (Aapka current IP)
Format:       192.168.1.,10.,127.   (comma separated prefixes, कोई space नहीं)
DB table:     settings  →  network_lock_enabled ('1'/'0')
                          network_allowed_prefixes (string)
Lock OFF SQL: UPDATE settings SET value='0' WHERE key_name='network_lock_enabled';
Prefix जोड़ें: UPDATE settings SET value=CONCAT(value, ',103.21.58.')
               WHERE key_name='network_allowed_prefixes';
Error page:   403 · "Unknown Error" · ERR_NETWORK_NOT_ALLOWED · <IP>
Log:          storage/activity.log  →  network_blocked
Default:      config.php → 'network_lock' => ['enabled'=>false, 'allowed_prefixes'=>...]
```

---

**ज़रूरत हो तो बदलें:** हर state/city की list `includes/locations.php` में है, और network से जुड़ी settings `settings` table + `config.php` में। किसी और चीज़ की गाइड चाहिए (जैसे SMTP/OTP setup, Hostinger deploy, या roles) तो बता दें।
