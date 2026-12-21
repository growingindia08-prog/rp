# GUIDE — Bulk Client Import (Excel / CSV) — Hindi

> **Kya karta hai:** ek hi baar me **bahut saare clients** add karna — Excel (.xlsx) ya CSV file se.
> Har row pehle **preview** me check hoti hai, phir confirm karne par clients ban jaate hain.

**Kahan milega:** Sidebar → **Bulk Import** (Admin aur Editor ke liye) · ya Clients page par **Bulk Import** button.

---

## 1. 60-second flow

```
1. Bulk Import kholein
2. "Excel Template (.xlsx) download karein" dabayein
3. Excel me apna data bharein (sample rows delete kar dein) — **sirf naam + mobile kaafi hai**
4. File save karein → app me upload → "Upload & Preview"
5. Preview me har row ka result dekhein (Ready / Duplicate / Error)
6. "N clients import karein" dabayein — bas!
```

---

## 2. Excel ka format (columns)

Pehli row me **column names** — uske neeche har row me ek client.

> **Sirf 2 columns zaroori hain — Client Name aur Mobile.** Baaki sab khaali chhod sakte hain
> (Company, Email, State, City, Plan, Assign, Status, Remark…). Aadhi details wali file bhi upload ho jayegi.

| Column | Zaroori? | Example | Rule |
|---|---|---|---|
| **Client Name** | ✅ **Required** | `Kunal Shah` | Sirf alphabets, space, dot, apostrophe. 2–80 characters. Numbers allowed nahi |
| **Mobile** | ✅ **Required** | `9876543210` | 10 digit, 6–9 se shuru. `+91`, `0`, space, dash apne aap hat jaate hain |
| Company | Optional | `Shah Textiles Pvt Ltd` | Firm/company ka naam |
| Email | Optional | `kunal@shahtextiles.com` | Diya ho to valid email hona chahiye |
| State | Optional | `Gujarat` | App ke 34 states me se. **Khaali chhodein to City se auto-detect ho jata hai** |
| City | Optional | `Surat` | Us state ki allowed city (app ki fixed list). Khaali chhodne par koi error nahi |
| Plan | Optional | `Growth Plan · ₹60,000 / year` | Free text |
| Assign To | Optional | `amit.mehta` | User ID ya naam. Khaali = aapko assign |
| Status | Optional | `Hot` | New / Cold / Warm / Hot / Prospect / Expected Closing / Closed / Active / Completed. Khaali = `New` |
| Remark Date | Optional | `2026-11-01` | `YYYY-MM-DD` ya `DD-MM-YYYY`. Khaali = aaj |
| Remark Time | Optional | `10:30 AM` | `10:30 AM` / `6.45 pm` / `18:45`. Khaali = abhi |
| Remark | Optional | `Pricing bheji hai` | Khaali = default note |
| Portal User ID | Optional | `kunal1` | Diya to **Portal Password bhi** dena hoga + unique hona chahiye |
| Portal Password | Optional | `pass1234` | Min 4 characters |

**Column ka order kuch bhi rakh sakte hain** — app header ke naam padh kar pehchanta hai.
Kuch aur naam bhi chalte hain: `Phone` = Mobile, `Note` / `Remarks` = Remark, `Package` = Plan, `Sales Person` = Assign To.
Jo columns app nahi pehchanta, wo **ignore** kar diye jaate hain (preview me list dikh jati hai).

> ⚠️ **Completed** status import karna ho to dhyan dein — Completed **final lock** hai, import ke baad wo status kabhi change nahi hoga.

---

## 3. Template file

Do versions milte hain (dono app se download hote hain):

| File | Kab use karein |
|---|---|
| **RP-CRM-Clients-Import-Template.xlsx** | Normal case. Header colored, State/Status/Plan me **dropdown**, 3 sample rows, aur alag sheet **"Kaise bharein (Hindi)"** |
| **RP-CRM-Clients-Import-Template.csv** | Excel nahi kholna, ya server par `zip` extension off ho |

Template me 3 sample rows hain — **unhe delete kar dein**, apna data bharein.

---

## 4. Preview ke 3 results

| Badge | Matlab | Kya hota hai |
|---|---|---|
| 🟢 **Ready** | Sab sahi | Import par ye client ban jayega |
| 🟡 **Duplicate** | Mobile ya Portal User ID **pehle se** database me hai (ya isi file me dobara aaya hai) | Skip — error nahi. Purana client chhua nahi jata |
| 🔴 **Error** | Kuch galat hai (naam me number, galat city, mobile 10 digit ka nahi…) | Skip. Reason row ke saamne likha hota hai |

Filter buttons: **All / Ready / Duplicate / Errors** — sirf ek type dekh sakte hain.

**Agar 0 ready ho** to import button band rehta hai — pehle errors theek karein.

> **Partial import allowed hai:** 100 rows me se 95 sahi aur 5 galat → 95 add ho jayengi, 5 skip.
> Baad me sirf wahi 5 rows wali Excel banakar dobara upload kar dein.

---

## 5. Import ke baad

- Har client ke saath ek **status remark** banta hai (Remark / Remark Date / Remark Time jo file me the)
- **Edit History** me entry: "New Client" + **"Source: Bulk import · aapki-file.xlsx"**
- **Report (.csv) download** — har row ka final result + reason (Excel me khol sakte hain)
- Error aur duplicate rows ki list screen par alag-alag dikh jati hai

---

## 6. Roles (kaun kar sakta hai)

| Role | Bulk Import | Assign To |
|---|---|---|
| **Admin** | ✅ | kisi bhi user ko |
| **Editor** | ✅ | **sirf khud ko** (file me dusra naam ho to preview me note dikhta hai aur client aapko assign hota hai) |
| **User** | ❌ (sirf manual Add Client) | — |

---

## 7. Limits

- File size: **8 MB** tak
- Rows: ek baar me **2000** tak
- Zyada ho to file ko 2–3 hisso me baant kar import karein

---

## 8. Common errors aur fix

| Preview me message | Fix |
|---|---|
| `Ye zaroori columns missing hain: Mobile, City, Plan` | Header row ke naam template wale rakhein — `Client Name`, `Company`, `Mobile`, `City`, `Plan` |
| `Client Name me sirf alphabets... allowed hain` | Naam se numbers/symbols hata dein (jaise `Rahul 2` → `Rahul`) |
| `Mobile "123" valid nahi — 10 digit, 6-9 se shuru` | Poora 10 digit mobile daalein (6,7,8,9 se shuru) |
| `City "Nowhere" Gujarat me nahi aati. Allowed: …` | Ya to sahi city daalein (list message me hi dikh jati hai) **ya City khaali chhod dein** — mandatory nahi hai |
| `State "XYZ" list me nahi hai` | State khaali chhod dein (City se auto-detect) ya sahi state likhein |
| `Assign To "nobody" ka koi user nahi mila` | Users page se sahi **User ID** copy karein (jaise `amit.mehta`) |
| `Portal User ID aur Password dono bharein` | Dono bharein, ya dono khaali chhod dein |
| `Email "abc" valid nahi hai` | Khaali chhod dein ya sahi email daalein |
| `Purani .xls file support nahi hai` | Excel me **Save As → Excel Workbook (.xlsx)** |
| `Is server par XLSX padhne ki suvidha nahi hai` | PHP `zip` extension off hai → support se on karwayein, ya **CSV UTF-8** me save karke upload karein |
| `File me header ke alawa koi data row nahi mili` | Data rows add karein (sample rows delete karne ke baad apna data bharein) |

---

## 9. Aadhi-adhoori details wali file (bilkul allowed)

Sirf itni file bhi chalegi:

| Client Name | Mobile |
|---|---|
| Kunal Shah | 9876543210 |
| Meera Desai | 9825012345 |

Import ke baad client "Details pending" ke saath ban jayega — Company/City/Plan baad me **Edit Client** se bhar sakte hain.

---

## 10. Excel tips (data jaldi bharne ke liye)

- **Mobile column ko Text format** me rakhein (cell select → Format → Text), warna Excel `9.87E+09` bana deta hai — app use bhi sambhal leta hai, par Text safer hai
- Ek hi formula se Plan bhar sakte hain: pehli cell me likhein, neeche drag kar dein
- **Duplicate rows** ki chinta na karein — app khud skip kar dega, double entry nahi hogi
- File bharte waqt hi **Status khaali** chhod dein — sab `New` se start honge, baad me CRM me pipeline update karte rahein
- Sabse safe tarika: **20–25 rows** pehle import karke check kar lein, phir poori file

---

## 11. 30-second test script

1. Bulk Import → **Excel Template** download
2. Template me sample rows rakhein (3 rows) → upload → **3 Ready** dikhna chahiye
3. Import karein → "3 clients import ho gaye"
4. Clients page → wo 3 clients dikhne chahiye, status New/Hot/Warm
5. Wahi file dobara upload karein → **3 Duplicate** (dobara add nahi hote) ✅
6. Edit History kholein → 3 entries "Bulk import · …" source ke saath
