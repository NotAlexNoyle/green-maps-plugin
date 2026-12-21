#!/bin/sh
# Install or update the Green Party Maps plugin.
# Usage: sudo ./install.sh [path-to-wordpress]    (default: /var/www/wordpress)
#    or: doas ./install.sh [path-to-wordpress]
set -eu

WP_PATH=${1:-/var/www/wordpress}
SRC=$(cd "$(dirname "$0")" && pwd)
DEST="$WP_PATH/wp-content/plugins/green-maps-plugin"
OWNER=www-data

die() { echo "install.sh: $*" >&2; exit 1; }

[ "$(id -u)" -eq 0 ] || die "run as root (sudo or doas)"
[ -f "$WP_PATH/wp-config.php" ] || die "no WordPress at $WP_PATH"
WP=$(command -v wp) || die "WP-CLI (wp) is not installed"
id "$OWNER" >/dev/null 2>&1 || die "user $OWNER does not exist"

# Run a command as $OWNER with whatever this system has. runuser needs no config when
# run as root; doas needs a rule like "permit nopass root as www-data" in doas.conf.
as_owner() {
    if command -v runuser >/dev/null; then
        runuser -u "$OWNER" -- "$@"
    elif command -v sudo >/dev/null; then
        sudo -u "$OWNER" -- "$@"
    elif command -v doas >/dev/null; then
        doas -u "$OWNER" -- "$@"
    else
        su -s /bin/sh "$OWNER" -c '"$0" "$@"' -- "$@"
    fi
}

# Only the files the plugin needs; notes and git history stay behind.
FILES="greenmaps.php greenmaps.js LICENSE README.md vendor/leaflet/leaflet.js vendor/leaflet/leaflet.css vendor/leaflet/LICENSE
vendor/leaflet/images/layers.png vendor/leaflet/images/layers-2x.png vendor/leaflet/images/marker-icon.png
vendor/leaflet/images/marker-icon-2x.png vendor/leaflet/images/marker-shadow.png"

for f in $FILES; do
    [ -f "$SRC/$f" ] || die "missing $f; run this from a full copy of the repository"
done

# Fresh copy each time, so files removed from the repo don't linger on the server.
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
for f in $FILES; do
    install -D -m 644 "$SRC/$f" "$TMP/$f"
done
chown -R "$OWNER:$OWNER" "$TMP"
chmod 755 "$TMP" "$TMP/vendor" "$TMP/vendor/leaflet" "$TMP/vendor/leaflet/images"

rm -rf "$DEST.new" "$DEST.old"
mv "$TMP" "$DEST.new"
trap - EXIT
[ -d "$DEST" ] && mv "$DEST" "$DEST.old"
mv "$DEST.new" "$DEST"

# Activate. If that fails, put the previous version back.
if ! as_owner "$WP" --path="$WP_PATH" plugin activate green-maps-plugin; then
    if [ -d "$DEST.old" ]; then
        rm -rf "$DEST"
        mv "$DEST.old" "$DEST"
        die "activation failed; the previous version was restored"
    fi
    die "activation failed; the new files are in $DEST"
fi
rm -rf "$DEST.old"
as_owner "$WP" --path="$WP_PATH" plugin status green-maps-plugin
echo "Done. Map page: $(as_owner "$WP" --path="$WP_PATH" option get home)/green-maps/"
