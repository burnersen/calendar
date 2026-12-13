#!/usr/bin/env bash
# Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
#
# Builds the release files into dist/:
#   calendar-vX.Y.Z.zip       the program with its dependencies, top folder "calendar/"
#   calendar-installer.php    the single file installer for this exact ZIP
#   SHA256SUMS.txt            checksums of both
#
# Usage: tools/build-release.sh 1.2.3
# Needs git, php, composer and zip. Uses the committed state (HEAD), never
# local changes or local data.

set -euo pipefail

VERSION="${1:-}"
if [[ ! "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
  echo "usage: $0 X.Y.Z" >&2
  exit 1
fi
REPO="${CAL_REPOSITORY:-burnersen/calendar}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BUILD="$ROOT/build"
APP="$BUILD/calendar"
DIST="$ROOT/dist"
ZIP="calendar-v$VERSION.zip"

rm -rf "$BUILD" "$DIST"
mkdir -p "$APP" "$DIST"

# 1. Only committed files.
git -C "$ROOT" archive --format=tar HEAD | tar -x -C "$APP"

# 2. Development files stay out of the release.
rm -rf "$APP/tests" "$APP/tools" "$APP/installer" "$APP/.github" \
       "$APP/phpstan.neon" "$APP/phpunit.xml" "$APP/.gitignore" "$APP/CLAUDE.md" "$APP/AGENTS.md" \
       "$APP/.gitattributes" "$APP/.editorconfig"

# 3. Dependencies without dev tools. A local vendor/ is reused when present
#    (composer then only removes the dev packages, no download needed).
if [[ -d "$ROOT/vendor" ]]; then
  cp -a "$ROOT/vendor" "$APP/vendor"
fi
if ! (cd "$APP" && composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet 2>/dev/null); then
  # A vendor/ without download sources (for example installed from git):
  # drop the dev packages by hand and only rebuild the autoloader.
  [[ -d "$APP/vendor" ]] || { echo "composer install failed" >&2; exit 1; }
  php -r '
    $lock = json_decode(file_get_contents($argv[1] . "/composer.lock"), true);
    foreach ($lock["packages-dev"] ?? [] as $p) { echo $p["name"], "\n"; }
  ' "$APP" | while read -r pkg; do rm -rf "$APP/vendor/$pkg"; done
  (cd "$APP" && composer dump-autoload --no-dev --optimize --no-interaction --quiet)
fi
rm -rf "$APP/vendor/bin"

# 4. The version lives in the Git tag only; write it into the program.
sed -i "s/public const VERSION = 'dev';/public const VERSION = '$VERSION';/" "$APP/src/Core/Version.php"
grep -q "VERSION = '$VERSION'" "$APP/src/Core/Version.php"

# 5. Empty data folder, protected.
mkdir -p "$APP/data"
printf 'Require all denied\n' > "$APP/data/.htaccess"
touch "$APP/data/index.html"
rm -f "$APP/config/config.php"

# 6. Sanity: every PHP file parses.
find "$APP/src" "$APP/public" "$APP/bin" -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null

# 7. ZIP with stable file order and dates.
find "$APP" -exec touch -h -d "@${SOURCE_DATE_EPOCH:-$(git -C "$ROOT" log -1 --format=%ct)}" {} +
(cd "$BUILD" && find calendar -type f -o -type l | LC_ALL=C sort | zip -q -X -@ "$DIST/$ZIP")

# 8. The single file installer, bound to this ZIP by its checksum.
SUM="$(sha256sum "$DIST/$ZIP" | cut -d' ' -f1)"
php -r '
  $tpl = file_get_contents($argv[1]);
  $out = strtr($tpl, ["__CAL_VERSION__" => $argv[2], "__CAL_ZIP_SHA256__" => $argv[3], "__CAL_REPOSITORY__" => $argv[4]]);
  file_put_contents($argv[5], $out);
' "$ROOT/installer/calendar-installer.php" "$VERSION" "$SUM" "$REPO" "$DIST/calendar-installer.php"
php -l "$DIST/calendar-installer.php" >/dev/null
# Everything in one file: the ZIP goes right after __halt_compiler();
# the installer checks it against CAL_ZIP_SHA256 before it unpacks.
grep -q '__halt_compiler();$' "$DIST/calendar-installer.php"
cat "$DIST/$ZIP" >> "$DIST/calendar-installer.php"
if grep -q "__CAL_" "$DIST/calendar-installer.php"; then
  echo "installer placeholders left" >&2
  exit 1
fi

# 9. Checksums.
(cd "$DIST" && sha256sum "$ZIP" calendar-installer.php > SHA256SUMS.txt)
cat "$DIST/SHA256SUMS.txt"
