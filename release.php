<?php

declare(strict_types=1);

$root = __DIR__;
$main = (string)file_get_contents($root . '/padangkita-microsite-tags.php');
if (preg_match('/^\s*\*\s*Version:\s*(\S+)/m', $main, $match) !== 1) {
    fwrite(STDERR, "Version header not found.\n");
    exit(1);
}
$version = $match[1];
$slug = 'padangkita-microsite-tags';
$releaseDir = $root . '/releases';
if (!is_dir($releaseDir) && !mkdir($releaseDir, 0775, true)) {
    fwrite(STDERR, "Cannot create releases directory.\n");
    exit(1);
}
$zipPath = $releaseDir . '/' . $slug . '-' . $version . '.zip';
if (file_exists($zipPath)) {
    unlink($zipPath);
}
$includes = [
    'padangkita-microsite-tags.php',
    'index.php',
    'uninstall.php',
    'README.md',
    'CHANGELOG.md',
    'inc',
    'templates',
    'assets',
    'languages',
];
$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
    fwrite(STDERR, "Cannot create zip package.\n");
    exit(1);
}
foreach ($includes as $include) {
    $path = $root . '/' . $include;
    if (is_file($path)) {
        $zip->addFile($path, $slug . '/' . $include);
        continue;
    }
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($files as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $relative = substr($file->getPathname(), strlen($root) + 1);
        $zip->addFile($file->getPathname(), $slug . '/' . $relative);
    }
}
$zip->close();
echo $zipPath . PHP_EOL;
echo hash_file('sha256', $zipPath) . PHP_EOL;
