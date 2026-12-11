<?php
declare(strict_types=1);

// Never show PHP errors (paths, SQL) to the browser; they go to the server error log.
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require dirname(__DIR__) . '/vendor/autoload.php';

use Payroll\App;
use Payroll\Http\Request;

$config = require dirname(__DIR__) . '/config/config.php';
(new App($config))->handle(Request::fromGlobals())->send();
