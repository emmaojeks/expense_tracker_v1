<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

Auth::logout();
header('Location: index.php?logged_out=1');
exit;
