#!/bin/bash
# Thử bản Docker từ đầu tới cuối (.github/workflows/docker.yml): cài, tạo Admin, đăng nhập, dựng lại, dữ liệu còn nguyên
set -euo pipefail
cd "$(dirname "$0")/.."
export TM_PORT="${TM_PORT:-8000}"
# Windows: python3 có khi chỉ là lối tắt mở Microsoft Store
PY=python3; "$PY" -c '' 2>/dev/null || PY=python
URL="http://localhost:$TM_PORT"; JAR="$(mktemp)"; PASS="Thu-$(openssl rand -hex 8)-Aa1"

say() { echo "==> $*"; }
fail() { echo "HONG: $*"; docker compose ps -a; docker compose logs --tail 60; exit 1; }
wait_for() { # <đường dẫn> <mã mong đợi>
    for _ in $(seq 60); do
        [ "$(curl -s -o /dev/null -w '%{http_code}' "$URL$1")" = "$2" ] && return
        sleep 2
    done
    fail "$1 khong tra ve $2"
}
xsrf() { curl -s -o /dev/null -b "$JAR" -c "$JAR" "$URL$1"; local v; v="$(awk '$6 == "XSRF-TOKEN" {print $7}' "$JAR")"; "$PY" -c 'import sys, urllib.parse; print(urllib.parse.unquote(sys.argv[1]), end="")' "$v"; }
post() { local path=$1 page=$2 token; shift 2; token="$(xsrf "$page")"; curl -s -o /tmp/out.html -w '%{http_code} %{redirect_url}' -b "$JAR" -c "$JAR" -H "X-XSRF-TOKEN: $token" -H "Referer: $URL$page" "$@" "$URL$path"; }

say 'Dung va bat'; docker compose up -d --build
wait_for /install 200
curl -s "$URL/install" | grep -q 'ini:memory_limit' || fail 'trang cai dat khong co phan kiem tra'
if curl -s "$URL/install" | grep -qE '(&quot;|")ok(&quot;|"):false'; then fail 'co muc kiem tra khong dat'; fi

# app phải thấy đúng .env do setup tạo, mở trang không được ghi đè
docker compose exec -T -u www-data web sh -c 'test -f .env && grep -q ^APP_LOCAL_SETUP=true .env' || fail '.env bi ghi de'

say 'Tao Admin'
post /install /install --data-urlencode 'admin_name=Admin Thu' --data-urlencode 'admin_email=admin@example.com' \
    --data-urlencode "admin_password=$PASS" --data-urlencode "admin_password_confirmation=$PASS" --data 'demo=1' | tee /tmp/code.txt; echo
grep -q '^302 .*/login' /tmp/code.txt || fail 'khong gui duoc form cai dat'
wait_for /login 200
login() { : > "$JAR"; post /login /login --data-urlencode 'email=admin@example.com' --data-urlencode "password=$PASS"; echo; [ "$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -c "$JAR" "$URL/projects/DEMO")" = 200 ] || fail 'khong vao duoc du an mau'; }
login
docker compose exec -T worker php artisan schedule:list >/dev/null || fail 'worker khong chay'

say 'Dong ho gio Viet Nam, moc gio trong app khong lech'
for s in web worker db; do [ "$(docker compose exec -T "$s" date +%z)" = +0700 ] || fail "$s khong chay gio Viet Nam"; done
# moc gio vua ghi, doc lai phai trong vong 10 phut; ghi roi lay theo gio cua MariaDB phai hon 7 tieng
docker compose exec -T -e HOME=/tmp web php artisan tinker --execute='$at = App\Models\User::query()->max("created_at"); echo abs(now()->diffInMinutes($at)) < 10 && str_contains(DB::selectOne("select @@session.time_zone z")->z, "+00:00") ? "GIO DUNG" : "GIO SAI $at";' </dev/null | grep -q 'GIO DUNG' || fail 'moc gio bi lech'

say 'Tat han roi bat lai: du lieu con nguyen'
docker compose down; docker compose up -d --build; wait_for /login 200; login
docker compose ps -a
echo DAT
