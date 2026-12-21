# Status Edit + Final Lock + Edit History — हिंदी गाइड

**RP Master CRM · v1.2.0**

---

## 1. क्या-क्या नया है (एक नज़र में)

| सुविधा | कहाँ मिलेगी | किसको |
|---|---|---|
| **Status / Remark Edit** | Client Profile → Remark History → हर entry पर **Edit** बटन | Admin + Editor |
| **Final status lock** | Client Profile (lock badge + बंद dropdown) | सबको दिखता है |
| **Edit History (mini card)** | Client Profile के right column में | सिर्फ Admin |
| **Edit History (पूरा page)** | Sidebar → Manage → **Edit History** | सिर्फ Admin |
| **Final status चुनना** | Settings → **Status Rules (Final / Locked)** | सिर्फ Admin |

---

## 2. Status Edit कैसे करें

1. **Clients** → किसी client पर click → उसका profile खुलेगा।
2. नीचे **Remark History** card में हर entry के साथ एक छोटा **✏️ Edit** बटन है।
3. Edit दबाने पर modal खुलेगा जिसमें पहले से भरे हुए आते हैं:
   - **Status** (dropdown)
   - **Date** + **Time**
   - **Remark** (text)
4. बदलाव करके **Save changes** दबाएँ।

**क्या असर पड़ेगा:**
- उस entry का status/remark/date/time update हो जाएगा।
- Client का **current status** अपने आप उसके *सबसे नए* remark से sync हो जाएगा (date → time → id के हिसाब से)।
- यह edit **Edit History** में दर्ज हो जाएगा — किसने, कब, क्या बदला।

> ⚠️ **User role** को Edit बटन नहीं दिखता (और server भी मना कर देता है) — User सिर्फ नया remark जोड़ सकता है, जैसा PDF में लिखा है।

---

## 3. Final (Completed) status — लॉक कैसे काम करता है

### नियम

- जिस entry का status **Completed** है, वह entry **पूरी तरह locked** है — status, remark, date, time कुछ भी बदला नहीं जा सकता। उस पर "🔒 Locked" badge दिखता है।
- जब client का current status **Completed** हो जाता है, तो profile पर **🔒 Final** badge आ जाता है और *Update Status* form में status dropdown की जगह बंद field दिखती है।
- उसके बाद आप सिर्फ **नया note** जोड़ सकते हैं — नया note अपने आप `Completed` status के साथ जुड़ेगा, client का status `Completed` ही रहेगा (चाहे कोई दूसरा status भेजने की कोशिश करे, server उसे नज़रअंदाज़ करता है)।
- **बाकी सारे status** (New, Cold, Warm, Hot, Prospect, Expected Closing, Closed, Active) हमेशा editable रहते हैं — जितनी बार चाहें बदलें।

### Final status बदलना (Admin)

Settings → **Status Rules (Final / Locked)** → dropdown से कोई और status चुनें → **Save Status Rules**।

मान लीजिए आपने `Closed` को final बना दिया:
- अब `Closed` वाली entries lock होंगी और client `Closed` होने पर status freeze हो जाएगा।
- पुरानी `Completed` entries फिर से editable हो जाएँगी (क्योंकि अब final नहीं है)।

> Default = **Completed**।

### Server-side सुरक्षा

Lock सिर्फ UI पर नहीं है। कोई browser से सीधे POST भेजकर status बदलने की कोशिश करे तो:

- Completed entry edit → **error flash**: `"Completed" status lock hai — ise edit ya change nahi kiya ja sakta.`
- Completed client पर दूसरा status → status जबरदस्ती `Completed` कर दिया जाता है, यानी बदलता नहीं।

---

## 4. Edit History — कहाँ देखें

### (a) Client Profile का mini card

Client profile के दाईं ओर नीचे **Edit History (Admin only)** card:
- आख़िरी 8 edit events
- हर event: किसने, कब, कौन-सी field, **पुराना → नया**
- नीचे **Full history →** लिंक से उस client की पूरी history

### (b) पूरा Edit History page

Sidebar → **Manage → Edit History**

- **चार stat cards:** Total Changes (field-level), आज के Edits, इस Month, कितने अलग Editors
- **Filters:** Type (Client details / Status-Remark / User account / Collection), Edited by (कौन सा user), From–To date, Search (client/field/value में)
- **हर row एक "save operation"** है — एक बार में जो fields बदलीं वो एक साथ दिखती हैं
- Pagination: 15 events per page

---

## 5. History में क्या-क्या record होता है

| कहाँ से | क्या record होता है |
|---|---|
| **Client add** | New Client (नाम + शहर, राज्य) |
| **Client edit** | Client Name, Company, Mobile, Email, State, City, Plan, Assigned To, Client User ID, Client Password (masked `••••••`) |
| **Status/Remark add** | Status बदला तो `पुराना → नया` |
| **Status/Remark edit** | Status, Remark, Remark Date, Remark Time |
| **User add/edit** | Username, Mobile, Email, User ID, Role, Password reset (`•••••• (reset)`) |
| **User delete** | Delete User |
| **Collection add** | New Collection (रकम + तारीख) |
| **Collection delete** | Delete Collection (रकम + तारीख) |
| **Client delete** | Delete Client |

**हर entry में:** किसने (user), कब (date + समय), कौन-सी field, पुराना मान, नया मान, और IP.

> Password कभी plain text में history में नहीं जाता — सिर्फ `••••••` दिखता है।

---

## 6. किसको क्या दिखता है

| | Admin | Editor | User |
|---|---|---|---|
| Status/Remark **Edit** बटन | ✅ | ✅ | ❌ |
| Client Profile का History card | ✅ | ❌ | ❌ |
| Manage → Edit History page | ✅ | ❌ (dashboard पर redirect) | ❌ |
| Settings → Status Rules | ✅ | ❌ | ❌ |

Editor/User History page खोलने की कोशिश करें (`index.php?page=history`) तो सीधे dashboard पर भेज दिया जाता है।

---

## 7. Database (तकनीकी)

नया table — `edit_logs`:

```sql
id, batch_id, entity_type, entity_id, entity_label, client_id,
field_name, old_value, new_value, changed_by, changed_at, ip
```

- `batch_id` — एक save operation की सारी field-rows को जोड़ता है
- `entity_type` — `client` / `remark` / `user` / `collection`
- `client_id` — client profile की history filter करने के लिए
- Table नया install होने पर अपने आप बन जाता है; पुराने install पर पहली बार use होते ही auto-create हो जाता है (`ensure_edit_logs()`) — कोई manual SQL नहीं चाहिए

**सिर्फ़ history clear करनी हो:**

```sql
DELETE FROM edit_logs;
```

**`settings` में नई row:**

```sql
-- final (locked) status — default Completed
INSERT INTO settings (key_name, value) VALUES ('final_status', 'Completed');
UPDATE settings SET value = 'Closed' WHERE key_name = 'final_status';
```

---

## 8. छोटे सवाल-जवाब

**Q. गलती से Completed लग गया, वापस कैसे करें?**
A. UI से नहीं — जानबूझकर ऐसा रखा गया है (PDF की requirement: एक बार final होने पर बदलाव नहीं)। ज़रूरत पड़े तो Admin phpMyAdmin से सुधार कर सकता है:

```sql
-- 1) latest remark ka status badlein
UPDATE client_remarks SET status = 'Warm'
WHERE client_id = 5 ORDER BY remark_date DESC, remark_time DESC, id DESC LIMIT 1;

-- 2) client ka current status bhi
UPDATE clients SET status = 'Warm' WHERE id = 5;
```

**Q. एक client के दो remark हैं — client का status कौन-सा दिखेगा?**
A. जो सबसे नया है (date → time → id)। यही नियम है, इसलिए पुराना remark edit करने से client का current status नहीं बदलता।

**Q. History delete हो सकती है?**
A. सिर्फ Database से (ऊपर SQL)। App में delete का कोई बटन नहीं है — यही audit trail का मक़सद है।

**Q. Client delete कर दिया, उसकी history?**
A. History बची रहती है (`client_id` के साथ), और Edit History page पर "Delete Client" entry दिखती है। Profile link उस client पर नहीं जाएगा।

---

## 9. 30 सेकंड का टेस्ट (खुद जाँच लें)

1. Clients → किसी client → **Add Status / Remark** → status `Warm` → Submit
2. उसी entry पर **Edit** → status `Hot` → Save → ✅ status बदला + History card में entry आई
3. **Add Status / Remark** → status `Completed` → Submit → ✅ profile पर 🔒 Final + dropdown बंद
4. अब उसी Completed entry पर Edit बटन **नहीं** दिखेगा (सिर्फ 🔒 Locked)
5. फिर नया note जोड़ें → ✅ flash: "Note add ho gaya. Status Completed final hai"
6. Sidebar → **Edit History** → ✅ सारे events filters के साथ
