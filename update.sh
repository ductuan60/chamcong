#!/bin/sh
# Kéo bản mới nhất từ GitHub (ghcr.io) và khởi động lại nếu có thay đổi.
# Chạy tay, hoặc đặt lịch (Synology: Control Panel > Task Scheduler, user root, mỗi ngày 2:00).
cd "$(dirname "$0")" || exit 1
docker compose pull chamcong 2>/dev/null || docker-compose pull chamcong
docker compose up -d 2>/dev/null || docker-compose up -d
docker image prune -f >/dev/null
