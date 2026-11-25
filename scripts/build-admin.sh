#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
case "${1:-}" in
 '') check_only=0 ;;
 --check-toolchain) check_only=1 ;;
 *) echo 'Usage: scripts/build-admin.sh [--check-toolchain]' >&2; exit 2 ;;
esac
if [ "$#" -gt 1 ]; then
 echo 'Usage: scripts/build-admin.sh [--check-toolchain]' >&2
 exit 2
fi
if [ -n "${SHOPWARE_CLI_BIN:-}" ]; then
 cli=$SHOPWARE_CLI_BIN
elif [ -x dev/bin/shopware-cli ]; then
 cli=$(pwd)/dev/bin/shopware-cli
else
 cli=shopware-cli
fi
if ! cli_path=$(command -v "$cli"); then
 echo 'Shopware CLI missing. Run scripts/setup.sh --prepare-only or set SHOPWARE_CLI_BIN.' >&2
 exit 1
fi
cli_version=$("$cli_path" --version)
"${PHP_BIN:-php}" -r '
if (!preg_match("/shopware-cli version ([0-9]+\\.[0-9]+\\.[0-9]+(?:-[0-9A-Za-z.-]+)?)/", $argv[1], $match) || version_compare($match[1], "0.21.0", "<")) {
 fwrite(STDERR, "Shopware CLI >=0.21.0 is required for the configured PHP 8.4 validation.\n");
 exit(1);
}
' "$cli_version"
if [ "$check_only" -eq 1 ]; then exit 0; fi
SHOPWARE_ADMIN_BUILD_ONLY_EXTENSIONS=1 "$cli_path" extension build .
# The CLI also emits Core Storefront metadata into a standalone extension tree.
# It is not part of this plugin; remove only the two recognized generated files.
"${PHP_BIN:-php}" -r '
$root=getcwd()."/src/Storefront";
if (!is_dir($root)) { exit(0); }
$expected=["Resources/public/administration/.vite/entrypoints.json","Resources/public/administration/.vite/manifest.json"];
$iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS));
foreach($iterator as $file){$relative=substr($file->getPathname(),strlen($root)+1);if(!in_array($relative,$expected,true)){throw new RuntimeException("Unexpected Storefront output; review before packaging");}}
$entry=json_decode(file_get_contents($root."/".$expected[0]),true,512,JSON_THROW_ON_ERROR);
$manifest=json_decode(file_get_contents($root."/".$expected[1]),true,512,JSON_THROW_ON_ERROR);
if(($entry["base"]??null)!=="/bundles/storefront/administration/" || ($manifest["main.js"]["file"]??null)!=="js/storefront.js"){throw new RuntimeException("Unrecognized Core build metadata");}
foreach($expected as $file){unlink($root."/".$file);}
$dirs=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
foreach($dirs as $dir){if($dir->isDir()){rmdir($dir->getPathname());}}
rmdir($root);
'
