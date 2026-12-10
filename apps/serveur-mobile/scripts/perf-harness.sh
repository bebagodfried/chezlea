#!/usr/bin/env bash
#
# Reproducible performance harness for the server app.
# 1. Times a release JS bundle build on this machine.
# 2. Runs the pure JS benchmark (catalog filter, cart totals, order grouping,
#    ESC/POS rendering).
# 3. Prints the exact on-device procedure; device numbers must be copied into
#    the release sheet, never invented.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"
OUT="${PERF_OUT:-/tmp/opencode/chezlea-perf}"
mkdir -p "$OUT"

echo "== Release JS bundle (Android) =="
START="$(date +%s%3N)"
npx react-native bundle \
  --platform android \
  --dev false \
  --entry-file index.js \
  --bundle-output "$OUT/index.android.bundle" \
  --assets-dest "$OUT/assets" >/dev/null
END="$(date +%s%3N)"
echo "release_bundle_ms=$((END - START))"
echo "bundle_bytes=$(wc -c < "$OUT/index.android.bundle")"

echo
echo "== Pure JS benchmark =="
npx jest __tests__/perf.test.ts --runInBand

cat <<'EOF'

== On-device measurements (physical tablet, same APK) ==

Startup (cold, no Metro):
  adb shell am force-stop com.chezlea.serveur
  adb shell am start -W -n com.chezlea.serveur/.MainActivity
  # Report "TotalTime" and "WaitTime" from at least 5 runs.

Screen timings (development build, Metro connected):
  adb logcat -c
  npx react-native start
  npx react-native run-android
  # In another terminal:
  adb logcat -s ReactNativeJS:I | grep '\[perf\]'
  # Markers: app.mount, orders.first_data, catalog.first_data, cart.add

Rules for reporting:
  - List tablet model, Android version, build type and whether the API was
    served from the LAN or the internet.
  - Report median of 5 runs, not a single best run.
  - Do not compare numbers taken with Metro against release numbers.
  - Validate on a real Epson TM-T20III: paper width, accents, cut, and that
    "transmis" is followed by a visual paper check.
EOF
