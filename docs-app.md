# Tạo app Chấm công cho Android (APK) và iPhone – dùng nội bộ

Cả hai app đều chỉ là "vỏ" mở trang web chấm công trên NAS. Nhờ vậy khi sửa web thì **không phải cài lại app**.
Điều kiện chung: web phải chạy được qua **HTTPS** (xem README.md).

---

## 0. Cách nhanh nhất, miễn phí, dùng cho cả hai: "Thêm vào màn hình chính" (PWA)
Web đã được bổ sung icon và manifest, nên khi thêm vào màn hình chính nó mở toàn màn hình, không có thanh địa chỉ, nhìn như app.
- **iPhone**: mở link bằng **Safari** → nút Chia sẻ → **Thêm vào MH chính**.
- **Android**: mở bằng **Chrome** → menu ⋮ → **Cài đặt ứng dụng** (hoặc *Thêm vào màn hình chính*).

**Với 10 người dùng, đây là cách nên dùng cho iPhone** (lý do ở mục 2).

---

## 1. Android – tạo file APK

### Cách A: Android Studio (máy Windows/Mac, khoảng 30 phút lần đầu)
1. Cài **Android Studio** (developer.android.com/studio).
2. Mở file `mobile/android/app/src/main/res/values/strings.xml` và điền địa chỉ web:
   `<string name="default_server_url">https://congty.synology.me/chamcong/</string>`
   Nếu để nguyên `https://` thì lần đầu mở app sẽ hỏi địa chỉ.
3. Android Studio → **Open** → chọn thư mục `mobile/android/`. Chờ máy tải xong (Gradle sync).
4. Menu **Build → Generate Signed App Bundle / APK… → APK → Next**.
5. **Create new…** để tạo keystore (file chữ ký): đặt mật khẩu, điền tên công ty.
   ⚠️ **Cất kỹ file `.jks` và mật khẩu.** Khi phát hành bản cập nhật app phải ký bằng đúng file này; mất file thì nhân viên phải gỡ app cũ rồi cài lại.
6. Chọn **release → Create**. File nằm ở `mobile/android/app/release/app-release.apk`.

### Cách B: Không cài gì, build trên GitHub
1. Tạo repo **Private** trên GitHub và sửa `strings.xml` như bước A2 rồi `git push` (repo này đã có sẵn workflow).
2. Tab **Actions → Build Android APK → Run workflow**. Khoảng 5 phút sau, tải APK ở mục **Artifacts**.
   Lưu ý: bản này ký bằng khoá debug, mỗi lần build lại thì khoá khác nhau, nên khi cập nhật phải gỡ app cũ trước.

### Cách C: PWABuilder (không cần code)
Vào **pwabuilder.com** → nhập địa chỉ web chấm công → **Package for stores → Android** → tải về APK đã ký.
Cách này cần điện thoại có Chrome. Nhớ giữ lại file signing key mà PWABuilder gửi kèm.

### Phát APK cho nhân viên
- Chép `ChamCong.apk` vào thư mục web trên NAS, ví dụ `/volume1/web/chamcong/app/ChamCong.apk`, rồi gửi link
  `https://…/chamcong/app/ChamCong.apk` qua Zalo. Gửi thẳng file APK qua Zalo đôi khi bị chặn.
- Trên điện thoại: mở link → cho phép **"Cài ứng dụng không rõ nguồn gốc"** → Cài đặt.
  Play Protect có thể cảnh báo "ứng dụng không xác định", chọn **Vẫn cài đặt**.
- Lần đầu mở app: cho phép **Vị trí → "Khi dùng ứng dụng"** và bật **Vị trí chính xác**.

Tính năng app Android: tự xin quyền GPS, giữ đăng nhập, nút Back quay lại trang trước, menu ⋮ có *Tải lại* và
*Đổi địa chỉ máy chủ*, tải file Excel về thư mục Download, mở link Google Maps bằng app Maps.

---

## 2. iPhone – các lựa chọn

Apple **không cho cài file app tự do** như APK. Mọi cách cài app thật lên iPhone đều phải đi qua Apple:

| Cách | Chi phí | Cần Mac | Ghi chú |
|---|---|---|---|
| **PWA – Thêm vào MH chính (mục 0)** | 0 đ | Không | **Khuyên dùng.** GPS chạy bình thường qua Safari |
| Apple ID miễn phí + Xcode | 0 đ | Có | App **hết hạn sau 7 ngày**, phải cắm cáp cài lại → không thực tế |
| **Apple Developer Program + Ad Hoc** | 99 USD/năm | Có | Tối đa 100 iPhone/năm, phải đăng ký mã UDID từng máy |
| **Apple Developer Program + TestFlight** | 99 USD/năm | Có | Nhân viên cài app TestFlight; mỗi bản build hết hạn sau 90 ngày, phải tải bản mới |
| Apple Developer Enterprise | 299 USD/năm | Có | Apple gần như không duyệt cho công ty nhỏ |

### Nếu vẫn muốn app iOS thật (đã có Mac + tài khoản Apple Developer)
1. Xcode → **File → New → Project → iOS App**. Interface: **SwiftUI**, Language: **Swift**.
   Bundle ID ví dụ `vn.congty.chamcong`.
2. Thay toàn bộ nội dung `ContentView.swift` bằng file `mobile/ios/ContentView.swift`, rồi sửa dòng `SERVER_URL`.
3. Chọn target → tab **Info** → thêm khoá
   **Privacy - Location When In Use Usage Description** = `Dùng vị trí để xác nhận bạn đang ở công ty khi chấm công.`
4. **Assets → AppIcon**: kéo file `mobile/ios/AppIcon-1024.png` vào.
5. **Signing & Capabilities** → chọn Team (tài khoản Developer).
6. **Product → Archive → Distribute App**:
   - **TestFlight**: chọn *App Store Connect*. Vào App Store Connect thêm nhân viên vào nhóm *Internal Testing*
     (mỗi người cần một Apple ID). Nhân viên cài app **TestFlight**, sau đó cài app Chấm công từ đó.
   - **Ad Hoc**: trước đó đăng ký UDID từng iPhone trong developer.apple.com → Devices. Xuất file `.ipa`,
     rồi cài qua Apple Configurator hoặc qua một link cài đặt (itms-services) đặt trên NAS.

Lưu ý: app iOS dạng này có thể hỏi thêm *"<tên miền> muốn dùng vị trí của bạn"* mỗi lần mở. Đây là hành vi của iOS.
