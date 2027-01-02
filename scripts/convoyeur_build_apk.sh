#!/usr/bin/env bash
# Compile l'APK Rakieta Convoyeur et le publie sous assets/convoyeur/app/
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
export GIT_CONFIG_COUNT=1
export GIT_CONFIG_KEY_0=safe.directory
FLUTTER_ROOT="${FLUTTER_ROOT:-/opt/flutter}"
export GIT_CONFIG_VALUE_0="$FLUTTER_ROOT"
export PATH="${FLUTTER_ROOT}/bin:${ANDROID_HOME:-/opt/android-sdk}/cmdline-tools/latest/bin:${ANDROID_HOME:-/opt/android-sdk}/platform-tools:${PATH:-}"
export ANDROID_HOME="${ANDROID_HOME:-/opt/android-sdk}"
export ANDROID_SDK_ROOT="${ANDROID_SDK_ROOT:-$ANDROID_HOME}"
export JAVA_HOME="${JAVA_HOME:-/usr/lib/jvm/java-17-openjdk-amd64}"

PUBLIC_BASE="${CONVOYEUR_PUBLIC_BASE:-https://ticket.rakietabus.com}"
API_BASE="${CONVOYEUR_API_BASE:-${PUBLIC_BASE}/api/convoyeur}"
UPDATE_URL="${PUBLIC_BASE}/assets/convoyeur/app/version.json"
SANS_IMPRIMANTE="${CONVOYEUR_SANS_IMPRIMANTE:-false}"

cd "$ROOT/apps/convoyeur_mobile"
if [[ ! -f android/key.properties || ! -f android/app/upload-keystore.jks ]]; then
  echo "Signature release manquante : android/key.properties et android/app/upload-keystore.jks" >&2
  exit 1
fi
flutter pub get
flutter build apk --release \
  --dart-define="CONVOYEUR_API_BASE=$API_BASE" \
  --dart-define="CONVOYEUR_UPDATE_URL=$UPDATE_URL" \
  --dart-define="CONVOYEUR_SANS_IMPRIMANTE=$SANS_IMPRIMANTE"

OUT="$ROOT/assets/convoyeur/app"
mkdir -p "$OUT"
cp -f build/app/outputs/flutter-apk/app-release.apk "$OUT/rakieta-convoyeur.apk"
SHA256="$(sha256sum "$OUT/rakieta-convoyeur.apk" | awk '{print $1}')"
echo "$SHA256  $OUT/rakieta-convoyeur.apk" | tee "$OUT/rakieta-convoyeur.apk.sha256"

VERSION_NAME="$(grep -E '^version:' pubspec.yaml | head -1 | awk '{print $2}' | cut -d+ -f1)"
VERSION_CODE="$(grep -E '^version:' pubspec.yaml | head -1 | awk '{print $2}' | cut -d+ -f2)"
cat > "$OUT/version.json" <<EOF
{
  "versionName": "${VERSION_NAME}",
  "versionCode": ${VERSION_CODE},
  "apkUrl": "${PUBLIC_BASE}/assets/convoyeur/app/rakieta-convoyeur.apk",
  "sha256": "${SHA256}",
  "notes": "Faites votre arrêt de compte avant d'installer la mise à jour.",
  "publishedAt": "$(date -u +%Y-%m-%dT%H:%M:%SZ)"
}
EOF

echo "OK → ${PUBLIC_BASE}/assets/convoyeur/app/rakieta-convoyeur.apk (API ${API_BASE})"
echo "version.json → versionName=${VERSION_NAME} versionCode=${VERSION_CODE}"
