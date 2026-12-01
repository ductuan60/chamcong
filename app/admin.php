<?php
require __DIR__ . '/lib.php';
$me = require_admin();
$tab = $_GET['tab'] ?? 'report';
$month = preg_match('/^\d{4}-\d{2}$/', $_GET['month'] ?? '') ? $_GET['month'] : date('Y-m');
$uid = (int)($_GET['uid'] ?? 0);
$flash = '';

// ---------- Xử lý POST ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = $_POST['action'] ?? '';
    try {
        if ($a === 'settings') {
            $lat = (float)$_POST['lat']; $lng = (float)$_POST['lng'];
            if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) throw new Exception('Toạ độ không hợp lệ.');
            set_setting('company_name', trim($_POST['company_name']));
            set_setting('lat', $lat); set_setting('lng', $lng);
            set_setting('radius', max(20, min(5000, (int)$_POST['radius'])));
            set_setting('max_accuracy', max(10, min(1000, (int)$_POST['max_accuracy'])));
            $flash = 'Đã lưu cài đặt.';
        } elseif ($a === 'add_user') {
            $un = trim($_POST['username']); $pw = $_POST['password'];
            if ($un === '' || strlen($pw) < 6) throw new Exception('Tên đăng nhập bắt buộc, mật khẩu ≥ 6 ký tự.');
            db()->prepare('INSERT INTO users(username,fullname,password,role,created_at) VALUES(?,?,?,?,?)')
                ->execute([$un, trim($_POST['fullname']) ?: $un, password_hash($pw, PASSWORD_DEFAULT),
                           $_POST['role'] === 'admin' ? 'admin' : 'staff', date('Y-m-d H:i:s')]);
            $flash = 'Đã thêm nhân viên.';
        } elseif ($a === 'import_csv') {
            $defPw = $_POST['default_password'] ?? '';
            if (strlen($defPw) < 6) throw new Exception('Mật khẩu mặc định ≥ 6 ký tự.');
            if (empty($_FILES['csv']['tmp_name']) || !is_uploaded_file($_FILES['csv']['tmp_name'])) throw new Exception('Chưa chọn file.');
            $r = import_users(file_get_contents($_FILES['csv']['tmp_name']), $defPw);
            $flash = "Đã nhập {$r['added']} nhân viên, bỏ qua {$r['skipped']} dòng (trống hoặc trùng tài khoản)."
                   . ($r['created'] ? ' Tài khoản tự tạo: ' . implode(', ', $r['created']) . '.' : '');
        } elseif ($a === 'reset_pw') {
            if (strlen($_POST['password']) < 6) throw new Exception('Mật khẩu ≥ 6 ký tự.');
            db()->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($_POST['password'], PASSWORD_DEFAULT), (int)$_POST['id']]);
            $flash = 'Đã đổi mật khẩu.';
        } elseif ($a === 'toggle') {
            if ((int)$_POST['id'] === (int)$me['id']) throw new Exception('Không thể khoá chính mình.');
            db()->prepare('UPDATE users SET active=1-active WHERE id=?')->execute([(int)$_POST['id']]);
            $flash = 'Đã cập nhật trạng thái.';
        } elseif ($a === 'manual') {
            // Quản trị chấm bổ sung (quên chấm, mất sóng…)
            $ts = str_replace('T', ' ', $_POST['ts']);
            if (!strtotime($ts)) throw new Exception('Thời gian không hợp lệ.');
            $ts = date('Y-m-d H:i:s', strtotime($ts));
            db()->prepare('INSERT INTO attendance(user_id,type,ts,work_date,note) VALUES(?,?,?,?,?)')
                ->execute([(int)$_POST['id'], $_POST['type'] === 'out' ? 'out' : 'in', $ts, substr($ts, 0, 10),
                           'Bổ sung bởi ' . $me['username'] . ': ' . trim($_POST['note'])]);
            $flash = 'Đã thêm bản ghi bổ sung.';
        } elseif ($a === 'del_log') {
            db()->prepare('DELETE FROM attendance WHERE id=?')->execute([(int)$_POST['id']]);
            $flash = 'Đã xoá bản ghi.';
        }
    } catch (PDOException $ex) {
        $flash = str_contains($ex->getMessage(), 'UNIQUE') ? 'Tên đăng nhập đã tồn tại.' : 'Lỗi CSDL: ' . $ex->getMessage();
    } catch (Exception $ex) { $flash = $ex->getMessage(); }
}

$users = db()->query('SELECT * FROM users ORDER BY active DESC, fullname')->fetchAll();

// ---------- Bảng công theo ngày ----------
function daily(string $month, int $uid): array {
    $sql = "SELECT u.fullname, u.username, a.work_date,
              MIN(CASE WHEN a.type='in' THEN a.ts END) AS first_in,
              MAX(CASE WHEN a.type='out' THEN a.ts END) AS last_out,
              COUNT(*) AS n, MAX(a.note IS NOT NULL) AS manual
            FROM attendance a JOIN users u ON u.id=a.user_id
            WHERE substr(a.work_date,1,7)=? " . ($uid ? 'AND a.user_id=? ' : '') .
           "GROUP BY a.user_id, a.work_date ORDER BY u.fullname, a.work_date";
    $st = db()->prepare($sql);
    $st->execute($uid ? [$month, $uid] : [$month]);
    $rows = $st->fetchAll();
    foreach ($rows as &$r) {
        $r['hours'] = ($r['first_in'] && $r['last_out'] && $r['last_out'] > $r['first_in'])
            ? round((strtotime($r['last_out']) - strtotime($r['first_in'])) / 3600, 2) : null;
    }
    return $rows;
}

if ($tab === 'csv') {
    $rows = daily($month, $uid);
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=cham-cong-$month.csv");
    $f = fopen('php://output', 'w');
    fwrite($f, "\xEF\xBB\xBF"); // BOM để Excel đọc đúng tiếng Việt
    fputcsv($f, ['Nhân viên', 'Tài khoản', 'Ngày', 'Giờ vào', 'Giờ ra', 'Số giờ', 'Ghi chú']);
    foreach ($rows as $r) fputcsv($f, [$r['fullname'], $r['username'], date('d/m/Y', strtotime($r['work_date'])),
        $r['first_in'] ? substr($r['first_in'], 11, 5) : '', $r['last_out'] ? substr($r['last_out'], 11, 5) : '',
        $r['hours'] ?? '', $r['manual'] ? 'Có chấm bổ sung' : '']);
    exit;
}

page_head('Quản trị chấm công');
?>
<header class="top"><b>Quản trị – <?= e(setting('company_name')) ?></b>
  <span><a href="index.php">Chấm công</a> · <a href="logout.php">Thoát</a></span></header>
<main class="card">
<nav class="tabs">
  <?php foreach (['report' => 'Bảng công', 'logs' => 'Lịch sử chi tiết', 'users' => 'Nhân viên', 'settings' => 'Cài đặt'] as $k => $v): ?>
    <a href="?tab=<?= $k ?>" class="<?= $tab === $k ? 'on' : '' ?>"><?= $v ?></a>
  <?php endforeach; ?>
</nav>
<?php if ($flash): ?><p class="alert <?= str_starts_with($flash, 'Đã') ? 'ok' : 'err' ?>"><?= e($flash) ?></p><?php endif; ?>

<?php if ($tab === 'report' || $tab === 'logs'): ?>
<form class="row" method="get">
  <input type="hidden" name="tab" value="<?= e($tab) ?>">
  <label>Tháng<input type="month" name="month" value="<?= e($month) ?>"></label>
  <label>Nhân viên<select name="uid"><option value="0">Tất cả</option>
    <?php foreach ($users as $u): ?><option value="<?= $u['id'] ?>" <?= $uid == $u['id'] ? 'selected' : '' ?>><?= e($u['fullname']) ?></option><?php endforeach; ?>
  </select></label>
  <button class="btn">Xem</button>
  <a class="btn grey" style="text-decoration:none;text-align:center" href="?tab=csv&month=<?= e($month) ?>&uid=<?= $uid ?>">Xuất Excel (CSV)</a>
</form>
<?php endif; ?>

<?php if ($tab === 'report'):
  $rows = daily($month, $uid);
  $sum = [];
  foreach ($rows as $r) { $k = $r['fullname']; $sum[$k]['days'] = ($sum[$k]['days'] ?? 0) + 1; $sum[$k]['hours'] = ($sum[$k]['hours'] ?? 0) + ($r['hours'] ?? 0); }
?>
  <h3>Tổng hợp tháng <?= date('m/Y', strtotime("$month-01")) ?></h3>
  <div class="tbl"><table><tr><th>Nhân viên</th><th>Số ngày có chấm</th><th>Tổng giờ</th></tr>
  <?php foreach ($sum as $n => $s): ?><tr><td><?= e($n) ?></td><td><?= $s['days'] ?></td><td><?= round($s['hours'], 1) ?></td></tr><?php endforeach; ?>
  <?php if (!$sum): ?><tr><td colspan="3" class="muted">Không có dữ liệu.</td></tr><?php endif; ?></table></div>
  <h3>Chi tiết theo ngày</h3>
  <div class="tbl"><table><tr><th>Nhân viên</th><th>Ngày</th><th>Vào</th><th>Ra</th><th>Số giờ</th><th></th></tr>
  <?php foreach ($rows as $r): ?><tr>
    <td><?= e($r['fullname']) ?></td><td><?= date('D d/m', strtotime($r['work_date'])) ?></td>
    <td><?= $r['first_in'] ? substr($r['first_in'], 11, 5) : '<span class="bad">thiếu</span>' ?></td>
    <td><?= $r['last_out'] ? substr($r['last_out'], 11, 5) : '<span class="bad">thiếu</span>' ?></td>
    <td><?= $r['hours'] ?? '' ?></td><td><?= $r['manual'] ? '<small class="muted">bổ sung</small>' : '' ?></td></tr>
  <?php endforeach; ?></table></div>

<?php elseif ($tab === 'logs'):
  $st = db()->prepare("SELECT a.*, u.fullname FROM attendance a JOIN users u ON u.id=a.user_id
     WHERE substr(a.work_date,1,7)=? " . ($uid ? 'AND a.user_id=? ' : '') . "ORDER BY a.ts DESC LIMIT 2000");
  $st->execute($uid ? [$month, $uid] : [$month]);
?>
  <div class="tbl"><table><tr><th>Thời gian</th><th>Nhân viên</th><th>Loại</th><th>Khoảng cách</th><th>Sai số</th><th>Bản đồ</th><th>Ghi chú</th><th></th></tr>
  <?php foreach ($st as $r): ?><tr>
    <td><?= date('d/m H:i:s', strtotime($r['ts'])) ?></td><td><?= e($r['fullname']) ?></td>
    <td><span class="tag <?= $r['type'] ?>"><?= $r['type'] === 'in' ? 'Vào' : 'Ra' ?></span></td>
    <td><?= $r['distance'] !== null ? round($r['distance']) . ' m' : '' ?></td>
    <td><?= $r['accuracy'] !== null ? '±' . round($r['accuracy']) . ' m' : '' ?></td>
    <td><?php if ($r['lat'] !== null): ?><a target="_blank" rel="noopener" href="https://maps.google.com/?q=<?= $r['lat'] ?>,<?= $r['lng'] ?>">Xem</a><?php endif; ?></td>
    <td><?= e($r['note']) ?></td>
    <td><form method="post" onsubmit="return confirm('Xoá bản ghi này?')"><input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="del_log"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn small grey">Xoá</button></form></td></tr>
  <?php endforeach; ?></table></div>

  <h3>Chấm công bổ sung (quên chấm / mất GPS)</h3>
  <form method="post" class="row"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="manual">
    <label>Nhân viên<select name="id"><?php foreach ($users as $u): ?><option value="<?= $u['id'] ?>"><?= e($u['fullname']) ?></option><?php endforeach; ?></select></label>
    <label>Loại<select name="type"><option value="in">Vào ca</option><option value="out">Ra ca</option></select></label>
    <label>Thời gian<input type="datetime-local" name="ts" required></label>
    <label>Lý do<input name="note" required></label>
    <button class="btn">Thêm</button></form>

<?php elseif ($tab === 'users'): ?>
  <div class="tbl"><table><tr><th>Họ tên</th><th>Tài khoản</th><th>Quyền</th><th>Trạng thái</th><th>Đặt lại mật khẩu</th><th></th></tr>
  <?php foreach ($users as $u): ?><tr>
    <td><?= e($u['fullname']) ?></td><td><?= e($u['username']) ?></td><td><?= $u['role'] === 'admin' ? 'Quản trị' : 'Nhân viên' ?></td>
    <td><?= $u['active'] ? '<span class="good">Hoạt động</span>' : '<span class="bad">Đã khoá</span>' ?></td>
    <td><form method="post" style="display:flex;gap:6px"><input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="reset_pw"><input type="hidden" name="id" value="<?= $u['id'] ?>">
      <input name="password" placeholder="Mật khẩu mới" style="margin:0;padding:6px"><button class="btn small">Lưu</button></form></td>
    <td><form method="post"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="toggle">
      <input type="hidden" name="id" value="<?= $u['id'] ?>"><button class="btn small grey"><?= $u['active'] ? 'Khoá' : 'Mở khoá' ?></button></form></td></tr>
  <?php endforeach; ?></table></div>
  <h3>Nhập danh sách từ Excel (CSV)</h3>
  <p class="muted" style="font-size:.9rem">Trong Excel: <b>File → Save As → CSV UTF-8</b>. Cột theo thứ tự:
    <b>Họ tên</b>, <b>Tên đăng nhập</b> (để trống sẽ tự tạo từ họ tên, vd "Nguyễn Văn An" → <code>nguyenvanan</code>),
    <b>Mật khẩu</b> (để trống sẽ dùng mật khẩu mặc định). Dòng tiêu đề (nếu có) tự bỏ qua; tài khoản đã có sẽ không bị ghi đè.</p>
  <form method="post" enctype="multipart/form-data" class="row"><input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <input type="hidden" name="action" value="import_csv">
    <label>File CSV<input type="file" name="csv" accept=".csv,.txt,text/csv" required></label>
    <label>Mật khẩu mặc định<input name="default_password" value="123456" minlength="6" required></label>
    <button class="btn">Nhập</button></form>
  <h3>Thêm nhân viên</h3>
  <form method="post" class="row"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="add_user">
    <label>Họ tên<input name="fullname" required></label>
    <label>Tên đăng nhập<input name="username" autocapitalize="none" required></label>
    <label>Mật khẩu<input name="password" required minlength="6"></label>
    <label>Quyền<select name="role"><option value="staff">Nhân viên</option><option value="admin">Quản trị</option></select></label>
    <button class="btn">Thêm</button></form>

<?php elseif ($tab === 'settings'): ?>
  <form method="post" style="max-width:520px"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="settings">
    <label>Tên công ty<input name="company_name" value="<?= e(setting('company_name')) ?>"></label>
    <div class="row">
      <label>Vĩ độ (lat)<input name="lat" id="lat" value="<?= e(setting('lat')) ?>" required></label>
      <label>Kinh độ (lng)<input name="lng" id="lng" value="<?= e(setting('lng')) ?>" required></label>
    </div>
    <button type="button" class="btn grey" id="here">📍 Lấy vị trí hiện tại (đứng tại công ty)</button>
    <p class="muted" id="herem" style="font-size:.85rem">Hoặc mở Google Maps, nhấn giữ vào toà nhà công ty, chép 2 số toạ độ dán vào.</p>
    <div class="row">
      <label>Bán kính cho phép (mét)<input type="number" name="radius" min="20" max="5000" value="<?= e(setting('radius')) ?>"></label>
      <label>Sai số GPS tối đa (mét)<input type="number" name="max_accuracy" min="10" max="1000" value="<?= e(setting('max_accuracy')) ?>"></label>
    </div>
    <p class="muted" style="font-size:.85rem">Khuyến nghị: bán kính <b>100 m</b> (văn phòng trong toà nhà, GPS trong nhà thường lệch 20–50 m).
      Nhà xưởng/khuôn viên rộng: 150–200 m. Dưới 50 m dễ bị báo "ngoài vùng" oan.</p>
    <button class="btn primary">Lưu cài đặt</button>
  </form>
  <script>
  document.getElementById('here').onclick = () => {
    const m = document.getElementById('herem');
    if (!window.isSecureContext) { m.textContent = 'Cần truy cập bằng HTTPS mới lấy được vị trí.'; return; }
    m.textContent = 'Đang lấy vị trí…';
    navigator.geolocation.getCurrentPosition(p => {
      document.getElementById('lat').value = p.coords.latitude.toFixed(6);
      document.getElementById('lng').value = p.coords.longitude.toFixed(6);
      m.textContent = 'Đã lấy vị trí (sai số ±' + Math.round(p.coords.accuracy) + ' m). Nhấn Lưu cài đặt.';
    }, e => m.textContent = 'Lỗi: ' + e.message, {enableHighAccuracy: true, timeout: 20000, maximumAge: 0});
  };
  </script>
<?php endif; ?>
</main></body></html>
