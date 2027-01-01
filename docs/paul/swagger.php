<?php

// Optional local router for PHP's development server. No public Laravel route is added.
if (PHP_SAPI !== 'cli-server' || ($_SERVER['HTTP_HOST'] ?? '') !== '127.0.0.1:8184') {
    http_response_code(403);
    exit;
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path, '/api/v1/')) {
    require __DIR__.'/../../public/index.php';
    return;
}

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$dist = getenv('SWAGGER_UI_DIST');
if (!$dist || !is_file($dist.'/swagger-ui-bundle.js')) {
    http_response_code(503);
    exit('Set SWAGGER_UI_DIST as described in testing.md.');
}
$assets = [
    '/swagger-ui.css' => ['text/css', $dist.'/swagger-ui.css'],
    '/swagger-ui-bundle.js' => ['text/javascript', $dist.'/swagger-ui-bundle.js'],
    '/openapi-pr27.yaml' => ['application/yaml', __DIR__.'/openapi-pr27.yaml'],
    '/openapi.yaml' => ['application/yaml', __DIR__.'/openapi.yaml'],
];
if (isset($assets[$path])) {
    [$type, $filename] = $assets[$path];
    header('Content-Type: '.$type);
    readfile($filename);
    return;
}
if ($path !== '/') {
    http_response_code(404);
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>CampusCare API | Local Swagger UI</title>
  <link rel="stylesheet" href="/swagger-ui.css">
</head>
<body>
  <div id="swagger-ui"></div>
  <script src="/swagger-ui-bundle.js"></script>
  <script>
    SwaggerUIBundle({
      dom_id: '#swagger-ui',
      url: '<?= is_file(__DIR__.'/../../app/Http/Controllers/NotificationController.php') ? '/openapi-pr27.yaml' : '/openapi.yaml' ?>',
      validatorUrl: null,
      persistAuthorization: false,
      requestInterceptor(request) {
        if (new URL(request.url, location.href).origin !== location.origin) {
          throw new Error('This preview only calls the local CampusCare server.');
        }
        // Swagger can supply a lower-case accept key. Keep only one JSON preference.
        for (const key of Object.keys(request.headers)) {
          if (key.toLowerCase() === 'accept') delete request.headers[key];
        }
        request.headers.accept = 'application/json';
        request.headers['X-Requested-With'] = 'XMLHttpRequest';
        return request;
      }
    });
  </script>
</body>
</html>
