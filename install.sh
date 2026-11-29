#!/data/data/com.termux/files/usr/bin/bash
# Install the latest CI-built Genisys GrassMC core without touching worlds/config/plugins.
set -eu

ROOT="$(cd -P "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO="Hivber/You-stupid-fucking-asshole-may-your-whole-family-die."
BASE_URL="https://github.com/${REPO}/releases/latest/download"
TMP_DIR="$ROOT/.install-tmp"

if [ -z "${PREFIX:-}" ] || [ ! -d "$PREFIX" ]; then
    echo "[ERROR] This installer currently supports Android Termux only."
    exit 1
fi
command -v curl >/dev/null 2>&1 || { echo "[ERROR] curl is required."; exit 1; }
command -v sha256sum >/dev/null 2>&1 || { echo "[ERROR] sha256sum is required (pkg install coreutils)."; exit 1; }

mkdir -p "$TMP_DIR"
trap 'rm -f "$TMP_DIR/PocketMine-MP.phar" "$TMP_DIR/PocketMine-MP.phar.sha256"' EXIT

echo "[INFO] Downloading latest Genisys GrassMC PHAR..."
curl -fL --retry 3 "$BASE_URL/PocketMine-MP.phar" -o "$TMP_DIR/PocketMine-MP.phar"
curl -fL --retry 3 "$BASE_URL/PocketMine-MP.phar.sha256" -o "$TMP_DIR/PocketMine-MP.phar.sha256"

(cd "$TMP_DIR" && sha256sum -c PocketMine-MP.phar.sha256) || {
    echo "[ERROR] PHAR SHA-256 verification failed; existing core was not changed."
    exit 1
}

if [ ! -s "$TMP_DIR/PocketMine-MP.phar" ]; then
    echo "[ERROR] Downloaded PHAR is empty."
    exit 1
fi

if [ -f "$ROOT/PocketMine-MP.phar" ]; then
    BACKUP="$ROOT/PocketMine-MP.phar.backup.$(date +%Y%m%d-%H%M%S)"
    cp -p "$ROOT/PocketMine-MP.phar" "$BACKUP"
    echo "[INFO] Existing core backed up to: $BACKUP"
fi

mv "$TMP_DIR/PocketMine-MP.phar" "$ROOT/PocketMine-MP.phar"
chmod 644 "$ROOT/PocketMine-MP.phar"
echo "[SUCCESS] New Genisys GrassMC PHAR installed."
echo "[INFO] Worlds, configuration, plugins and Mods directory were not modified."
