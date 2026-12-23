#!/bin/sh
# Запуск из корня репозитория при остановленной записи видео. Linux, GNU coreutils.
set -eu
old=var/protected_media/works_video
new=var/works_video
year=$(date +%Y)
fail() { echo "Ошибка: $*" >&2; exit 1; }
exists() { [ -e "$1" ] || [ -L "$1" ]; }

for dir in "$old" "$old/files" "$old/pending" "$new" "$new/$year" "$new/pending" "$new/locks"; do
    [ ! -L "$dir" ] || fail "Символическая ссылка: $dir"
done
reference=$old
if ! exists "$old"; then
    if [ -d "$new/pending" ] && [ -d "$new/locks" ]; then
        echo 'Миграция уже выполнена. Перенесено: 0.'
        exit 0
    fi
    # До первой загрузки каталог works_video мог ещё не создаваться.
    reference=var/protected_media
    [ -d "$reference" ] || fail "Не найден $reference. Запустите из корня репозитория."
elif [ ! -d "$old" ] || [ ! -w "$old" ]; then
    fail "Проверьте права на $old"
fi
[ -w var ] || fail 'Проверьте права на var'

# Сначала проверить весь набор, затем перемещать без перезаписи.
transfer() {
    for src in "$old/files/"*.mp4 "$old/pending/"* "$old/pending/".[!.]* "$old/pending/"..?*; do
        exists "$src" || continue
        case "$src" in
            "$old/files/"*) dst="$new/$year/${src##*/}" ;;
            *) dst="$new/pending/${src##*/}" ;;
        esac
        if exists "$dst"; then fail "Уже существует $dst"; fi
        if [ "$1" = move ]; then
            mv -nT -- "$src" "$dst"
            if exists "$src"; then fail "Не перенесён $src"; fi
            count=$((count + 1))
        fi
    done
}
transfer check
for dir in "$new" "$new/$year" "$new/pending" "$new/locks"; do
    mkdir -p "$dir"
    chown --reference="$reference" "$dir" || fail "Недостаточно прав для назначения владельца $dir"
    chmod --reference="$reference" "$dir"
done
count=0
transfer move
for dir in "$old/files" "$old/pending"; do
    if [ -d "$dir" ]; then rmdir "$dir"; fi
done
for lock in "$old"/lock-*; do
    suffix=${lock##*/lock-}
    case "$suffix" in ''|*[!0-9]*) continue ;; esac
    rm -f -- "$lock"
done
if [ -d "$old" ]; then rmdir "$old"; fi
echo "Перенесено файлов (включая pending): $count. Каталог видео: $new/$year"
