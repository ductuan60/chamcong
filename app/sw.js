// Service worker tối giản: luôn lấy dữ liệu mới từ máy chủ (chấm công cần online),
// chỉ hiện trang báo lỗi khi mất mạng.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));
self.addEventListener('fetch', e => {
  if (e.request.mode !== 'navigate') return;
  e.respondWith(fetch(e.request).catch(() => new Response(
    '<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' +
    '<div style="font-family:system-ui;padding:40px 20px;text-align:center"><h2>Không có kết nối mạng</h2>' +
    '<p>Hãy bật Wi-Fi hoặc 4G rồi thử lại.</p><button onclick="location.reload()" style="padding:12px 24px;font-size:16px">Thử lại</button></div>',
    {headers: {'Content-Type': 'text/html; charset=utf-8'}})));
});
