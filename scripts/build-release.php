<?php
/**
 * Build an installable Directorist Elementor ZIP.
 */

declare(strict_types=1);

$root        = dirname(__DIR__);
$slug        = 'directorist-elementor';
$plugin_file = $root . '/directorist-elementor.php';
$build_dir   = $root . '/build';
$paths       = [
	'directorist-elementor.php',
	'assets',
	'inc',
	'languages',
	'templates',
];

if (! class_exists('ZipArchive')) {
	fwrite(STDERR, "ZipArchive is required to build the release package.\n");
	exit(1);
}

$plugin_source = file_get_contents($plugin_file);

if (false === $plugin_source || ! preg_match('/^[ \t\/*#@]*Version:\s*([^\s]+)/mi', $plugin_source, $matches)) {
	fwrite(STDERR, "Could not determine the plugin version.\n");
	exit(1);
}

$version = preg_replace('/[^A-Za-z0-9._-]/', '', $matches[1]);

if ('' === $version) {
	fwrite(STDERR, "The plugin version is invalid.\n");
	exit(1);
}

if (! is_dir($build_dir) && ! mkdir($build_dir, 0775, true) && ! is_dir($build_dir)) {
	fwrite(STDERR, "Could not create the build directory.\n");
	exit(1);
}

$archive_path = $build_dir . '/' . $slug . '-' . $version . '.zip';

if (is_file($archive_path) && ! unlink($archive_path)) {
	fwrite(STDERR, "Could not replace the existing release archive.\n");
	exit(1);
}

$zip = new ZipArchive();

if (true !== $zip->open($archive_path, ZipArchive::CREATE | ZipArchive::OVERWRITE)) {
	fwrite(STDERR, "Could not create the release archive.\n");
	exit(1);
}

$zip->addEmptyDir($slug);

foreach ($paths as $relative_path) {
	$absolute_path = $root . '/' . $relative_path;

	if (is_file($absolute_path)) {
		$zip->addFile($absolute_path, $slug . '/' . $relative_path);
		continue;
	}

	if (! is_dir($absolute_path)) {
		continue;
	}

	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($absolute_path, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::LEAVES_ONLY
	);

	foreach ($iterator as $file) {
		if (
			! $file->isFile()
			|| $file->isLink()
			|| str_starts_with($file->getBasename(), '.')
			|| 'map' === strtolower($file->getExtension())
		) {
			continue;
		}

		$file_path = $file->getPathname();
		$local_path = $slug . '/' . ltrim(str_replace('\\', '/', substr($file_path, strlen($root))), '/');
		$zip->addFile($file_path, $local_path);
	}
}

$zip->close();

printf("Build complete: %s\n", $archive_path);
