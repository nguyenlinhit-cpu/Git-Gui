#!/usr/bin/env bash
# Test toàn bộ API của Git GUI qua server thật (php -S + curl).
#
# An toàn khi chạy:
# - Mọi repo thử nằm trong một thư mục tạm (mktemp), xoá khi kết thúc.
# - Cấu hình git global trỏ vào file tạm (GIT_CONFIG_GLOBAL), KHÔNG đụng ~/.gitconfig.
# - Server chạy cổng riêng (mặc định 8799) và được tắt theo đúng PID.
#
# Cách chạy (từ thư mục gốc dự án):
#   bash Phase1/LinhTest/api-smoke-test.sh
#   PORT=8800 bash Phase1/LinhTest/api-smoke-test.sh   # đổi cổng nếu 8799 bận
set -u

PROJECT=$(cd "$(dirname "$0")/../.." && pwd)
PORT=${PORT:-8799}
B="localhost:$PORT"
TMP=$(mktemp -d)
R="$TMP/repo"          # repo thử chính
EMPTY="$TMP/empty"     # repo chưa có commit
J='Content-Type: application/json'
PASS=0
FAIL=0
SP=

cleanup() {
    [ -n "$SP" ] && kill "$SP" 2>/dev/null && wait "$SP" 2>/dev/null
    rm -rf "$TMP"
}
trap cleanup EXIT

# Cô lập cấu hình git.
export GIT_CONFIG_GLOBAL="$TMP/gitconfig"
export GIT_CONFIG_NOSYSTEM=1
: > "$GIT_CONFIG_GLOBAL"

# check <tên> <chuỗi phải có trong kết quả> <kết quả>
check() {
    if [[ "$3" == *"$2"* ]]; then
        PASS=$((PASS + 1)); echo "  PASS  $1"
    else
        FAIL=$((FAIL + 1)); echo "  FAIL  $1"; echo "        cần có: $2"; echo "        nhận:   ${3:0:300}"
    fi
}
get()  { curl -s -G "$B$1" "${@:2}"; }
post() { curl -s -X POST "$B$1" -H "$J" -d "$2"; }
json() { printf '%s' "$1" | sed 's/\\/\\\\/g; s/"/\\"/g'; }   # escape chuỗi cho JSON

if ! command -v php >/dev/null || ! command -v curl >/dev/null || ! command -v git >/dev/null; then
    echo "Cần có php, curl và git trong PATH." >&2; exit 2
fi
if [ ! -f "$PROJECT/vendor/autoload.php" ]; then
    echo "Chưa có vendor/. Chạy 'composer install' trước." >&2; exit 2
fi

mkdir -p "$R" "$EMPTY"
echo "a" > "$R/a.txt"
echo "*.log" > "$R/.gitignore"
echo "x" > "$R/debug.log"
RJ=$(json "$R")

cd "$PROJECT" || exit 2
GIT_GUI_ALLOWED_ROOTS="$TMP" php -S "$B" -t frontend/public backend/router.php >"$TMP/server.log" 2>&1 &
SP=$!
for _ in $(seq 50); do curl -s -o /dev/null "$B/" && break; sleep 0.1; done

echo "== Kiểm tra & chọn thư mục"
check "check: thư mục chưa phải repo"        '"isRepository":false'  "$(get /api/check --data-urlencode "cwd=$R")"
check "check: thư mục ngoài vùng bị từ chối" 'nằm ngoài danh sách'   "$(get /api/check --data-urlencode "cwd=/etc")"
check "browse: danh sách gốc có thư mục tạm" "$(basename "$TMP")"    "$(get /api/browse)"
check "browse: liệt kê thư mục con"          '"name":"repo"'          "$(get /api/browse --data-urlencode "path=$TMP")"

echo "== Init"
check "init + add tất cả"                    '"staged":[".gitignore","a.txt"]' "$(post /api/init "{\"cwd\":\"$RJ\",\"addAll\":true}")"
check "init lần 2 bị từ chối"                'đã nằm trong một repo'  "$(post /api/init "{\"cwd\":\"$RJ\"}")"
check "init nhánh sai tên bị từ chối"        '"ok":false'             "$(post /api/init "{\"cwd\":\"$(json "$EMPTY")\",\"initialBranch\":\"a..b\"}")"
check "init repo rỗng (không add)"           '"ok":true'              "$(post /api/init "{\"cwd\":\"$(json "$EMPTY")\"}")"
check "status: nhánh repo mới là main"       '"branch":"main"'        "$(get /api/status --data-urlencode "cwd=$R")"

echo "== Danh tính git"
check "identity: chưa cấu hình"              '"configured":false'     "$(get /api/identity)"
check "commit bị chặn khi chưa có tên/email" 'Chưa cấu hình user.name và user.email' "$(post /api/commit "{\"cwd\":\"$RJ\",\"message\":\"m1\"}")"
check "identity: email sai bị từ chối"       'Email không hợp lệ'     "$(post /api/identity '{"name":"Test","email":"sai"}')"
check "identity: lưu tên/email"              '"configured":true'      "$(post /api/identity '{"name":"Người Test","email":"test@example.test"}')"

echo "== Commit"
C1=$(post /api/commit "{\"cwd\":\"$RJ\",\"message\":\"Commit đầu tiên\"}")
check "commit lần 1"                          '"shortHash"'            "$C1"
H1=$(printf '%s' "$C1" | grep -o '"hash":"[0-9a-f]*"' | cut -d'"' -f4)
check "commit khi không có gì"                'Không có gì để commit'  "$(post /api/commit "{\"cwd\":\"$RJ\",\"message\":\"x\"}")"
check "commit nội dung rỗng"                  'không được để trống'    "$(post /api/commit "{\"cwd\":\"$RJ\",\"message\":\"   \"}")"

echo "== Sửa file, status, diff, add"
echo "b" >> "$R/a.txt"; echo "c" > "$R/c.txt"
S=$(get /api/status --data-urlencode "cwd=$R")
check "status: a.txt chưa add"               '"unstaged":["a.txt"]'   "$S"
check "status: c.txt chưa theo dõi"          '"untracked":["c.txt"]'  "$S"
check "diff chưa add có dòng +b"             '+b'                     "$(get /api/diff --data-urlencode "cwd=$R" -d mode=worktree)"
check "add tất cả"                            '"mode":"all"'           "$(post /api/add "{\"cwd\":\"$RJ\",\"all\":true}")"
check "diff đã add có c.txt"                  '"path":"c.txt"'         "$(get /api/diff --data-urlencode "cwd=$R" -d mode=staged)"
C2=$(post /api/commit "{\"cwd\":\"$RJ\",\"message\":\"Sửa a, thêm c\"}")
check "commit lần 2"                          '"shortHash"'            "$C2"
H2=$(printf '%s' "$C2" | grep -o '"hash":"[0-9a-f]*"' | cut -d'"' -f4)

echo "== Log, diff giữa 2 commit, blame"
L=$(get /api/log --data-urlencode "cwd=$R")
check "log: commit mới nhất ở đầu"            '"subject":"Sửa a, thêm c"' "${L:0:400}"
check "log: có commit đầu tiên"               '"subject":"Commit đầu tiên"' "$L"
check "log: phân trang skip=1"                'Commit đầu tiên'        "$(get /api/log --data-urlencode "cwd=$R" -d limit=1 -d skip=1)"
check "log: repo chưa commit trả rỗng"        '"commits":[]'           "$(get /api/log --data-urlencode "cwd=$EMPTY")"
check "diff giữa 2 commit"                    '"path":"c.txt"'         "$(get /api/diff --data-urlencode "cwd=$R" -d mode=commits -d "from=$H1" -d "to=$H2")"
check "diff commit đầu (so với cây rỗng)"     '"path":"a.txt"'         "$(get /api/diff --data-urlencode "cwd=$R" -d mode=commits -d from=4b825dc642cb6eb9a060e54bf8d69288fbee4904 -d "to=$H1")"
echo "d" >> "$R/a.txt"
B1=$(get /api/blame --data-urlencode "cwd=$R" -d file=a.txt)
check "blame: dòng 1 thuộc commit 1"          "\"shortHash\":\"${H1:0:7}\"" "$B1"
check "blame: dòng chưa commit"               '"shortHash":"0000000"'  "$B1"
check "blame: giới hạn dòng 2-2"              '"content":"b"'          "$(get /api/blame --data-urlencode "cwd=$R" -d file=a.txt -d lineStart=2 -d lineEnd=2)"
check "blame: thiếu tham số file"             'Thiếu tham số file'     "$(get /api/blame --data-urlencode "cwd=$R")"
check "blame: file không tồn tại"             'no such path'           "$(get /api/blame --data-urlencode "cwd=$R" -d file=khong-co.txt)"

echo "== Bảo mật & lỗi request"
check "Origin lạ bị chặn"                     'Request từ trang khác bị chặn' "$(curl -s -X POST "$B/api/init" -H "$J" -H 'Origin: https://evil.example' -d '{}')"
check "POST text/plain bị chặn"               'Yêu cầu Content-Type'     "$(curl -s -X POST "$B/api/init" -H 'Content-Type: text/plain' -d '{}')"
check "Host lạ bị chặn"                       'Host không được phép'   "$(curl -s "$B/api/check" -H 'Host: evil.example')"
check "sai method trả 405"                    '405'                    "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$B/api/status" -H "$J" -d '{}')"
check "JSON hỏng"                             'JSON không hợp lệ'      "$(post /api/add '{hong')"
check "trang chính tải được"                  '200'                    "$(curl -s -o /dev/null -w '%{http_code}' "$B/")"

echo
echo "Kết quả: $PASS PASS, $FAIL FAIL"
[ "$FAIL" -eq 0 ]
