#!/bin/sh
# Thư mục dữ liệu mount từ NAS thường thuộc root → cấp quyền ghi cho web server
mkdir -p "${CHAMCONG_DATA_DIR:-/data}"
chown -R www-data:www-data "${CHAMCONG_DATA_DIR:-/data}"
exec docker-php-entrypoint "$@"
