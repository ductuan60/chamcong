<?php
// ===== CẤU HÌNH CHẤM CÔNG GPS =====
// Có thể đổi toạ độ & bán kính trong trang Quản trị (lưu vào DB, ưu tiên hơn file này).

// Thư mục chứa CSDL. NÊN đặt ngoài thư mục web, ví dụ '/volume1/chamcong_data'
// (nhớ cấp quyền ghi cho user http và thêm đường dẫn vào open_basedir của PHP profile).
define('DATA_DIR', getenv('CHAMCONG_DATA_DIR') ?: __DIR__ . '/data');

define('TIMEZONE', getenv('TZ') ?: 'Asia/Ho_Chi_Minh');

// Giá trị mặc định lần đầu chạy
define('DEFAULT_COMPANY_NAME', 'Công ty');
define('DEFAULT_LAT', 0);          // vĩ độ công ty
define('DEFAULT_LNG', 0);          // kinh độ công ty
define('DEFAULT_RADIUS', 100);     // bán kính cho phép (mét)
define('DEFAULT_MAX_ACCURACY', 100); // sai số GPS tối đa chấp nhận (mét)
