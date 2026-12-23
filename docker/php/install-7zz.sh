#!/bin/sh
set -eu

if [ "$(uname -s)-$(uname -m)" != Linux-x86_64 ]; then
    echo '7zz requires Linux x86_64.' >&2
    exit 1
fi

version=26.06
sha256=2b539cf067b2ad48e1baa5093dbaa8818b73542d1222a0ffde9dc5f2922ea62e
archive="7z${version%.*}${version#*.}-linux-x64.tar.xz"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT

curl -fsSL --retry 3 "https://github.com/ip7z/7zip/releases/download/$version/$archive" -o "$tmp/$archive"
printf '%s  %s\n' "$sha256" "$tmp/$archive" | sha256sum -c -
# Install the statically linked standalone build under the standard command name.
tar -xJf "$tmp/$archive" -C "$tmp" 7zzs
install -Dm755 "$tmp/7zzs" "${DESTDIR:-}/usr/local/bin/7zz"
