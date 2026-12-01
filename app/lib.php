<?php
require __DIR__ . '/config.php';
date_default_timezone_set(TIMEZONE);
ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');
session_name('CHAMCONG');
session_set_cookie_params(['lifetime' => 60 * 60 * 24 * 30, 'samesite' => 'Lax',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https']);
session_start();

function db(): PDO {
    static $pdo;
    if ($pdo) return $pdo;
    if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0770, true);
    $pdo = new PDO('sqlite:' . DATA_DIR . '/chamcong.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON;');
    $pdo->exec('CREATE TABLE IF NOT EXISTS users(
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT UNIQUE NOT NULL,
        fullname TEXT NOT NULL,
        password TEXT NOT NULL,
        role TEXT NOT NULL DEFAULT "staff",
        active INTEGER NOT NULL DEFAULT 1,
        created_at TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS attendance(
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL REFERENCES users(id),
        type TEXT NOT NULL,            -- in | out
        ts TEXT NOT NULL,              -- Y-m-d H:i:s (giờ server)
        work_date TEXT NOT NULL,       -- Y-m-d
        lat REAL, lng REAL, accuracy REAL, distance REAL,
        ip TEXT, user_agent TEXT, note TEXT)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_att_user_date ON attendance(user_id, work_date)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY, v TEXT)');
    // Ký hiệu ngày do quản trị ghi (P phép, K không lương, L lễ, O ốm, N nửa ngày, x đủ ngày)
    $pdo->exec('CREATE TABLE IF NOT EXISTS day_marks(
        user_id INTEGER NOT NULL REFERENCES users(id),
        work_date TEXT NOT NULL,
        code TEXT NOT NULL,
        PRIMARY KEY(user_id, work_date))');
    $cols = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
    if (!in_array('position', $cols)) $pdo->exec("ALTER TABLE users ADD COLUMN position TEXT NOT NULL DEFAULT ''");
    return $pdo;
}

function setting(string $k) {
    $defaults = ['company_name' => DEFAULT_COMPANY_NAME, 'lat' => DEFAULT_LAT, 'lng' => DEFAULT_LNG,
                 'radius' => DEFAULT_RADIUS, 'max_accuracy' => DEFAULT_MAX_ACCURACY,
                 'company_tax' => '', 'company_phone' => '', 'company_address' => '',
                 'std_hours' => 8, 'lunch_minutes' => 60];
    $st = db()->prepare('SELECT v FROM settings WHERE k=?');
    $st->execute([$k]);
    $v = $st->fetchColumn();
    return $v === false ? ($defaults[$k] ?? null) : $v;
}
function set_setting(string $k, $v): void {
    db()->prepare('INSERT INTO settings(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v')->execute([$k, (string)$v]);
}

function current_user(): ?array {
    if (empty($_SESSION['uid'])) return null;
    $st = db()->prepare('SELECT * FROM users WHERE id=? AND active=1');
    $st->execute([$_SESSION['uid']]);
    return $st->fetch() ?: null;
}
function require_login(): array {
    $u = current_user();
    if (!$u) { header('Location: index.php'); exit; }
    return $u;
}
function require_admin(): array {
    $u = require_login();
    if ($u['role'] !== 'admin') { http_response_code(403); exit('Không có quyền.'); }
    return $u;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function check_csrf(): void {
    $t = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    if (!hash_equals($_SESSION['csrf'] ?? '', $t)) { http_response_code(400); exit('Phiên không hợp lệ, hãy tải lại trang.'); }
}
// IP thật của nhân viên khi chạy sau reverse proxy (chỉ dùng để ghi log)
function client_ip(): string {
    $f = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    return $f !== '' ? trim(explode(',', $f)[0]) : ($_SERVER['REMOTE_ADDR'] ?? '');
}
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// Khoảng cách giữa 2 toạ độ (mét) – công thức Haversine
function distance_m(float $lat1, float $lng1, float $lat2, float $lng2): float {
    $R = 6371000;
    $dLat = deg2rad($lat2 - $lat1); $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return 2 * $R * asin(min(1, sqrt($a)));
}

function page_head(string $title): void { ?>
<!doctype html><html lang="vi"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#1565c0">
<title><?= e($title) ?></title><link rel="stylesheet" href="assets/style.css?v=3">
<link rel="manifest" href="manifest.webmanifest">
<link rel="icon" href="assets/icon-192.png">
<link rel="apple-touch-icon" href="assets/apple-touch-icon.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Chấm công">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<script>if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js').catch(() => {});</script>
</head><body>
<?php }

// Bỏ dấu tiếng Việt → tên đăng nhập: "Nguyễn Văn An" → "nguyenvanan"
function slug_username(string $name): string {
    $map = ['a' => 'àáạảãâầấậẩẫăằắặẳẵ', 'e' => 'èéẹẻẽêềếệểễ', 'i' => 'ìíịỉĩ', 'o' => 'òóọỏõôồốộổỗơờớợởỡ',
            'u' => 'ùúụủũưừứựửữ', 'y' => 'ỳýỵỷỹ', 'd' => 'đ'];
    $s = mb_strtolower($name, 'UTF-8');
    foreach ($map as $to => $chars) $s = str_replace(mb_str_split($chars), $to, $s);
    return preg_replace('/[^a-z0-9]/', '', $s);
}

// Nhập nhân viên từ nội dung CSV (dấu phân cách , ; hoặc tab)
function import_users(string $csv, string $defaultPw): array {
    if (str_starts_with($csv, "PK")) return import_rows(xlsx_people($csv), $defaultPw);
    $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
    if (!mb_check_encoding($csv, 'UTF-8')) $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1258,Windows-1252');
    $lines = preg_split('/\r\n|\r|\n/', trim($csv));
    $first = $lines[0] ?? '';
    $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : (str_contains($first, "\t") ? "\t" : ',');
    $rows = [];
    foreach ($lines as $i => $line) {
        $c = array_map('trim', str_getcsv($line, $delim, '"', ''));
        if ($i === 0 && preg_match('/h[ọo]\s*(v[àa]\s*)?t[êe]n|name/iu', $c[0] ?? '')) continue; // dòng tiêu đề
        $rows[] = $c;
    }
    return import_rows($rows, $defaultPw);
}

// $rows: mỗi dòng [Họ tên, Tên đăng nhập, Mật khẩu, Chức vụ]
function import_rows(array $rows, string $defaultPw): array {
    $names = [];
    foreach (db()->query('SELECT fullname FROM users') as $u) $names[mb_strtolower(trim($u['fullname']))] = 1;
    $exists = db()->prepare('SELECT 1 FROM users WHERE username=?');
    $ins = db()->prepare('INSERT INTO users(username,fullname,password,role,created_at,position) VALUES(?,?,?,?,?,?)');
    $added = $skipped = 0; $created = [];
    foreach ($rows as $c) {
        $c = array_map(fn($v) => trim((string)$v), $c);
        $full = trim(preg_replace('/\s*\(.*?\)\s*$/u', '', $c[0] ?? '')); // bỏ ghi chú "(tự động)"
        $user = mb_strtolower($c[1] ?? ''); $pw = $c[2] ?? ''; $pos = $c[3] ?? '';
        if ($full === '' && $user === '') { $skipped++; continue; }
        if ($user === '' && isset($names[mb_strtolower($full)])) { $skipped++; continue; } // đã có người cùng họ tên
        $auto = $user === '';
        if ($auto) {
            $base = slug_username($full) ?: 'nv'; $user = $base;
            for ($n = 2; (function () use ($exists, $user) { $exists->execute([$user]); return $exists->fetchColumn(); })(); $n++) $user = $base . $n;
        } else {
            $exists->execute([$user]);
            if ($exists->fetchColumn()) { $skipped++; continue; }
        }
        $ins->execute([$user, $full ?: $user, password_hash(strlen($pw) >= 6 ? $pw : $defaultPw, PASSWORD_DEFAULT), 'staff', date('Y-m-d H:i:s'), $pos]);
        $names[mb_strtolower($full)] = 1;
        $added++; if ($auto) $created[] = "$full → $user";
    }
    return ['added' => $added, 'skipped' => $skipped, 'created' => $created];
}
require __DIR__ . '/report.php';
