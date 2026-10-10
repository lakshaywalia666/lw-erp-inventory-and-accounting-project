<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

/* Keep private/business-erp beside public_html, or configure ERP_PRIVATE_PATH. */
$applicationPath = getenv('ERP_PRIVATE_PATH') ?: dirname(__DIR__).'/private/business-erp';

if (! is_file($applicationPath.'/vendor/autoload.php')) {
    http_response_code(503);
    exit('Application dependencies are not installed.');
}

if (file_exists($maintenance = $applicationPath.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $applicationPath.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $applicationPath.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);
$app->handleRequest(Request::capture());
