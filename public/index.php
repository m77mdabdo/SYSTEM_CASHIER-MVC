<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\Http\Request;

require dirname(__DIR__) . '/vendor/autoload.php';

$app = Application::boot(dirname(__DIR__));
$app->handle(Request::fromGlobals($app->urlBasePath()))->send();
