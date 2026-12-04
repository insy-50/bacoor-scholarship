<?php
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($uri === '/' || $uri === '') {
    $file = __DIR__ . '/../pages/index.php';
} else {
    $cleanPath = ltrim($uri, '/');
    if (pathinfo($cleanPath, PATHINFO_EXTENSION) === '') {
        $cleanPath .= '.php';
    }
    $file = __DIR__ . '/../pages/' . $cleanPath;
}

if (file_exists($file) && is_file($file)) {
    chdir(dirname($file));
    require $file;
} else {
    http_response_code(404);
    echo "404 - Page Not Found";
}
