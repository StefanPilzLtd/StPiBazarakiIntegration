#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
SHOPWARE_ADMIN_BUILD_ONLY_EXTENSIONS=1 shopware-cli extension build .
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
