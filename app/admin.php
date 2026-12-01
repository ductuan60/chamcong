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
            foreach (['company_tax', 'company_phone', 'company_address'] as $k) set_setting($k, trim($_POST[$k] ?? ''));
            set_setting('std_hours', max(1, min(12, (float)str_replace(',', '.', $_POST['std_hours'] ?? 8))));
            set_setting('lunch_minutes', max(0, min(240, (int)($_POST['lunch_minutes'] ?? 60))));
            $flash = 'Đã lưu cài đặt.';
        } elseif ($a === 'add_user') {
            $un = trim($_POST['username']); $pw = $_POST['password'];
            if ($un === '' || strlen($pw) < 6) throw new Exception('Tên đăng nhập bắt buộc, mật khẩu ≥ 6 ký tự.');
            db()->prepare('INSERT INTO users(username,fullname,password,role,created_at,position) VALUES(?,?,?,?,?,?)')
                ->execute([$un, trim($_POST['fullname']) ?: $un, password_hash($pw, PASSWORD_DEFAULT),
                           $_POST['role'] === 'admin' ? 'admin' : 'staff', date('Y-m-d H:i:s'), trim($_POST['position'] ?? '')]);
            $flash = 'Đã thêm nhân viên.';
        } elseif ($a === 'import_csv') {
            $defPw = $_POST['default_password'] ?? '';
            if (strlen($defPw) < 6) throw new Exception('Mật khẩu mặc định ≥ 6 ký tự.');
            if (empty($_FILES['csv']['tmp_name']) || !is_uploaded_file($_FILES['csv']['tmp_name'])) throw new Exception('Chưa chọn file.');
            $r = import_users(file_get_contents($_FILES['csv']['tmp_name']), $defPw);
            $flash = "Đã nhập {$r['added']} nhân viên, bỏ qua {$r['skipped']} dòng (trống, trùng tài khoản hoặc đã có người cùng họ tên)."
                   . ($r['created'] ? ' Tài khoản tự tạo: ' . implode(', ', $r['created']) . '.' : '');
        } elseif ($a === 'edit_user') {
            $fn = trim($_POST['fullname'] ?? '');
            if ($fn === '') throw new Exception('Họ tên không được trống.');
            db()->prepare('UPDATE users SET fullname=?, position=? WHERE id=?')->execute([$fn, trim($_POST['position'] ?? ''), (int)$_POST['id']]);
            $flash = 'Đã cập nhật nhân viên.';
        } elseif ($a === 'mark') {
            $date = $_POST['date'] ?? ''; $code = $_POST['code'] ?? '';
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) throw new Exception('Ngày không hợp lệ.');
            if ($code === '') {
                db()->prepare('DELETE FROM day_marks WHERE user_id=? AND work_date=?')->execute([(int)$_POST['id'], $date]);
            } elseif (isset(MARK_CODES[$code])) {
                db()->prepare('INSERT INTO day_marks(user_id,work_date,code) VALUES(?,?,?) ON CONFLICT(user_id,work_date) DO UPDATE SET code=excluded.code')
                    ->execute([(int)$_POST['id'], $date, $code]);
            } else throw new Exception('Ký hiệu không hợp lệ.');
            header('Location: admin.php?tab=report&month=' . substr($date, 0, 7)); exit;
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

$users = db()->query('SELECT * FROM users ORDER BY active DESC, id')->fetchAll();

if ($tab === 'xlsx') {
    $bin = xlsx_month_report($month);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="CHAM_CONG_T' . (int)substr($month, 5) . '_' . substr($month, 0, 4) . '.xlsx"');
    header('Content-Length: ' . strlen($bin));
    echo $bin; exit;
}

page_head('Quản trị chấm công');
?>
<header class="top"><b>Quản trị – <?= e(setting('company_name')) ?></b>
  <span><a href="index.php">Chấm công</a> · <a href="logout.php">Thoát</a></span></header>
<main class="card wide">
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
  <?php if ($tab === 'logs'): ?>
  <label>Nhân viên<select name="uid"><option value="0">Tất cả</option>
    <?php foreach ($users as $u): ?><option value="<?= $u['id'] ?>" <?= $uid == $u['id'] ? 'selected' : '' ?>><?= e($u['fullname']) ?></option><?php endforeach; ?>
  </select></label>
  <?php endif; ?>
  <button class="btn">Xem</button>
  <a class="btn grey" style="text-decoration:none;text-align:center" href="?tab=xlsx&month=<?= e($month) ?>">Xuất Excel (.xlsx)</a>
</form>
<?php endif; ?>

<?php if ($tab === 'report'):
  $g = month_grid($month);
?>
  <h3 class="center">BẢNG CHẤM CÔNG THÁNG <?= (int)substr($month, 5) ?> NĂM <?= substr($month, 0, 4) ?></h3>
  <p class="muted" style="font-size:.85rem">Bấm vào một ô để ghi nghỉ phép / lễ / ốm / nửa ngày… Di chuột lên ô để xem giờ vào – ra.</p>
  <div class="tbl"><table class="grid">
    <tr><th>STT</th><th class="name">Họ và tên</th><th>Chức vụ</th>
      <?php foreach ($g['days'] as $d => $di): ?><th class="<?= $di['sun'] ? 'sun' : '' ?>"><?= $d ?><?= $di['sun'] ? '<br>CN' : '' ?></th><?php endforeach; ?>
      <th>Số ngày công</th><th>Tổng giờ lẻ</th><th>Ngày làm TT</th><th>Giờ lẻ còn lại</th><th>Tăng ca (giờ)</th></tr>
    <?php foreach ($g['rows'] as $i => $u): ?><tr>
      <td class="c"><?= $i + 1 ?></td><td class="name"><?= e($u['fullname']) ?></td><td><?= e($u['position']) ?></td>
      <?php foreach ($g['days'] as $d => $di): $c = $u['cells'][$d]; ?>
        <td class="c cell <?= $di['sun'] ? 'sun' : '' ?> <?= $c['mark'] !== '' ? 'mk' : '' ?> <?= str_contains($c['v'], '?') ? 'bad' : '' ?>"
            data-id="<?= $u['id'] ?>" data-date="<?= $di['date'] ?>" data-name="<?= e($u['fullname']) ?>" data-code="<?= e($c['mark']) ?>"
            title="<?= e($c['tip'] ?: 'Không có dữ liệu chấm') ?>"><?= e($c['v']) ?></td>
      <?php endforeach; ?>
      <td class="c"><b><?= fmt_num($u['days']) ?></b></td><td class="c"><?= fmt_num($u['part']) ?></td>
      <td class="c"><b><?= fmt_num($u['days_total']) ?></b></td><td class="c"><?= fmt_num($u['part_left']) ?></td><td class="c"><?= fmt_num($u['ot']) ?></td></tr>
    <?php endforeach; ?>
  </table></div>
  <p class="muted" style="font-size:.85rem">Ký hiệu: x = đi làm đủ ngày · số = số giờ làm trong ngày (đủ <?= fmt_num($g['std']) ?> giờ quy đổi 1 ngày) ·
    N = nửa ngày · K = nghỉ không lương · P = phép · L = lễ · O = ốm · ? = thiếu giờ vào/ra, chờ duyệt (bấm ô để ghi "x" nếu đúng).
    Tăng ca: phần vượt từ 1 giờ trở lên so với giờ chuẩn.</p>

  <dialog id="mk"><form method="post">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="mark">
    <input type="hidden" name="id"><input type="hidden" name="date">
    <p id="mk-t" style="margin-top:0"></p>
    <label>Ký hiệu<select name="code"><option value="">— Tự tính theo giờ chấm —</option>
      <?php foreach (MARK_CODES as $k => [$label]): ?><option value="<?= $k ?>"><?= $k ?> – <?= e($label) ?></option><?php endforeach; ?>
    </select></label>
    <div class="row"><button class="btn">Lưu</button><button class="btn grey" type="button" onclick="this.closest('dialog').close()">Huỷ</button></div>
  </form></dialog>
  <script>
  document.querySelectorAll('.grid .cell').forEach(td => td.addEventListener('click', () => {
    const dlg = document.getElementById('mk'), f = dlg.querySelector('form');
    f.id.value = td.dataset.id; f.date.value = td.dataset.date; f.code.value = td.dataset.code;
    document.getElementById('mk-t').textContent = td.dataset.name + ' – ' + td.dataset.date.split('-').reverse().join('/') + ' (' + td.title + ')';
    dlg.showModal();
  }));
  </script>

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
  <div class="tbl"><table><tr><th>Họ tên – Chức vụ</th><th>Tài khoản</th><th>Quyền</th><th>Trạng thái</th><th>Đặt lại mật khẩu</th><th></th></tr>
  <?php foreach ($users as $u): ?><tr>
    <td><form method="post" style="display:flex;gap:6px"><input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="edit_user"><input type="hidden" name="id" value="<?= $u['id'] ?>">
      <input name="fullname" value="<?= e($u['fullname']) ?>" style="margin:0;padding:6px;min-width:170px">
      <input name="position" value="<?= e($u['position']) ?>" placeholder="Chức vụ" style="margin:0;padding:6px;width:110px">
      <button class="btn small">Lưu</button></form></td><td><?= e($u['username']) ?></td><td><?= $u['role'] === 'admin' ? 'Quản trị' : 'Nhân viên' ?></td>
    <td><?= $u['active'] ? '<span class="good">Hoạt động</span>' : '<span class="bad">Đã khoá</span>' ?></td>
    <td><form method="post" style="display:flex;gap:6px"><input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="reset_pw"><input type="hidden" name="id" value="<?= $u['id'] ?>">
      <input name="password" placeholder="Mật khẩu mới" style="margin:0;padding:6px"><button class="btn small">Lưu</button></form></td>
    <td><form method="post"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="toggle">
      <input type="hidden" name="id" value="<?= $u['id'] ?>"><button class="btn small grey"><?= $u['active'] ? 'Khoá' : 'Mở khoá' ?></button></form></td></tr>
  <?php endforeach; ?></table></div>
  <h3>Nhập danh sách từ Excel</h3>
  <p class="muted" style="font-size:.9rem">Chọn thẳng <b>file bảng chấm công cũ (.xlsx)</b>: app tự đọc cột <b>Họ và tên</b> và <b>Chức vụ</b>, tự tạo tên đăng nhập.
    Hoặc dùng file CSV như dưới.</p>
  <p class="muted" style="font-size:.9rem">Trong Excel: <b>File → Save As → CSV UTF-8</b>. Cột theo thứ tự:
    <b>Họ tên</b>, <b>Tên đăng nhập</b> (để trống sẽ tự tạo từ họ tên, vd "Nguyễn Văn An" → <code>nguyenvanan</code>),
    <b>Mật khẩu</b> (để trống sẽ dùng mật khẩu mặc định), <b>Chức vụ</b>. Dòng tiêu đề (nếu có) tự bỏ qua; tài khoản đã có sẽ không bị ghi đè.</p>
  <form method="post" enctype="multipart/form-data" class="row"><input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <input type="hidden" name="action" value="import_csv">
    <label>File Excel (.xlsx) hoặc CSV<input type="file" name="csv" accept=".xlsx,.csv,.txt" required></label>
    <label>Mật khẩu mặc định<input name="default_password" value="123456" minlength="6" required></label>
    <button class="btn">Nhập</button></form>
  <h3>Thêm nhân viên</h3>
  <form method="post" class="row"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="add_user">
    <label>Họ tên<input name="fullname" required></label>
    <label>Chức vụ<input name="position"></label>
    <label>Tên đăng nhập<input name="username" autocapitalize="none" required></label>
    <label>Mật khẩu<input name="password" required minlength="6"></label>
    <label>Quyền<select name="role"><option value="staff">Nhân viên</option><option value="admin">Quản trị</option></select></label>
    <button class="btn">Thêm</button></form>

<?php elseif ($tab === 'settings'): ?>
  <form method="post" style="max-width:520px"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="settings">
    <label>Tên công ty<input name="company_name" value="<?= e(setting('company_name')) ?>"></label>
    <div class="row">
      <label>Mã số thuế<input name="company_tax" value="<?= e(setting('company_tax')) ?>"></label>
      <label>Điện thoại<input name="company_phone" value="<?= e(setting('company_phone')) ?>"></label>
    </div>
    <label>Địa chỉ<input name="company_address" value="<?= e(setting('company_address')) ?>"></label>
    <div class="row">
      <label>Giờ làm chuẩn / ngày<input name="std_hours" value="<?= e(setting('std_hours')) ?>"></label>
      <label>Nghỉ trưa (phút)<input type="number" name="lunch_minutes" min="0" max="240" value="<?= e(setting('lunch_minutes')) ?>"></label>
    </div>
    <p class="muted" style="font-size:.85rem">Số giờ làm = giờ ra − giờ vào − nghỉ trưa (nếu làm trên 5 giờ). Đủ giờ chuẩn → "x" (1 công); thiếu → ghi số giờ lẻ.</p>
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
