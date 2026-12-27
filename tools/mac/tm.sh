#!/bin/bash
# Cài, bật, tắt TestManagement trên máy Mac bằng Docker. Gọi qua install.command, start.command, stop.command ở gốc repo
# (docs/INSTALL-DOCKER.md). Mac chỉ có bash 3.2: không dùng cú pháp mới hơn. Thử: bash tools/mac/test.sh
set -uo pipefail
cd "$(dirname "$0")/../.." || exit 1

ACTION="${1:-install}"
WAIT="${TM_WAIT:-180}" # số giây chờ Docker và chờ web
DOCKER_URL='https://www.docker.com/products/docker-desktop/'
# Bấm đúp thì PATH có thể chưa có chỗ Docker Desktop đặt lệnh
export PATH="$PATH:/usr/local/bin:/opt/homebrew/bin:$HOME/.docker/bin:/Applications/Docker.app/Contents/Resources/bin"

step() { printf '\n\033[36m==> %s\033[0m\n' "$*"; }
ok() { printf '    \033[32m%s\033[0m\n' "$*"; }
note() { printf '    \033[33m%s\033[0m\n' "$*"; }
stop_setup() { # <vì sao dừng> [cách xử lý]...
    printf '\n\033[31mDỪNG LẠI: %s\033[0m\n' "$1"; shift
    for line in "$@"; do printf '  - %s\n' "$line"; done
    exit 1
}
open_url() { [ -n "${TM_NO_BROWSER:-}" ] || open "$1" >/dev/null 2>&1 || true; }

need_docker() {
    if ! command -v docker >/dev/null 2>&1; then
        open_url "$DOCKER_URL"
        stop_setup 'Máy chưa có Docker Desktop.' "Tải ở trang vừa mở: $DOCKER_URL" \
            'Chọn đúng loại chip: Apple silicon (M1 trở lên) hoặc Intel; xem ở menu Apple > Giới thiệu về máy Mac này (About This Mac)' \
            'Cài xong, mở Docker Desktop lên một lần rồi bấm đúp lại install.command'
    fi
    docker info >/dev/null 2>&1 && return

    note 'Docker Desktop chưa chạy: đang mở, chờ một chút'
    open -a Docker >/dev/null 2>&1 || true
    local end=$((SECONDS + WAIT))
    until docker info >/dev/null 2>&1; do
        [ "$SECONDS" -lt "$end" ] || stop_setup 'Docker Desktop chưa sẵn sàng.' \
            'Mở Docker Desktop, làm theo các bước nó hỏi, chờ tới khi báo đang chạy' 'Rồi bấm đúp lại file này'
        sleep 2
    done
}

web_id() { docker compose ps -aq web 2>/dev/null | head -n 1; }
web_running() { [ -n "$(docker compose ps -q --status running web 2>/dev/null)" ]; }

# Trình duyệt mở localhost có thể đi tới ::1 trước, nên cổng phải trống ở cả hai địa chỉ
port_taken() { (exec 3<>"/dev/tcp/127.0.0.1/$1") 2>/dev/null || (exec 3<>"/dev/tcp/::1/$1") 2>/dev/null; }

# Giữ cổng của lần trước; cổng đó đang do phần mềm khác dùng thì chọn cổng trống kế tiếp
pick_port() {
    local id old='' port
    id="$(web_id)"
    [ -z "$id" ] || old="$(docker inspect --format '{{range $p, $b := .HostConfig.PortBindings}}{{range $b}}{{.HostPort}} {{end}}{{end}}' "$id" 2>/dev/null | cut -d' ' -f1)"
    port="${TM_PORT:-${old:-8000}}"
    if ! { [ "$port" = "$old" ] && web_running; }; then
        local first="$port"
        while port_taken "$port"; do
            port=$((port + 1))
            [ "$port" -lt $((first + 200)) ] || stop_setup "Không còn cổng trống từ $first đến $((first + 199))."
        done
        [ "$port" = "$first" ] || note "Cổng $first đã có phần mềm khác dùng: chuyển sang cổng $port"
    fi
    export TM_PORT="$port"
}

wait_web() {
    local url="http://localhost:$TM_PORT" code='' end=$((SECONDS + WAIT))
    while [ "$SECONDS" -lt "$end" ]; do
        code="$(curl -s -o /dev/null -m 20 -w '%{http_code}' "$url/login")"
        case "$code" in 200 | 302)
            printf '\n\033[32mTestManagement đang chạy: %s\033[0m\n' "$url"
            echo 'Tắt: bấm đúp stop.command. Mở lại: bấm đúp start.command.'
            [ "$code" = 200 ] || note 'Bước cuối: tạo tài khoản Admin trên trang vừa mở.'
            open_url "$url"
            return ;;
        esac
        sleep 2
    done
    docker compose ps -a
    docker compose logs --tail 40
    stop_setup "Web không trả lời đúng ở cổng $TM_PORT (mã $code)." 'Xem các dòng phía trên, rồi bấm đúp lại install.command'
}

case "$ACTION" in
    install)
        echo 'CÀI ĐẶT TESTMANAGEMENT'
        echo "Thư mục: $PWD"
        # Người dùng đã cho phép install.command: hai file đi kèm khỏi bị macOS hỏi lại
        xattr -d com.apple.quarantine start.command stop.command 2>/dev/null || true
        step '1/3 Docker'; need_docker; ok 'Đạt'
        pick_port
        step '2/3 Dựng phần mềm (lần đầu mất vài phút, cần có mạng)'
        docker compose up -d --build || stop_setup 'Docker báo lỗi (xem các dòng phía trên).' \
            'Kiểm tra kết nối mạng rồi bấm đúp lại install.command, Docker làm tiếp từ chỗ dở'
        step '3/3 Khởi động'; wait_web
        ;;
    start)
        need_docker
        [ -n "$(web_id)" ] || stop_setup 'Chưa cài xong.' 'Bấm đúp install.command trước'
        pick_port
        docker compose up -d --no-build || stop_setup 'Docker báo lỗi (xem các dòng phía trên).' 'Bấm đúp install.command để dựng lại, dữ liệu giữ nguyên'
        wait_web
        ;;
    stop)
        if ! command -v docker >/dev/null 2>&1 || ! docker info >/dev/null 2>&1; then ok 'Docker không chạy nên TestManagement cũng đang tắt.'; exit 0; fi
        docker compose stop || stop_setup 'Không tắt được (xem các dòng phía trên).'
        ok 'Đã tắt. Dữ liệu giữ nguyên.'
        ;;
    *) stop_setup "Không có lệnh $ACTION." ;;
esac
