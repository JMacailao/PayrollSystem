<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Payroll\App;
use Payroll\Http\Request;

$config = require dirname(__DIR__) . '/config/config.php';
(new App($config))->handle(Request::fromGlobals())->send();
