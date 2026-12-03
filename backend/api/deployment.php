<?php
declare(strict_types=1);
require_once __DIR__.'/../lib/bootstrap.php';
if (($_SERVER['REQUEST_METHOD']??'')!=='GET') json_fail('Method not allowed.',405);
// No credentials, database names, account details or server diagnostics.
json_ok(['deployment'=>application_deployment()]);
