#!/bin/sh
# Builds the plugin package and a signed pkg repository. Runs on FreeBSD with git installed.
#
# Usage: scripts/build-repo.sh <private-key-file> <output-dir>

set -eu

# A stable branch, because master marks every build "-devel" and OPNsense hides
# remote -devel plugins.
PLUGINS_BRANCH=stable/26.7
PLUGIN_PATH=sysutils/notify-update

if [ $# -ne 2 ]; then
	echo "usage: $0 <private-key-file> <output-dir>" >&2
	exit 1
fi

ROOT=$(cd "$(dirname "$0")/.." && pwd)
KEY=$(realpath "$1")
mkdir -p "$2"
OUT=$(realpath "$2")

BUILD=$(mktemp -d)
trap 'rm -rf "$BUILD"' EXIT

git clone --quiet --depth 1 --branch "$PLUGINS_BRANCH" \
    https://github.com/opnsense/plugins.git "$BUILD/plugins"
rm -rf "$BUILD/plugins/$PLUGIN_PATH"
cp -R "$ROOT/$PLUGIN_PATH" "$BUILD/plugins/$PLUGIN_PATH"

make -C "$BUILD/plugins/$PLUGIN_PATH" package PLUGIN_DEVEL=

cp "$BUILD/plugins/$PLUGIN_PATH"/work/pkg/*.pkg "$OUT/"
cp "$ROOT/repo/notify-update.conf" "$OUT/"
openssl rsa -in "$KEY" -pubout -out "$OUT/notify-update.pub"
pkg repo "$OUT" "rsa:$KEY"
