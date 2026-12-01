#!/usr/bin/env bash

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
VERSION="$(sed -n 's/^ \* Version:[[:space:]]*\([^[:space:]]*\).*/\1/p' "$PROJECT_DIR/itcry-woo-pay.php" | head -n 1)"

if [[ -z "$VERSION" ]]; then
  echo "无法从 itcry-woo-pay.php 读取版本号。" >&2
  exit 1
fi

BUILD_DIR="$(mktemp -d)"
trap 'rm -rf "$BUILD_DIR"' EXIT

PACKAGE_DIR="$BUILD_DIR/itcry-woo-pay"
OUTPUT_DIR="$PROJECT_DIR/dist"
OUTPUT_FILE="$OUTPUT_DIR/itcry-woo-pay-v$VERSION.zip"

mkdir -p "$PACKAGE_DIR/includes" "$PACKAGE_DIR/assets" "$OUTPUT_DIR"
cp "$PROJECT_DIR/itcry-woo-pay.php" "$PROJECT_DIR/LICENSE" "$PROJECT_DIR/README.md" "$PACKAGE_DIR/"
cp -R "$PROJECT_DIR/includes/." "$PACKAGE_DIR/includes/"
cp -R "$PROJECT_DIR/assets/." "$PACKAGE_DIR/assets/"

rm -f "$OUTPUT_FILE"
(
  cd "$BUILD_DIR"
  zip -q -r "$OUTPUT_FILE" itcry-woo-pay
)

echo "已生成：$OUTPUT_FILE"
