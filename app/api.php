<?php
require __DIR__ . '/lib.php';
header('Content-Type: application/json; charset=utf-8');
function out($ok, $msg, $extra = []) { echo json_encode(['ok' => $ok, 'msg' => $msg] + $extra, JSON_UNESCAPED_UNICODE); exit; }

$u = current_user();
if (!$u) out(false, 'Phiên đăng nhập đã hết, hãy đăng nhập lại.');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(false, 'Sai phương thức.');
check_csrf();

$type = $_POST['type'] ?? '';
$lat = filter_var($_POST['lat'] ?? null, FILTER_VALIDATE_FLOAT);
$lng = filter_var($_POST['lng'] ?? null, FILTER_VALIDATE_FLOAT);
$acc = filter_var($_POST['accuracy'] ?? null, FILTER_VALIDATE_FLOAT);
if (!in_array($type, ['in', 'out'], true) || $lat === false || $lng === false || $acc === false) out(false, 'Dữ liệu không hợp lệ.');

$clat = (float)setting('lat'); $clng = (float)setting('lng');
if ($clat == 0 && $clng == 0) out(false, 'Chưa cấu hình vị trí công ty.');
$radius = (float)setting('radius'); $maxAcc = (float)setting('max_accuracy');

if ($acc > $maxAcc) out(false, 'GPS chưa đủ chính xác (±' . round($acc) . ' m). Hãy bật định vị chính xác cao, ra gần cửa sổ rồi thử lại.');
$d = distance_m($lat, $lng, $clat, $clng);
if ($d > $radius) out(false, 'Bạn đang cách công ty ' . round($d) . ' m, vượt bán kính cho phép ' . round($radius) . ' m.');

// Chống bấm trùng trong 1 phút
$st = db()->prepare('SELECT ts FROM attendance WHERE user_id=? AND type=? ORDER BY ts DESC LIMIT 1');
$st->execute([$u['id'], $type]);
$last = $st->fetchColumn();
if ($last && time() - strtotime($last) < 60) out(false, 'Bạn vừa chấm công, vui lòng đợi 1 phút.');

$now = date('Y-m-d H:i:s');
db()->prepare('INSERT INTO attendance(user_id,type,ts,work_date,lat,lng,accuracy,distance,ip,user_agent) VALUES(?,?,?,?,?,?,?,?,?,?)')
  ->execute([$u['id'], $type, $now, date('Y-m-d'), $lat, $lng, $acc, $d, client_ip(), substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250)]);

out(true, ($type === 'in' ? 'Vào ca' : 'Ra ca') . ' lúc ' . substr($now, 11, 5) . ' – thành công!',
    ['time' => substr($now, 11, 5), 'type' => $type, 'distance' => round($d)]);
