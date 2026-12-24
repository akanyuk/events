#!/usr/bin/env bash
# Opt in only on a disposable empty.sql installation with migration 03 and nginx.
set -euo pipefail
if [[ -z ${VIDEO_TEST_URL:-} ]]; then echo 'skip - set VIDEO_TEST_URL for a disposable demo site'; exit 77; fi
base=${VIDEO_TEST_URL%/}
case "$base" in http://127.0.0.1:*|http://localhost:*) ;; *) echo 'Use a local demo site'; exit 1 ;; esac
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
editor="$base/admin/works?action=video&record_id=1"
call() {
    local expected=$1 status
    shift
    status=$(curl -sS -b "$tmp/admin" -H 'X-Requested-With: XMLHttpRequest' -o "$tmp/result" -w '%{http_code}' "$@")
    [[ $status == "$expected" ]] || { echo "not ok - expected $expected, got $status"; exit 1; }
}
post() { local code=$1; shift; call "$code" "$editor" "$@"; }
start() {
    post 200 -F op=start -F filename="${1:-demo.mp4}" -F filesize="$size" -F 'title=Test video'
    token=$(jq -er '.token' "$tmp/result")
}
chunk() { post 200 -F op=chunk -F token="$token" -F offset="$1" -F "chunk=@$2"; }
finish() { post "$1" -F op=finish -F token="$token"; }
activity() { call 200 "$base/admin/works_activity?action=list&work_id=1"; }
check_activity() {
    activity
    jq -e --argjson count "$((initial_activity + $1))" --arg message "${2:-}" '
        (.records | length) == $count and
        ($message == "" or (.records[-1] |
            .is_message == false and .is_new == false and .message == $message))
    ' "$tmp/result" >/dev/null || { echo "not ok - expected $1 new Activity entries (${2:-})"; exit 1; }
}
curl -fsS -c "$tmp/admin" -d 'login=1&username=admin&password=admin' "$base/admin" >/dev/null
call 200 "$base/admin/monitoring"
activity
initial_activity=$(jq -er '.records | length' "$tmp/result")
post 405
post 400 -F op=start -F filename=wrong.mp4 -F filesize=268435457
post 400 -F op=start -F filename=wrong.avi -F filesize=10
post 400 -F op=start -F $'filename=demo\xf0\x90\x80\x80.mp4' -F filesize=10
post 400 -F op=link -F 'url=ftp://example.com/clip.mp4'
jq -e '.errors.general == "Enter a valid http:// or https:// link."' "$tmp/result" >/dev/null
post 400 -F op=link -F 'url=http://example.com:8080/clip.mp4'
post 400 -F op=link -F 'url=http://user:pass@example.com/clip.mp4'
post 400 -F op=link
size=10
start
post 200 -F op=cancel -F token="$token"
finish 400
start
printf 'not a film' > "$tmp/bad"
chunk 0 "$tmp/bad"
finish 400
check_activity 0
echo 'ok - rejects invalid uploads and cancelled sessions without Activity'
ffmpeg -loglevel error -f lavfi -i testsrc2=size=480x270:rate=30 -f lavfi -i sine -t 8 -c:v libx264 -preset ultrafast -c:a aac -movflags +faststart "$tmp/clip.mp4"
size=$(wc -c < "$tmp/clip.mp4")
((size > 1048576))
split -b 1048576 "$tmp/clip.mp4" "$tmp/part-"
ids=()
for n in 1 2 3; do
    start
    offset=0
    for part in "$tmp"/part-*; do
        chunk "$offset" "$part"
        chunk "$offset" "$part"
        offset=$((offset + $(wc -c < "$part")))
        jq -e ".offset == $offset" "$tmp/result" >/dev/null
    done
    finish 200
    finish 200
    jq -e "(.videos | length) == $n and .videos[-1].title == \"\"" "$tmp/result" >/dev/null
    post 200 -F op=cancel -F token="$token"
    jq -e ".published == true and (.videos | length) == $n" "$tmp/result" >/dev/null
    id=$(jq -er '.videos[-1].id' "$tmp/result")
    ids+=("$id")
    check_activity "$n" 'The video "demo.mp4" was uploaded by the organizer'
done
post 400 -F op=start -F filename=four.mp4 -F filesize=1
call 206 -H 'Range: bytes=100-199' "$base/work_video?id=$id"
dd if="$tmp/clip.mp4" bs=1 skip=100 count=100 status=none | cmp - "$tmp/result"
[[ $(curl -sS -o /dev/null -w '%{http_code}' "$base/work_video?id=$id") == 404 ]]
echo 'ok - retry, quota, private preview and Range'
post 200 -F op=title -F id="$id" -F 'title=Renamed'
jq -e '.videos[-1].title == "Renamed"' "$tmp/result" >/dev/null
check_activity 3
post 200 -F op=delete -F id="${ids[0]}"
check_activity 4 'The video "demo.mp4" was deleted'
post 404 -F op=delete -F id="${ids[0]}"
check_activity 4
for i in 1 2; do
    id=${ids[$i]}
    call 200 -d "id=$id" "$base/admin/monitoring?action=delete"
    call 404 "$base/work_video?id=$id"
    check_activity "$((4 + i))" 'The video "demo.mp4" was deleted'
done
echo 'ok - one Activity entry per upload and deletion, none for title or failed deletion'

# Optional: serve a valid MP4 named import.mp4 to the PHP container over HTTP.
if [[ -n ${VIDEO_TEST_IMPORT_URL:-} ]]; then
    post 200 -F op=link --form-string "url=$VIDEO_TEST_IMPORT_URL"
    id=$(jq -er '.videos[-1].id' "$tmp/result")
    check_activity 7 'The video "import.mp4" was uploaded by the organizer'
    post 200 -F op=delete -F id="$id"
    check_activity 8 'The video "import.mp4" was deleted'
    echo 'ok - URL import and deletion use the filename in Activity'
fi

# Optional: WebM upload (VP9 + Opus).
if ffmpeg -hide_banner -encoders 2>/dev/null | grep -q 'libvpx-vp9' && ffmpeg -hide_banner -encoders 2>/dev/null | grep -q 'libopus'; then
    ffmpeg -loglevel error -f lavfi -i testsrc2=size=480x270:rate=30 -f lavfi -i sine -t 8 -c:v libvpx-vp9 -b:v 300k -c:a libopus "$tmp/clip.webm"
    size=$(wc -c < "$tmp/clip.webm")
    ((size > 0))
    split -b 1048576 "$tmp/clip.webm" "$tmp/webm-part-"
    activity
    before=$(jq -er '.records | length' "$tmp/result")
    start demo.webm
    offset=0
    for part in "$tmp"/webm-part-*; do
        chunk "$offset" "$part"
        offset=$((offset + $(wc -c < "$part")))
    done
    finish 200
    id=$(jq -er '.videos[-1].id' "$tmp/result")
    check_activity "$((before - initial_activity + 1))" 'The video "demo.webm" was uploaded by the organizer'
    [[ $(curl -sS -o /dev/null -D - "$base/work_video?id=$id" | tr -d '\r' | grep -i '^Content-Type: video/webm$') ]]
    post 200 -F op=delete -F id="$id"
    check_activity "$((before - initial_activity + 2))" 'The video "demo.webm" was deleted'
    echo 'ok - WebM upload, Content-Type and deletion'
fi
