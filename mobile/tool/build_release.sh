#!/usr/bin/env bash
# Construit l'application NISI'S Transfert pour la PRODUCTION (ou le test).
#
#   ./tool/build_release.sh            -> APK + AAB Android, serveur de production
#   ./tool/build_release.sh test       -> APK Android pointant sur le serveur de test
#   ./tool/build_release.sh prod ios   -> archive iOS (sur un Mac avec Xcode)
#
# L'adresse de l'API est injectée au moment du build (--dart-define) :
# lib/config.dart garde le serveur de test par défaut pour le développement.
set -euo pipefail
cd "$(dirname "$0")/.."

ENV="${1:-prod}"
TARGET="${2:-android}"
case "$ENV" in
  prod) API="https://nisisbusiness.com/nisistransfert/api" ;;
  test) API="https://nisisbusiness.com/nisistransfert-test/api" ;;
  *) echo "Usage : $0 [prod|test] [android|ios]" >&2; exit 1 ;;
esac
DEFINES=(--dart-define=API_BASE_URL="$API")

echo "==> Build $ENV ($TARGET) — API : $API"
flutter pub get
case "$TARGET" in
  android)
    flutter build apk --release "${DEFINES[@]}"
    echo "✔ APK : build/app/outputs/flutter-apk/app-release.apk"
    if [[ "$ENV" == prod ]]; then
      flutter build appbundle --release "${DEFINES[@]}"
      echo "✔ AAB (Play Store) : build/app/outputs/bundle/release/app-release.aab"
    fi
    ;;
  ios)
    flutter build ipa --release "${DEFINES[@]}"
    echo "✔ IPA : build/ios/ipa/"
    ;;
  *) echo "Cible inconnue : $TARGET (android|ios)" >&2; exit 1 ;;
esac
