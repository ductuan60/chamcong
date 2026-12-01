<?php
require __DIR__ . '/lib.php';
$err = '';
$hasUsers = (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (!$hasUsers && ($_POST['action'] ?? '') === 'setup') {
        // Lần chạy đầu: tạo tài khoản quản trị
        $un = trim($_POST['username'] ?? ''); $pw = $_POST['password'] ?? '';
        if ($un === '' || strlen($pw) < 6) $err = 'Tên đăng nhập bắt buộc, mật khẩu tối thiểu 6 ký tự.';
        else {
            db()->prepare('INSERT INTO users(username,fullname,password,role,created_at) VALUES(?,?,?,?,?)')
                ->execute([$un, trim($_POST['fullname'] ?? $un) ?: $un, password_hash($pw, PASSWORD_DEFAULT), 'admin', date('Y-m-d H:i:s')]);
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)db()->lastInsertId();
            header('Location: admin.php?tab=settings'); exit;
        }
    } elseif (($_POST['action'] ?? '') === 'login') {
        $st = db()->prepare('SELECT * FROM users WHERE username=? AND active=1');
        $st->execute([trim($_POST['username'] ?? '')]);
        $u = $st->fetch();
        if ($u && password_verify($_POST['password'] ?? '', $u['password'])) {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$u['id'];
            header('Location: index.php'); exit;
        }
        usleep(500000);
        $err = 'Sai tên đăng nhập hoặc mật khẩu.';
    }
}

$user = current_user();
page_head('Chấm công');

if (!$user): ?>
<main class="card narrow">
  <h1><?= e(setting('company_name')) ?></h1>
  <?php if (!$hasUsers): ?>
    <p class="muted">Lần đầu sử dụng – tạo tài khoản quản trị.</p>
  <?php endif; ?>
  <?php if ($err): ?><p class="alert err"><?= e($err) ?></p><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <input type="hidden" name="action" value="<?= $hasUsers ? 'login' : 'setup' ?>">
    <?php if (!$hasUsers): ?><label>Họ tên<input name="fullname" required></label><?php endif; ?>
    <label>Tên đăng nhập<input name="username" autocomplete="username" autocapitalize="none" required></label>
    <label>Mật khẩu<input type="password" name="password" autocomplete="current-password" required></label>
    <button class="btn primary"><?= $hasUsers ? 'Đăng nhập' : 'Tạo quản trị' ?></button>
  </form>
</main>
<?php else:
$st = db()->prepare('SELECT type, ts, distance FROM attendance WHERE user_id=? AND work_date=? ORDER BY ts');
$st->execute([$user['id'], date('Y-m-d')]);
$today = $st->fetchAll();
$configured = (float)setting('lat') != 0 || (float)setting('lng') != 0;
?>
<header class="top">
  <span>Xin chào, <b><?= e($user['fullname']) ?></b></span>
  <span><?php if ($user['role'] === 'admin'): ?><a href="admin.php">Quản trị</a> · <?php endif; ?><a href="logout.php">Thoát</a></span>
</header>
<main class="card narrow">
  <div class="clock" id="clock">--:--:--</div>
  <div class="muted center" id="date"></div>
  <?php if (!$configured): ?>
    <p class="alert err">Chưa cấu hình vị trí công ty. Quản trị viên vào <b>Quản trị → Cài đặt</b>.</p>
  <?php endif; ?>
  <div id="gps" class="gps muted">Đang lấy vị trí GPS…</div>
  <div class="btns">
    <button class="btn in" data-type="in" disabled>VÀO CA</button>
    <button class="btn out" data-type="out" disabled>RA CA</button>
  </div>
  <div id="msg"></div>
  <h3>Hôm nay</h3>
  <ul class="list" id="today">
    <?php foreach ($today as $r): ?>
      <li><span class="tag <?= $r['type'] ?>"><?= $r['type'] === 'in' ? 'Vào' : 'Ra' ?></span>
          <?= substr($r['ts'], 11, 5) ?> <small class="muted">(<?= round($r['distance']) ?> m)</small></li>
    <?php endforeach; if (!$today): ?><li class="muted">Chưa chấm công.</li><?php endif; ?>
  </ul>
</main>
<script>
const CSRF = <?= json_encode(csrf_token()) ?>;
const RADIUS = <?= (float)setting('radius') ?>, MAXACC = <?= (float)setting('max_accuracy') ?>;
const CO = {lat: <?= (float)setting('lat') ?>, lng: <?= (float)setting('lng') ?>};
</script>
<script src="assets/app.js?v=1"></script>
<?php endif; ?>
</body></html>
