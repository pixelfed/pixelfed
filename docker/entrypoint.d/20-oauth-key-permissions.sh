#!/bin/sh
# Passport warns on every request when its signing keys are readable by
# other users. Keys usually live on the mounted storage volume, so the
# permissions are fixed here at container start rather than at build time.

STORAGE_DIR="${APP_BASE_DIR:-/var/www/html}/storage"

for key in "$STORAGE_DIR/oauth-private.key" "$STORAGE_DIR/oauth-public.key"; do
    [ -f "$key" ] || continue

    mode=$(stat -c '%a' "$key" 2>/dev/null) || continue
    case "$mode" in
        600|660) continue ;;
    esac

    if chmod 660 "$key" 2>/dev/null; then
        echo "Set $key permissions to 660 (was $mode)."
    else
        echo "Could not change $key permissions from $mode to 660; the file is owned by $(stat -c '%U' "$key"). Run: chmod 660 $key"
    fi
done
