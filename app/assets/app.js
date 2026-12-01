(function () {
  const $ = s => document.querySelector(s);
  const btns = document.querySelectorAll('.btns .btn');
  const gpsEl = $('#gps'), msgEl = $('#msg');
  let pos = null;

  function tick() {
    const d = new Date();
    $('#clock').textContent = d.toLocaleTimeString('vi-VN', {hour12: false});
    $('#date').textContent = d.toLocaleDateString('vi-VN', {weekday: 'long', day: '2-digit', month: '2-digit', year: 'numeric'});
  }
  tick(); setInterval(tick, 1000);

  function dist(a, b, c, d) {
    const R = 6371000, r = x => x * Math.PI / 180;
    const h = Math.sin(r(c - a) / 2) ** 2 + Math.cos(r(a)) * Math.cos(r(c)) * Math.sin(r(d - b) / 2) ** 2;
    return 2 * R * Math.asin(Math.min(1, Math.sqrt(h)));
  }

  function show(msg, ok) { msgEl.className = 'alert ' + (ok ? 'ok' : 'err'); msgEl.textContent = msg; }

  if (!window.isSecureContext) {
    gpsEl.innerHTML = '<span class="bad">Trình duyệt chỉ cho lấy GPS qua <b>HTTPS</b>. Hãy truy cập bằng địa chỉ https://</span>';
    return;
  }
  if (!navigator.geolocation) { gpsEl.textContent = 'Thiết bị không hỗ trợ định vị.'; return; }

  navigator.geolocation.watchPosition(p => {
    pos = p.coords;
    const d = dist(pos.latitude, pos.longitude, CO.lat, CO.lng);
    const inside = d <= RADIUS, accOk = pos.accuracy <= MAXACC;
    gpsEl.innerHTML = `Cách công ty <b class="${inside ? 'good' : 'bad'}">${Math.round(d)} m</b>
      (cho phép ${RADIUS} m) · sai số ±${Math.round(pos.accuracy)} m` +
      (accOk ? '' : '<br><span class="bad">GPS chưa đủ chính xác, đợi thêm vài giây…</span>');
    btns.forEach(b => b.disabled = !(inside && accOk));
  }, err => {
    const m = {1: 'Bạn đã chặn quyền vị trí. Hãy cho phép trình duyệt truy cập vị trí rồi tải lại trang.',
               2: 'Không xác định được vị trí. Hãy bật GPS/Định vị.', 3: 'Lấy vị trí quá lâu, đang thử lại…'};
    gpsEl.innerHTML = '<span class="bad">' + (m[err.code] || err.message) + '</span>';
  }, {enableHighAccuracy: true, maximumAge: 0, timeout: 20000});

  btns.forEach(b => b.addEventListener('click', async () => {
    if (!pos) return;
    btns.forEach(x => x.disabled = true);
    const fd = new FormData();
    fd.append('csrf', CSRF); fd.append('type', b.dataset.type);
    fd.append('lat', pos.latitude); fd.append('lng', pos.longitude); fd.append('accuracy', pos.accuracy);
    try {
      const r = await (await fetch('api.php', {method: 'POST', body: fd, credentials: 'same-origin'})).json();
      show(r.msg, r.ok);
      if (r.ok) {
        const ul = $('#today'); if (ul.querySelector('.muted')) ul.innerHTML = '';
        ul.insertAdjacentHTML('beforeend', `<li><span class="tag ${r.type}">${r.type === 'in' ? 'Vào' : 'Ra'}</span> ${r.time} <small class="muted">(${r.distance} m)</small></li>`);
      }
    } catch (e) { show('Lỗi kết nối máy chủ, thử lại.', false); }
    setTimeout(() => btns.forEach(x => x.disabled = false), 1500);
  }));
})();
