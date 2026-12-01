# Chấm công GPS – GitHub → NAS (Docker) → iPhone / MacBook / Windows

```
 GitHub (mã nguồn)  ──push──▶  GitHub Actions tự build Docker image ──▶ ghcr.io
                                                                          │ docker pull
                                                                          ▼
                      NAS DS918 (Container Manager)  hoặc  ZimaOS  — CHỈ CHỌN 1 MÁY
                      container "chamcong" (PHP + Apache) + thư mục data/ (CSDL SQLite)
                                                                          │ HTTPS / VPN
                                         ┌────────────────────────────────┼──────────────┐
                                      iPhone / Android              MacBook          Windows
                                  (chấm công, cài như app)      (quản trị, xuất Excel qua trình duyệt)
```

**Tất cả thiết bị dùng chung một CSDL**, nên chỉ chạy container trên **một** NAS. Máy còn lại dùng để chứa bản sao lưu.
Với 10 người, SQLite là đủ (một file, không phải cài và quản trị MariaDB).

| Thư mục / file | Nội dung |
|---|---|
| `app/` | Mã nguồn web (PHP) |
| `Dockerfile`, `docker-entrypoint.sh` | Đóng gói web thành Docker image |
| `docker-compose.yml` | File để chạy trên NAS |
| `update.sh` | Kéo bản mới nhất và khởi động lại |
| `.github/workflows/docker.yml` | Mỗi lần `git push`, tự build image lên ghcr.io |
| `.github/workflows/android-apk.yml` | Build APK Android khi bấm chạy |
| `mobile/` | Mã nguồn app Android và iOS, hướng dẫn trong `docs-app.md` |

---

## Bước 1 – Đưa mã nguồn lên GitHub
1. Tạo repo mới trên github.com, đặt tên `chamcong`, chọn **Private**.
2. Trên MacBook (Terminal), trong thư mục này chạy:
   ```bash
   git remote add origin https://github.com/TEN_GITHUB/chamcong.git
   git push -u origin main
   ```
3. Vào tab **Actions** của repo và đợi job **Build Docker image** báo xanh (khoảng 3–5 phút).
   Image sẽ nằm ở `ghcr.io/ten_github/chamcong:latest`. Tên phải viết thường.
4. Vì repo Private nên image cũng Private, NAS phải đăng nhập mới tải được image:
   GitHub → Settings → Developer settings → **Personal access tokens (classic)** → tạo token chỉ tick quyền **read:packages**,
   không đặt ngày hết hạn (hoặc 1 năm). Cất token này để dùng ở Bước 2.
   *(Cách khác: trang Packages → chamcong → Package settings → Change visibility → Public. Code không chứa mật khẩu hay dữ liệu nên public image cũng an toàn; khi đó bỏ qua bước `docker login`.)*

## Bước 2 – Chạy trên NAS (chọn A hoặc B)

### A. Xpenology DS918 – DSM 7.2, Container Manager
1. **Package Center** → cài **Container Manager**.
2. **File Station** → tạo thư mục `/docker/chamcong`. Tải lên `docker-compose.yml` và `update.sh`.
   Sửa `YOUR_GITHUB_USER` trong `docker-compose.yml` thành tên GitHub (viết thường).
3. Nếu image Private: **Control Panel → Terminal & SNMP → bật SSH**, rồi đăng nhập SSH vào NAS và chạy:
   ```bash
   sudo docker login ghcr.io -u TEN_GITHUB
   ```
   Khi được hỏi mật khẩu thì dán token tạo ở Bước 1.
4. **Container Manager → Project → Create**: Path chọn `/docker/chamcong`, Source chọn *Use existing docker-compose.yml* → Next → Done.
5. Thử truy cập `http://IP-NAS:8080`. Trang tạo tài khoản quản trị hiện ra là thành công.
6. Tự cập nhật: **Control Panel → Task Scheduler → Create → Scheduled Task → User-defined script**, User: **root**,
   lịch hằng ngày lúc 02:00, nội dung: `sh /volume1/docker/chamcong/update.sh`

### B. ZimaOS
1. Đăng nhập SSH vào ZimaOS. Nếu image Private, chạy `docker login ghcr.io -u TEN_GITHUB` (mật khẩu là token).
2. Chạy lần lượt:
   ```bash
   mkdir -p /DATA/AppData/chamcong
   cd /DATA/AppData/chamcong
   ```
   Chép `docker-compose.yml` và `update.sh` vào thư mục này, sửa `YOUR_GITHUB_USER`.
3. Khởi động:
   ```bash
   docker compose up -d
   ```
   *(Hoặc dùng giao diện: App Store → **＋ → Install a customized app → Import** → dán nội dung docker-compose.yml, và đổi `./data` thành `/DATA/AppData/chamcong/data`.)*
4. Tự cập nhật: thêm vào crontab (`crontab -e`):
   `0 2 * * * sh /DATA/AppData/chamcong/update.sh`

## Bước 3 – HTTPS hoặc VPN (bắt buộc, vì trình duyệt chỉ cho lấy GPS qua HTTPS)
Truy cập bằng `http://IP:8080` thì web chạy được, nhưng **nút chấm công sẽ không lấy được GPS**. Chọn 1 trong 3 cách:

### ★ Đang dùng: ZimaOS tại văn phòng Nha Trang + Tailscale Funnel
Không cần tên miền, không mở cổng modem, điện thoại nhân viên không phải cài gì.
File cài: `zimaos-tailscale-compose.yml` (ZimaOS → App Store → Custom Install → Import).
Địa chỉ chấm công: `https://chamcong.<tên-tailnet>.ts.net`

**① DS918 – Reverse Proxy + Let's Encrypt** (cần mở port 443 trên router về NAS)
1. Control Panel → External Access → **DDNS** → tạo ví dụ `congty.synology.me`.
   Xpenology có thể không dùng được DDNS của Synology; khi đó dùng tên miền riêng hoặc DuckDNS.
2. Control Panel → Security → **Certificate** → Add → Let's Encrypt cho tên miền đó.
3. Control Panel → Login Portal → Advanced → **Reverse Proxy → Create**:
   - Source: `HTTPS`, hostname `congty.synology.me`, port `443`
   - Destination: `HTTP`, `localhost`, port `8080`
   - Tab Custom Header → *Create → WebSocket* (để tự thêm các header chuyển tiếp).
4. Certificate → **Settings** → gán chứng chỉ cho dịch vụ `congty.synology.me`.
5. Link dùng: `https://congty.synology.me`

**② Cloudflare Tunnel** (không mở port; cần một tên miền riêng, khoảng 250.000đ/năm, quản lý trên Cloudflare; chạy được trên cả DS918 và ZimaOS)
Cloudflare Zero Trust → Networks → **Tunnels → Create** → chọn Docker → chép lệnh `docker run cloudflare/cloudflared … --token …` chạy trên NAS
→ Public hostname: `chamcong.tenmien.vn` → Service `http://IP-NAS:8080`. Cloudflare tự cấp HTTPS.

**③ VPN Tailscale** (không lộ ra Internet; mọi thiết bị phải cài Tailscale và bật khi chấm công)
1. Cài **Tailscale** trên NAS (DSM: Package Center; ZimaOS: App Store) và trên iPhone, MacBook, Windows, đăng nhập cùng một tài khoản.
2. Trang quản trị Tailscale → DNS → bật **MagicDNS** và **HTTPS Certificates**.
3. Trên NAS chạy lệnh dưới, sau đó link sẽ là `https://ten-nas.ten-tailnet.ts.net`:
   ```bash
   tailscale serve --bg 8080
   ```
   *(VPN thông thường như OpenVPN rồi vào `http://192.168.x.x` thì **không** lấy được GPS, vì vẫn không phải HTTPS.)*

**Nên chọn:** đang dùng DS918 và mở được port thì chọn ①; không mở được port hoặc dùng ZimaOS thì ②;
chỉ muốn dùng nội bộ, không công khai ra Internet thì ③.

## Bước 4 – Thiết bị
- **iPhone**: mở link bằng Safari → Chia sẻ → **Thêm vào MH chính**, cho phép Vị trí. Từ đó mở như app.
- **Android**: Chrome → ⋮ → *Cài đặt ứng dụng*, hoặc cài APK (tab Actions → **Build Android APK**).
- **MacBook / Windows**: mở link bằng trình duyệt → **Quản trị**: bảng công, xuất Excel, quản lý nhân viên.
  Lần đầu: Quản trị → Cài đặt → nhập toạ độ công ty, bán kính 100 m.

## Quy trình sửa code sau này
```
Sửa file trong app/  →  git commit && git push  →  GitHub build image (~3 phút)
→  NAS tự cập nhật lúc 2h sáng (hoặc chạy update.sh nếu cần ngay)
```
Dữ liệu chấm công nằm trong `data/` trên NAS, **không bị mất khi cập nhật**.

## Sao lưu
Chỉ cần sao lưu thư mục `data/` (file `chamcong.sqlite`).
- DS918: **Hyper Backup** hoặc **Snapshot Replication**, có thể đẩy sang ZimaOS.
- ZimaOS: chép định kỳ sang DS918 (rsync) hoặc ổ USB.

## Chạy thử trên máy (MacBook có Docker Desktop)
```bash
docker build -t chamcong . && docker run --rm -p 8080:80 -v "$PWD/data:/data" chamcong
```
Mở `http://localhost:8080`. Trình duyệt coi localhost là "an toàn" nên GPS vẫn chạy được khi thử trên máy.
