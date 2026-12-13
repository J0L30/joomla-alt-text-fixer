#!/bin/sh
# Builds com_lycoraxalt.zip, plg_system_lycoraxalt.zip and pkg_lycoraxalt-<version>.zip into dist/.
set -e
cd "$(dirname "$0")/.."
ROOT=$(pwd)
V=$(sed -n 's:.*<version>\(.*\)</version>.*:\1:p' src/pkg/pkg_lycoraxalt.xml)
rm -rf dist build && mkdir -p dist build/pkg/packages
export TZ=UTC
# Fixed timestamps so the same source gives the same zip.
find src LICENSE.txt -exec touch -d '2026-12-13 00:00:00' {} +
(cd src/com_lycoraxalt && cp -p "$ROOT/LICENSE.txt" admin/LICENSE.txt && zip -qrX -D "$ROOT/build/pkg/packages/com_lycoraxalt.zip" lycoraxalt.xml admin media && rm admin/LICENSE.txt)
(cd src/plg_system_lycoraxalt && cp -p "$ROOT/LICENSE.txt" LICENSE.txt && zip -qrX -D "$ROOT/build/pkg/packages/plg_system_lycoraxalt.zip" lycoraxalt.xml LICENSE.txt services src language && rm LICENSE.txt)
cp -r src/pkg/pkg_lycoraxalt.xml src/pkg/script.php src/pkg/language LICENSE.txt build/pkg/
find build -exec touch -d '2026-12-13 00:00:00' {} +
cp build/pkg/packages/*.zip dist/
(cd build/pkg && zip -qrX -D "$ROOT/dist/pkg_lycoraxalt-$V.zip" pkg_lycoraxalt.xml script.php language packages LICENSE.txt)
rm -rf build
cd dist && sha256sum *.zip > SHA256SUMS.txt && ls -l *.zip && cat SHA256SUMS.txt
