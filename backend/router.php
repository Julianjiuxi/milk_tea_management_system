<?php
// Local PHP development server: expose frontend assets and API scripts only.
$path=rawurldecode(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH) ?? '/');
if ($path==='/') { header('Location: /frontend/index.html'); return true; }
if (str_contains($path,'..') || str_contains($path,'\\')) { http_response_code(404); return true; }
if (preg_match('#^/frontend/[a-zA-Z0-9_./-]+$#',$path) && is_file(__DIR__.'/..'.$path)) return false;
if (preg_match('#^/backend/api/[a-z_]+\.php$#',$path) && is_file(__DIR__.'/..'.$path)) {
    require __DIR__.'/..'.$path; return true;
}
http_response_code(404); echo 'Not found'; return true;
