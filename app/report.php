<?php
// ===== Bảng công tháng (giống mẫu Excel của công ty) & đọc/ghi file .xlsx =====

const MARK_CODES = [
    'x' => ['Đi làm đủ ngày', 1],
    'N' => ['Nửa ngày', 0.5],
    'P' => ['Nghỉ phép', 1],
    'L' => ['Nghỉ lễ', 1],
    'K' => ['Nghỉ không lương', 0],
    'O' => ['Nghỉ ốm', 0],
];

/** Số giờ làm thực tế từ giờ vào/ra (trừ nghỉ trưa nếu làm trên 5 giờ). */
function worked_hours(string $in, string $out): float {
    $h = (strtotime($out) - strtotime($in)) / 3600;
    if ($h > 5) $h -= (float)setting('lunch_minutes') / 60;
    return max(0, $h);
}
function half_hours(float $h): float { return floor($h * 2 + 0.25) / 2; } // làm tròn 0,5 giờ

function fmt_num(float $n): string {
    return rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',');
}

/**
 * Trả về lưới công: days[d] = ['date', 'sun'], rows[] = user + cells[d] + tổng.
 * Mỗi ô: ['v' => hiển thị, 'val' => ngày công, 'part' => giờ lẻ, 'ot' => tăng ca, 'tip' => giờ vào/ra, 'mark' => ký hiệu tay]
 */
function month_grid(string $month): array {
    $std = max(1, (float)setting('std_hours'));
    $n = (int)date('t', strtotime("$month-01"));
    $today = date('Y-m-d');
    $days = [];
    for ($d = 1; $d <= $n; $d++) {
        $date = sprintf('%s-%02d', $month, $d);
        $days[$d] = ['date' => $date, 'sun' => date('w', strtotime($date)) === '0'];
    }

    $att = [];
    $st = db()->prepare("SELECT user_id, work_date,
            MIN(CASE WHEN type='in' THEN ts END) fi, MAX(CASE WHEN type='out' THEN ts END) lo
        FROM attendance WHERE substr(work_date,1,7)=? GROUP BY user_id, work_date");
    $st->execute([$month]);
    foreach ($st as $r) $att[$r['user_id']][(int)substr($r['work_date'], 8)] = $r;

    $marks = [];
    $st = db()->prepare('SELECT * FROM day_marks WHERE substr(work_date,1,7)=?');
    $st->execute([$month]);
    foreach ($st as $r) $marks[$r['user_id']][(int)substr($r['work_date'], 8)] = $r['code'];

    $users = db()->query("SELECT id, fullname, position FROM users WHERE active=1 ORDER BY id")->fetchAll();
    foreach ($users as &$u) {
        $u['cells'] = []; $u['days'] = $u['part'] = $u['ot'] = 0;
        foreach ($days as $d => $info) {
            $a = $att[$u['id']][$d] ?? null;
            $tip = $a ? trim(($a['fi'] ? 'Vào ' . substr($a['fi'], 11, 5) : '') . ' ' . ($a['lo'] ? 'Ra ' . substr($a['lo'], 11, 5) : '')) : '';
            $c = ['v' => '', 'val' => 0, 'part' => 0, 'ot' => 0, 'tip' => $tip, 'mark' => $marks[$u['id']][$d] ?? ''];
            if ($c['mark'] !== '') {
                $c['v'] = $c['mark']; $c['val'] = MARK_CODES[$c['mark']][1] ?? 0;
            } elseif ($a && $a['fi'] && $a['lo'] && $a['lo'] > $a['fi']) {
                $h = worked_hours($a['fi'], $a['lo']);
                if ($h >= $std - 0.25) {               // thiếu dưới 15 phút vẫn tính đủ ngày
                    $c['v'] = 'x'; $c['val'] = 1;
                    $ot = half_hours($h - $std);
                    if ($ot >= 1) $c['ot'] = $ot;
                } elseif (half_hours($h) > 0) {
                    $c['part'] = half_hours($h); $c['v'] = fmt_num($c['part']);
                }
            } elseif ($a) {
                // thiếu giờ vào hoặc giờ ra: tạm tính đủ ngày, chờ quản trị duyệt
                $c['v'] = $info['date'] === $today ? '…' : 'x?';
                $c['val'] = $info['date'] === $today ? 0 : 1;
            }
            $u['cells'][$d] = $c;
            $u['days'] += $c['val']; $u['part'] += $c['part']; $u['ot'] += $c['ot'];
        }
        $extra = floor($u['part'] / $std);
        $u['days_total'] = $u['days'] + $extra;       // Ngày làm TT
        $u['part_left'] = $u['part'] - $extra * $std;  // Giờ lẻ còn lại
    }
    return ['days' => $days, 'rows' => $users, 'std' => $std];
}

// ---------- Đọc .xlsx (lấy danh sách nhân viên từ file chấm công cũ) ----------

function xlsx_rows(string $bin): array {
    $tmp = tempnam(sys_get_temp_dir(), 'xl');
    file_put_contents($tmp, $bin);
    $z = new ZipArchive();
    if ($z->open($tmp) !== true) { unlink($tmp); throw new Exception('File Excel không đọc được.'); }
    $shared = [];
    if (($x = $z->getFromName('xl/sharedStrings.xml')) !== false) {
        $sx = simplexml_load_string($x);
        foreach ($sx->si as $si) {
            $t = isset($si->t) ? (string)$si->t : '';
            foreach ($si->r as $r) $t .= (string)$r->t;
            $shared[] = $t;
        }
    }
    $sheet = $z->getFromName('xl/worksheets/sheet1.xml');
    $z->close(); unlink($tmp);
    if ($sheet === false) throw new Exception('Không tìm thấy trang tính đầu tiên trong file Excel.');
    $rows = [];
    foreach (simplexml_load_string($sheet)->sheetData->row as $row) {
        $cells = [];
        foreach ($row->c as $c) {
            preg_match('/^([A-Z]+)/', (string)$c['r'], $m);
            $col = 0;
            foreach (str_split($m[1]) as $ch) $col = $col * 26 + ord($ch) - 64;
            $t = (string)$c['t'];
            $v = $t === 's' ? ($shared[(int)$c->v] ?? '') : ($t === 'inlineStr' ? (string)$c->is->t : (string)$c->v);
            $cells[$col - 1] = $v;
        }
        $rows[] = $cells;
    }
    return $rows;
}

/** Tìm dòng tiêu đề có "Họ tên"/"Họ và tên", trả về [Họ tên, Tên đăng nhập, Mật khẩu, Chức vụ]. */
function xlsx_people(string $bin): array {
    $rows = xlsx_rows($bin); $map = null; $out = [];
    foreach ($rows as $r) {
        if ($map === null) {
            foreach ($r as $i => $v) {
                $v = mb_strtolower(trim($v));
                if (preg_match('/^h[ọo]\s*(v[àa]\s*)?t[êe]n/u', $v)) $map['name'] = $i;
                elseif (preg_match('/ch[ứu]c\s*v[ụu]/u', $v)) $map['pos'] = $i;
                elseif (preg_match('/t[êe]n\s*đăng\s*nh[ậa]p|t[àa]i\s*kho[ảa]n|username/u', $v)) $map['user'] = $i;
                elseif (preg_match('/m[ậa]t\s*kh[ẩa]u|password/u', $v)) $map['pw'] = $i;
            }
            if ($map !== null && !isset($map['name'])) $map = null;
            continue;
        }
        $name = trim($r[$map['name']] ?? '');
        if ($name === '' || mb_strlen($name) > 60 || preg_match('/^k[ýy]\s*hi[ệe]u/iu', $name)) continue;
        $out[] = [$name, $r[$map['user'] ?? -1] ?? '', $r[$map['pw'] ?? -1] ?? '', $r[$map['pos'] ?? -1] ?? ''];
    }
    if ($map === null) throw new Exception('Không thấy cột "Họ tên" / "Họ và tên" trong file Excel.');
    return $out;
}

// ---------- Ghi .xlsx bảng công tháng ----------

function xl_col(int $i): string { // 0 → A
    $s = '';
    for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s;
    return $s;
}

function xlsx_month_report(string $month): string {
    $g = month_grid($month);
    $n = count($g['days']);
    [$y, $m] = explode('-', $month);
    $lastCol = 3 + $n + 5 - 1; // STT, Họ tên, Chức vụ, ngày..., 5 cột tổng
    $L = xl_col($lastCol);
    $esc = fn($s) => htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $rowsXml = ''; $r = 0;
    $cell = function (int $col, $v, int $style) use (&$r, $esc) {
        $ref = xl_col($col) . $r;
        if ($v === '' || $v === null) return "<c r=\"$ref\" s=\"$style\"/>";
        if (is_int($v) || is_float($v)) return "<c r=\"$ref\" s=\"$style\"><v>$v</v></c>";
        return "<c r=\"$ref\" s=\"$style\" t=\"inlineStr\"><is><t xml:space=\"preserve\">{$esc($v)}</t></is></c>";
    };
    $row = function (array $cells, float $ht = 0) use (&$r, &$rowsXml) {
        $rowsXml .= "<row r=\"$r\"" . ($ht ? " ht=\"$ht\" customHeight=\"1\"" : '') . '>' . implode('', $cells) . '</row>';
    };

    $info = array_filter([
        setting('company_tax') ? 'MST: ' . setting('company_tax') : '',
        setting('company_phone') ? 'ĐT: ' . setting('company_phone') : '',
    ]);
    $r = 1; $row([$cell(0, setting('company_name'), 1)], 22);
    $r = 2; $row([$cell(0, implode('   ·   ', $info), 6)]);
    $r = 3; $row([$cell(0, setting('company_address') ? 'Địa chỉ: ' . setting('company_address') : '', 6)]);
    $r = 4; $row([$cell(0, "BẢNG CHẤM CÔNG NHÂN VIÊN THÁNG " . (int)$m . " NĂM $y", 7)], 26);

    $r = 5; $h = [$cell(0, 'STT', 2), $cell(1, 'Họ và tên', 2), $cell(2, 'Chức vụ', 2)];
    foreach ($g['days'] as $d => $di) $h[] = $cell(2 + $d, $di['sun'] ? "$d\nCN" : (string)$d, $di['sun'] ? 5 : 2);
    foreach (['Số ngày công', 'Tổng giờ lẻ', 'Ngày làm TT', 'Giờ lẻ còn lại', 'Tăng ca (giờ)'] as $i => $t) $h[] = $cell(3 + $n + $i, $t, 2);
    $row($h, 32);

    foreach ($g['rows'] as $i => $u) {
        $r = 6 + $i;
        $c = [$cell(0, $i + 1, 3), $cell(1, $u['fullname'], 4), $cell(2, $u['position'], 4)];
        foreach ($g['days'] as $d => $di) {
            $v = $u['cells'][$d]['v'];
            if ($u['cells'][$d]['part']) $v = (float)$u['cells'][$d]['part'];
            $c[] = $cell(2 + $d, $v === '…' ? '' : $v, $di['sun'] ? 8 : 3);
        }
        foreach ([$u['days'], $u['part'], $u['days_total'], $u['part_left'], $u['ot']] as $k => $v) $c[] = $cell(3 + $n + $k, (float)$v, 3);
        $row($c);
    }
    $r = 6 + count($g['rows']) + 1;
    $row([$cell(0, 'Ký hiệu: x = đi làm đủ ngày · số = số giờ làm trong ngày (đủ ' . fmt_num($g['std']) . ' giờ quy đổi 1 ngày) · N = nửa ngày · K = nghỉ không lương · P = phép · L = lễ · O = ốm · ? = chờ duyệt', 6)]);
    $legendRow = $r;

    $cols = '<col min="1" max="1" width="5" customWidth="1"/><col min="2" max="2" width="26" customWidth="1"/>'
          . '<col min="3" max="3" width="13" customWidth="1"/>'
          . '<col min="4" max="' . (3 + $n) . '" width="4.2" customWidth="1"/>'
          . '<col min="' . (4 + $n) . '" max="' . ($lastCol + 1) . '" width="9" customWidth="1"/>';
    $merges = '';
    foreach ([1, 2, 3, 4, $legendRow] as $mr) $merges .= "<mergeCell ref=\"A$mr:$L$mr\"/>";
    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"><pane xSplit="3" ySplit="5" topLeftCell="D6" activePane="bottomRight" state="frozen"/></sheetView></sheetViews>'
        . "<cols>$cols</cols><sheetData>$rowsXml</sheetData>"
        . '<mergeCells count="5">' . $merges . '</mergeCells>'
        . '<pageMargins left="0.3" right="0.3" top="0.4" bottom="0.4" header="0.2" footer="0.2"/>'
        . '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>';

    $border = '<border><left style="thin"><color rgb="FF999999"/></left><right style="thin"><color rgb="FF999999"/></right><top style="thin"><color rgb="FF999999"/></top><bottom style="thin"><color rgb="FF999999"/></bottom><diagonal/></border>';
    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="4"><font><sz val="11"/><name val="Arial"/></font><font><b/><sz val="14"/><name val="Arial"/></font>'
        . '<font><b/><sz val="10"/><name val="Arial"/></font><font><i/><sz val="10"/><color rgb="FF555555"/><name val="Arial"/></font></fonts>'
        . '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFDCE6F1"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFFCE4D6"/></patternFill></fill></fills>'
        . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>' . $border . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="9">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'                                     // 0
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'                       // 1 tên công ty
        . '<xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>' // 2 tiêu đề cột
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 3 ô giữa
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>' // 4 ô trái
        . '<xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>' // 5 tiêu đề CN
        . '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>'                       // 6 dòng phụ
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 7 tiêu đề bảng
        . '<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 8 ô CN
        . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';

    $tmp = tempnam(sys_get_temp_dir(), 'xl');
    $z = new ZipArchive();
    $z->open($tmp, ZipArchive::OVERWRITE);
    $z->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
    $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="CHAMCONG" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $z->addFromString('xl/styles.xml', $styles);
    $z->addFromString('xl/worksheets/sheet1.xml', $sheet);
    $z->close();
    $bin = file_get_contents($tmp); unlink($tmp);
    return $bin;
}
