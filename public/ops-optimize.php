<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Output\BufferedOutput;

define('LARAVEL_START', microtime(true));

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$key = $_GET['key'] ?? '';

if (! is_string($key) || ! hash_equals('k7Rm2Qx9Lp4Nw6Hd', $key)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Not found.';
    exit;
}

set_time_limit(180);
header('Content-Type: text/plain; charset=UTF-8');

$commands = [
    'event:cache',
    'optimize:clear',
    'cache:clear',
    'config:clear',
    'route:clear',
    'view:clear',
    'optimize',
    'route:cache',
];

foreach ($commands as $command) {
    echo '$ php artisan '.$command.PHP_EOL;

    try {
        $buffer = new BufferedOutput;
        $exit = $kernel->call($command, [], $buffer);
        $output = trim($buffer->fetch());
        echo 'exit '.$exit.PHP_EOL;

        if ($output !== '') {
            echo $output.PHP_EOL;
        }
    } catch (Throwable $exception) {
        echo 'failed: '.$exception->getMessage().PHP_EOL;
    }

    echo PHP_EOL;
}

echo 'Finished.'.PHP_EOL;
