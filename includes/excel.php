<?php
/**
 * Excel (.xlsx) + CSV reader — composer-free, sirf PHP ke built-in
 * ZipArchive + SimpleXML par chalta hai (Hostinger / XAMPP dono me hota hai).
 *
 * Use: import clients jaisi bulk-file padhne ke liye.
 */
if (!defined('CRM_APP')) { exit('Direct access not allowed'); }

/** Engine available hai? (xlsx ke liye zip extension chahiye) */
function excel_can_read_xlsx(): bool
{
    return class_exists('ZipArchive') && function_exists('simplexml_load_string');
}

/* =========================================================
   CSV
   ========================================================= */

function import_detect_delimiter(string $firstLine): string
{
    $candidates = [',' => 0, ';' => 0, "\t" => 0, '|' => 0];
    foreach (array_keys($candidates) as $d) {
        $candidates[$d] = substr_count($firstLine, $d);
    }
    arsort($candidates);
    $best = array_key_first($candidates);
    return ($candidates[$best] > 0) ? $best : ',';
}

/**
 * @return array{0: array<int,array<int,string>>, 1: string|null}  [rows, error]
 */
function csv_read_rows(string $path, int $maxRows = 3000): array
{
    $fh = @fopen($path, 'r');
    if (!$fh) return [[], 'File khuli nahi ja saki.'];

    $rows = [];
    $first = fgets($fh);
    if ($first === false) { fclose($fh); return [[], 'File khaali hai.']; }
    $first = preg_replace('/^\xEF\xBB\xBF/', '', (string)$first); // UTF-8 BOM
    $delim = import_detect_delimiter($first);
    rewind($fh);

    $count = 0;
    while (($line = fgetcsv($fh, 0, $delim, '"', '\\')) !== false) {
        if ($line === [null] || $line === false) continue;
        $count++;
        if ($count > $maxRows + 1) { fclose($fh); return [$rows, 'File me ' . $maxRows . ' se zyada rows hain — file ko chhote hisso me import karein.']; }
        if ($count === 1) $line[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)($line[0] ?? ''));
        $rows[] = array_map(function ($v) { return trim((string)$v); }, $line);
    }
    fclose($fh);
    if (!$rows) return [[], 'File me koi row nahi mili.'];
    return [$rows, null];
}

/* =========================================================
   XLSX
   ========================================================= */

/** Cell reference (A1, BC12) se column index (0-based) nikalo */
function xlsx_col_index(string $ref): int
{
    $letters = preg_replace('/[^A-Z]/', '', strtoupper($ref));
    $n = 0;
    for ($i = 0, $len = strlen($letters); $i < $len; $i++) {
        $n = $n * 26 + (ord($letters[$i]) - 64);
    }
    return max(0, $n - 1);
}

/** Excel serial number → 'Y-m-d' (1900 date system) */
function excel_serial_to_date($value): ?string
{
    if (!is_numeric($value)) return null;
    $n = (float)$value;
    if ($n < 1 || $n > 2958465) return null;
    $ts = ($n - 25569) * 86400;              // 1970-01-01 se difference
    if ($n < 61) $ts -= 86400;               // Excel ka 1900 leap-year bug
    $dt = gmdate('Y-m-d', (int)round($ts));
    return $dt ?: null;
}

/** Excel serial fraction → 'H:i' */
function excel_serial_to_time($value): ?string
{
    if (!is_numeric($value)) return null;
    $n = (float)$value;
    $frac = $n - floor($n);
    if ($frac <= 0 && $n > 1) return null;   // pura number = date, time nahi
    $secs = (int)round($frac * 86400);
    if ($secs >= 86400) $secs = 86340;
    return gmdate('H:i', $secs);
}

/** Shared strings table padho */
function xlsx_shared_strings(ZipArchive $zip): array
{
    $out = [];
    $xml = $zip->getFromName('xl/sharedStrings.xml');
    if ($xml === false || $xml === '') return $out;
    $sx = @simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NOWARNING);
    if (!$sx) return $out;
    $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $items = $sx->children($ns);
    foreach ($items->si as $si) {
        $s = $si->children($ns);
        if (isset($s->t)) {
            $out[] = (string)$s->t;
        } else {
            $txt = '';
            foreach ($s->r as $r) {
                $rKids = $r->children($ns);
                $txt .= (string)$rKids->t;
            }
            $out[] = $txt;
        }
    }
    return $out;
}

/** Pehli worksheet ka zip path dhundo */
function xlsx_first_sheet_path(ZipArchive $zip): string
{
    $fallback = 'xl/worksheets/sheet1.xml';
    $wb = $zip->getFromName('xl/workbook.xml');
    $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
    if ($wb === false || $rels === false) return $fallback;

    $wbX = @simplexml_load_string($wb, 'SimpleXMLElement', LIBXML_NOWARNING);
    $relsX = @simplexml_load_string($rels, 'SimpleXMLElement', LIBXML_NOWARNING);
    if (!$wbX || !$relsX) return $fallback;

    $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $relNs = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $sheet = $wbX->children($ns)->sheets->sheet[0] ?? null;
    if (!$sheet) return $fallback;

    $rid = (string)$sheet->attributes($relNs)->id;
    foreach ($relsX->Relationship as $rel) {
        if ((string)$rel['Id'] === $rid) {
            $target = ltrim((string)$rel['Target'], '/');
            return str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
        }
    }
    return $fallback;
}

/**
 * @return array{0: array<int,array<int,string>>, 1: string|null}  [rows, error]
 */
function xlsx_read_rows(string $path, int $maxRows = 3000): array
{
    if (!excel_can_read_xlsx()) {
        return [[], 'Is server par XLSX padhne ki suvidha nahi hai (PHP zip extension off). CSV file use karein — Excel me "Save As → CSV UTF-8".'];
    }

    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        return [[], 'XLSX file khuli nahi ja saki (file corrupt ho sakti hai).'];
    }

    $shared = xlsx_shared_strings($zip);
    $sheetPath = xlsx_first_sheet_path($zip);
    $xml = $zip->getFromName($sheetPath);
    if ($xml === false) {
        $zip->close();
        return [[], 'XLSX ke andar sheet nahi mili.'];
    }
    $zip->close();

    $sx = @simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NOWARNING);
    if (!$sx) return [[], 'XLSX sheet padhi nahi ja saki.'];

    $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $sheet = $sx->children($ns);
    if (!isset($sheet->sheetData)) return [[], 'Sheet me data nahi mila.'];

    $rows = [];
    foreach ($sheet->sheetData->children($ns)->row as $row) {
        if (count($rows) > $maxRows) {
            return [$rows, 'File me ' . $maxRows . ' se zyada rows hain — chhote hisso me import karein.'];
        }
        $cells = [];
        $maxIdx = -1;
        $cellNodes = $row->children($ns)->c;
        if ($cellNodes === null) continue;   // khaali row
        foreach ($cellNodes as $c) {
            $attrs = $c->attributes();
            $ref  = (string)$attrs->r;
            $type = (string)$attrs->t;
            $idx  = $ref !== '' ? xlsx_col_index($ref) : $maxIdx + 1;
            $cKids = $c->children($ns);
            $val = '';
            if ($cKids === null) { $cells[$idx] = ''; if ($idx > $maxIdx) $maxIdx = $idx; continue; }

            if ($type === 's') {
                $si = (int)(string)$cKids->v;
                $val = $shared[$si] ?? '';
            } elseif ($type === 'inlineStr') {
                $is = $cKids->is;
                if ($is !== null) {
                    $isKids = $is->children($ns);
                    if ($isKids !== null && isset($isKids->t)) {
                        $val = (string)$isKids->t;
                    } elseif ($isKids !== null) {
                        // Rich text: <is><r><t>...</t></r>...</is>
                        $runs = $isKids->r;
                        if ($runs !== null) {
                            foreach ($runs as $r) {
                                $runKids = $r->children($ns);
                                if ($runKids !== null) $val .= (string)$runKids->t;
                            }
                        }
                    }
                }
            } elseif ($type === 'b') {
                $val = ((string)$cKids->v === '1') ? '1' : '0';
            } else {
                $val = (string)$cKids->v;
            }

            $cells[$idx] = trim($val);
            if ($idx > $maxIdx) $maxIdx = $idx;
        }

        $line = [];
        for ($i = 0; $i <= $maxIdx; $i++) {
            $line[] = $cells[$i] ?? '';
        }
        // Poori khaali row skip
        $joined = trim(implode('', $line));
        if ($joined === '') continue;
        $rows[] = $line;
    }

    if (!$rows) return [[], 'File me koi data row nahi mili.'];
    return [$rows, null];
}

/** Extension ke hisaab se padho */
function import_read_file(string $path, string $ext, int $maxRows = 3000): array
{
    $ext = strtolower($ext);
    if ($ext === 'xlsx' || $ext === 'xlsm') return xlsx_read_rows($path, $maxRows);
    if ($ext === 'csv' || $ext === 'txt') return csv_read_rows($path, $maxRows);
    if ($ext === 'xls') {
        return [[], 'Purani .xls file support nahi hai — Excel me "Save As → Excel Workbook (.xlsx)" ya "CSV UTF-8" karke upload karein.'];
    }
    return [[], 'Sirf .xlsx ya .csv file upload karein.'];
}

/* =========================================================
   Columns / header mapping
   ========================================================= */

/**
 * Import ki allowed columns. key => [label, required, aliases[], example, width]
 */
function import_columns(): array
{
    return [
        'client_name'   => ['label' => 'Client Name',      'required' => true,  'example' => 'Kunal Shah',            'aliases' => ['client name', 'client', 'name', 'client ka naam', 'naam', 'customer name']],
        'company_name'  => ['label' => 'Company',          'required' => false,  'example' => 'Shah Textiles Pvt Ltd',  'aliases' => ['company', 'company name', 'firm', 'firm name', 'business name', 'organization']],
        'mobile'        => ['label' => 'Mobile',           'required' => true,  'example' => '9876543210',             'aliases' => ['mobile', 'mobile number', 'mobile no', 'phone', 'phone number', 'contact', 'contact number', 'whatsapp']],
        'email'         => ['label' => 'Email',            'required' => false, 'example' => 'kunal@shahtextiles.com', 'aliases' => ['email', 'e mail', 'email id', 'mail', 'email address']],
        'state'         => ['label' => 'State',            'required' => false, 'example' => 'Gujarat',                'aliases' => ['state', 'rajya', 'state name']],
        'city'          => ['label' => 'City',             'required' => false,  'example' => 'Surat',                  'aliases' => ['city', 'shahar', 'city name', 'town']],
        'plan'          => ['label' => 'Plan',             'required' => false,  'example' => 'Growth Plan · ₹60,000 / year', 'aliases' => ['plan', 'package', 'plan details', 'service']],
        'assigned'      => ['label' => 'Assign To',        'required' => false, 'example' => 'amit.mehta',             'aliases' => ['assign to', 'assigned to', 'assigned user', 'user', 'sales person', 'executive', 'owner']],
        'status'        => ['label' => 'Status',           'required' => false, 'example' => 'Hot',                    'aliases' => ['status', 'client status', 'stage']],
        'remark_date'   => ['label' => 'Remark Date',      'required' => false, 'example' => '2026-11-01',             'aliases' => ['remark date', 'date', 'followup date', 'follow up date']],
        'remark_time'   => ['label' => 'Remark Time',      'required' => false, 'example' => '10:30 AM',               'aliases' => ['remark time', 'time', 'followup time']],
        'remark'        => ['label' => 'Remark',           'required' => false, 'example' => 'Pricing details bheji hain.', 'aliases' => ['remark', 'remarks', 'note', 'notes', 'comment', 'comments', 'feedback']],
        'portal_userid' => ['label' => 'Portal User ID',   'required' => false, 'example' => '',                       'aliases' => ['portal user id', 'portal userid', 'client user id', 'client login', 'login id']],
        'portal_pass'   => ['label' => 'Portal Password',  'required' => false, 'example' => '',                       'aliases' => ['portal password', 'client password', 'login password']],
    ];
}

/** Header text normalize */
function import_norm_header(string $h): string
{
    $h = strtolower(trim($h));
    $h = preg_replace('/[_.\-]+/', ' ', $h);
    $h = preg_replace('/[^a-z0-9 ]/', '', $h);
    $h = preg_replace('/\s+/', ' ', $h);
    return trim($h);
}

/**
 * Header row se [field => columnIndex] mapping banao.
 * @return array{map: array, unknown: array, missing: array}
 */
function import_map_headers(array $headerRow): array
{
    $cols = import_columns();
    $aliasToField = [];
    foreach ($cols as $field => $spec) {
        $aliasToField[import_norm_header($spec['label'])] = $field;
        $aliasToField[import_norm_header($field)] = $field;
        foreach ($spec['aliases'] as $a) {
            $aliasToField[import_norm_header($a)] = $field;
        }
    }

    $map = [];
    $unknown = [];
    foreach ($headerRow as $idx => $raw) {
        $key = import_norm_header((string)$raw);
        if ($key === '') continue;
        if (isset($aliasToField[$key])) {
            $field = $aliasToField[$key];
            if (!isset($map[$field])) $map[$field] = $idx;
        } else {
            $unknown[] = (string)$raw;
        }
    }

    $missing = [];
    foreach ($cols as $field => $spec) {
        if ($spec['required'] && !isset($map[$field])) $missing[] = $spec['label'];
    }

    return ['map' => $map, 'unknown' => $unknown, 'missing' => $missing];
}


/* =========================================================
   Import helpers (parsing side — DB-free)
   ========================================================= */

/** Text saaf karo: control chars, extra spaces, newlines */
function import_clean($v): string
{
    $v = (string)$v;
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $v);
    $v = str_replace(["\r", "\n", "\t"], ' ', $v);
    $v = preg_replace('/\s+/u', ' ', $v);
    return trim($v);
}

/** +91 98765-43210 / 09876543210 / 9.8765E+9 → 9876543210 */
function import_norm_mobile(string $v): string
{
    $v = trim($v);
    if (preg_match('/^[\d.]+e\+?\d+$/i', $v)) {
        $v = number_format((float)$v, 0, '', '');
    }
    $digits = preg_replace('/\D/', '', $v);
    if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
        $digits = substr($digits, 2);
    } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
        $digits = substr($digits, 1);
    }
    return $digits;
}

/** Date: 2026-11-01 / 01-11-2026 / 1/11/26 / Excel serial */
function import_parse_date(string $v): ?string
{
    $v = trim($v);
    if ($v === '') return null;
    if (is_numeric($v) && (float)$v > 1000) {
        return excel_serial_to_date((float)$v);
    }
    $v = str_replace(['.', '/'], '-', $v);

    // 2026-11-01 / 2026-11-01 10:30
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $v, $m)) {
        if (checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
        }
    }
    // 01-11-2026 / 1-11-26 / 11-01-2026 (dd-mm ya mm-dd)
    if (preg_match('/^(\d{1,2})-(\d{1,2})-(\d{2,4})/', $v, $m)) {
        $y = (int)$m[3];
        if ($y < 100) $y += 2000;
        $d = (int)$m[1];
        $mo = (int)$m[2];
        if ($mo > 12 && $d <= 12) { $tmp = $d; $d = $mo; $mo = $tmp; }
        if (checkdate($mo, $d, $y)) {
            return sprintf('%04d-%02d-%02d', $y, $mo, $d);
        }
    }
    // 1 Nov 2026 / Nov 1, 2026
    $ts = strtotime($v);
    return $ts ? date('Y-m-d', $ts) : null;
}

/** Time: 10:30 / 10:30 AM / 6.45 pm / Excel fraction */
function import_parse_time(string $v): ?string
{
    $v = trim($v);
    if ($v === '') return null;
    if (is_numeric($v) && (float)$v < 2) {
        $t = excel_serial_to_time((float)$v);
        if ($t) return $t;
    }
    if (preg_match('/^(\d{1,2})[:.](\d{2})(?::\d{2})?\s*([ap]\.?m\.?)?$/i', $v, $m)) {
        $h = (int)$m[1];
        $min = (int)$m[2];
        $ampm = strtolower(preg_replace('/[^apm]/i', '', $m[3] ?? ''));
        if ($ampm === 'pm' && $h < 12) $h += 12;
        if ($ampm === 'am' && $h === 12) $h = 0;
        if ($h >= 0 && $h < 24 && $min >= 0 && $min < 60) {
            return sprintf('%02d:%02d', $h, $min);
        }
    }
    $ts = strtotime('1970-01-01 ' . $v);
    return $ts ? date('H:i', $ts) : null;
}

/** Header row dhundo — sheet me title rows ho sakti hain */
function import_find_header_row(array $rows): ?int
{
    $tokens = ['client name', 'client', 'name', 'company', 'company name', 'mobile', 'mobile number', 'phone',
        'email', 'state', 'city', 'plan', 'status', 'remark', 'note', 'remarks'];
    $limit = min(count($rows), 8);
    for ($i = 0; $i < $limit; $i++) {
        $hits = 0;
        foreach ($rows[$i] as $cell) {
            if (in_array(import_norm_header(import_clean($cell)), $tokens, true)) $hits++;
        }
        if ($hits >= 3) return $i;
    }
    return count($rows) ? 0 : null;
}
