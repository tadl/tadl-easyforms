#!/usr/bin/env bash
set -euo pipefail

project_dir=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
version=$(sed -n 's/^ \* Version:[[:space:]]*//p' "${project_dir}/tadl-easyforms.php" | head -n 1)

if [[ -z "${version}" ]]; then
	printf 'Could not determine plugin version.\n' >&2
	exit 1
fi

build_dir=$(mktemp -d "${TMPDIR:-/tmp}/tadl-easyforms-build.XXXXXX")
trap 'rm -rf "${build_dir}"' EXIT

mkdir -p "${build_dir}/tadl-easyforms" "${project_dir}/dist"
rsync -a \
	--exclude '.git' \
	--exclude '.gitignore' \
	--exclude '.build' \
	--exclude 'dist' \
	--exclude 'vendor' \
	--exclude 'tests' \
	--exclude 'composer.json' \
	--exclude 'composer.lock' \
	--exclude 'phpcs.xml.dist' \
	--exclude 'scripts' \
	"${project_dir}/" "${build_dir}/tadl-easyforms/"

archive="${project_dir}/dist/tadl-easyforms-${version}.zip"
rm -f "${archive}"
(
	cd "${build_dir}"
	zip -qr "${archive}" tadl-easyforms
)

printf 'Built %s\n' "${archive}"
