<?php

use CodeIgniter\Boot;
use Config\Paths;

/*
 *---------------------------------------------------------------
 * CHECK PHP VERSION
 *---------------------------------------------------------------
 */

$minPhpVersion = '8.2'; // If you update this, don't forget to update `spark`.
if (version_compare(PHP_VERSION, $minPhpVersion, '<')) {
    $message = sprintf(
        'Your PHP version must be %s or higher to run CodeIgniter. Current version: %s',
        $minPhpVersion,
        PHP_VERSION,
    );

    header('HTTP/1.1 503 Service Unavailable.', true, 503);
    echo $message;

    exit(1);
}

/*
 *---------------------------------------------------------------
 * SET THE CURRENT DIRECTORY
 *---------------------------------------------------------------
 */

// Path to the front controller (this file)
define('FCPATH', __DIR__ . DIRECTORY_SEPARATOR);

// Serve the separate frontend folder before CodeIgniter handles API routes.
$frontendRoot = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'frontend';
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if (in_array($requestMethod, ['GET', 'HEAD'], true) && is_string($requestPath)) {
    $relativePath = rawurldecode(ltrim($requestPath, '/'));
    $relativePath = $relativePath === '' ? 'index.html' : str_replace('\\', '/', $relativePath);
    $segments = explode('/', $relativePath);

    if (!str_contains($relativePath, "\0") && !in_array('..', $segments, true)) {
        $frontendRootReal = realpath($frontendRoot);
        $candidate = $frontendRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $candidateReal = realpath($candidate);

        if (
            $frontendRootReal !== false
            && $candidateReal !== false
            && is_file($candidateReal)
            && str_starts_with($candidateReal, $frontendRootReal . DIRECTORY_SEPARATOR)
        ) {
            $extension = strtolower(pathinfo($candidateReal, PATHINFO_EXTENSION));
            $mimeTypes = [
                'css' => 'text/css',
                'html' => 'text/html',
                'ico' => 'image/x-icon',
                'js' => 'application/javascript',
                'json' => 'application/json',
                'svg' => 'image/svg+xml',
                'ttf' => 'font/ttf',
                'txt' => 'text/plain',
                'woff' => 'font/woff',
                'woff2' => 'font/woff2',
            ];
            $mime = $mimeTypes[$extension] ?? (mime_content_type($candidateReal) ?: 'application/octet-stream');

            header('Content-Type: ' . $mime);
            header('X-Content-Type-Options: nosniff');
            header('Content-Length: ' . filesize($candidateReal));
            if ($extension === 'js' && basename($candidateReal) === 'sw.js') {
                header('Cache-Control: no-cache');
            }

            if ($requestMethod !== 'HEAD') {
                readfile($candidateReal);
            }

            exit;
        }
    }
}

// Ensure the current directory is pointing to the front controller's directory
if (getcwd() . DIRECTORY_SEPARATOR !== FCPATH) {
    chdir(FCPATH);
}

/*
 *---------------------------------------------------------------
 * BOOTSTRAP THE APPLICATION
 *---------------------------------------------------------------
 * This process sets up the path constants, loads and registers
 * our autoloader, along with Composer's, loads our constants
 * and fires up an environment-specific bootstrapping.
 */

// LOAD OUR PATHS CONFIG FILE
// This is the line that might need to be changed, depending on your folder structure.
require FCPATH . '../app/Config/Paths.php';
// ^^^ Change this line if you move your application folder

$paths = new Paths();

// LOAD THE FRAMEWORK BOOTSTRAP FILE
require $paths->systemDirectory . '/Boot.php';

exit(Boot::bootWeb($paths));
