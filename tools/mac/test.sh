#!/bin/bash
# Thử tools/mac/tm.sh mà không cần Docker: lệnh docker, curl, open giả ghi lại những gì được gọi. Chạy trên máy Mac (bash 3.2)
# ở workflow docker, và chạy được ở Git Bash. Cài thật bằng Docker: docker/smoke.sh
set -euo pipefail
cd "$(dirname "$0")/../.."
T="$(mktemp -d)"; export T PATH="$T/bin:$PATH" TM_WAIT=3
mkdir "$T/bin"

cat > "$T/bin/docker" <<'STUB'
#!/bin/bash
echo "docker $* TM_PORT=${TM_PORT:-}" >> "$T/calls"
case "$*" in
    info) [ -f "$T/daemon" ] ;;
    'compose ps -aq web') [ ! -f "$T/installed" ] || echo web1 ;;
    'compose ps -q --status running web') [ ! -f "$T/running" ] || echo web1 ;;
    inspect*) cat "$T/installed" ;;
esac
STUB
printf '#!/bin/bash\nprintf %%s "$(cat "$T/code")"\n' > "$T/bin/curl"
printf '#!/bin/bash\necho "open $*" >> "$T/calls"\n[ "$*" != "-a Docker" ] || [ -f "$T/broken" ] || touch "$T/daemon"\n' > "$T/bin/open"
chmod +x "$T"/bin/*

fail() { echo "HONG: $1"; cat "$T/out" "$T/calls"; exit 1; }
reset() { rm -f "$T/daemon" "$T/installed" "$T/running" "$T/broken"; : > "$T/calls"; echo 302 > "$T/code"; }
run() { local want=$1 got=0; shift; "$@" > "$T/out" 2>&1 || got=$?; [ "$got" = "$want" ] || fail "$* thoat voi ma $got, can $want"; }
called() { grep -qF -- "$1" "$T/calls" || fail "khong goi: $1"; }
said() { grep -qF -- "$1" "$T/out" || fail "khong bao: $1"; }
busy() { (exec 3<>"/dev/tcp/127.0.0.1/$1") 2>/dev/null; }
free=18431; while busy $free || busy $((free + 1)); do free=$((free + 2)); done

echo '==> Docker chua mo: tu mo, dung, mo trinh duyet'
reset; run 0 env TM_PORT=$free ./install.command
called 'open -a Docker'; called "docker compose up -d --build TM_PORT=$free"; called "open http://localhost:$free"; said 'tạo tài khoản Admin'

echo '==> Docker khong len: dung lai, khong dung'
reset; touch "$T/broken"; run 1 ./install.command
said 'chưa sẵn sàng'; ! grep -q 'compose up' "$T/calls" || fail 'van dung khi Docker chua chay'

echo '==> Bat lai: giu cong cu, khong dung lai image'
reset; touch "$T/daemon"; echo "$free " > "$T/installed"; echo 200 > "$T/code"; run 0 ./start.command
called "docker compose up -d --no-build TM_PORT=$free"
! grep -q 'tạo tài khoản' "$T/out" || fail 'da cai roi ma con nhac tao Admin'

echo '==> Chua cai ma bat: chi cach cai'
reset; touch "$T/daemon"; run 1 ./start.command; said 'Bấm đúp install.command trước'

echo '==> Cong ban: chuyen cong ke tiep; cong do chinh minh giu thi khong doi'
PY=python3; "$PY" -c '' 2>/dev/null || PY=python
"$PY" -c "import http.server; http.server.HTTPServer(('127.0.0.1', $free), http.server.BaseHTTPRequestHandler).serve_forever()" & HOLD=$!
trap 'kill $HOLD 2>/dev/null || true' EXIT
for _ in 1 2 3 4 5 6 7 8 9 10; do busy $free && break; sleep 1; done
reset; touch "$T/daemon"; run 0 env TM_PORT=$free ./install.command; called "--build TM_PORT=$((free + 1))"; said "Cổng $free đã có phần mềm khác dùng"
reset; touch "$T/daemon" "$T/running"; echo "$free " > "$T/installed"; run 0 ./install.command; called "--build TM_PORT=$free"

echo '==> Web khong len: bao loi'
reset; touch "$T/daemon"; echo 500 > "$T/code"; run 1 env TM_PORT=$((free + 1)) ./install.command; said 'Web không trả lời đúng'

echo '==> Tat'
reset; run 0 ./stop.command; ! grep -q 'compose stop' "$T/calls" || fail 'goi tat khi Docker khong chay'
reset; touch "$T/daemon"; run 0 ./stop.command; called 'docker compose stop'

echo '==> Chua cai Docker: mo trang tai'
if [ ! -x /usr/local/bin/docker ] && [ ! -x /Applications/Docker.app/Contents/Resources/bin/docker ] && [ -x /usr/bin/xattr ]; then
    rm "$T/bin/docker"; reset; run 1 env PATH="$T/bin:/usr/bin:/bin" ./install.command
    said 'Máy chưa có Docker Desktop'; called 'open https://www.docker.com/products/docker-desktop/'
else echo '    bo qua: may nay co Docker'; fi
echo DAT
