<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

header('Content-Type: text/plain; charset=utf-8');

$base = __DIR__;
$envFile = $base.'/ranaya/.env';
$env = [];

if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $env[trim($key)] = trim($value, " \t\n\r\0\x0B\"'");
    }
}

$expectedToken = (string) ($env['DEPLOY_CHECK_TOKEN'] ?? '');
$providedToken = (string) ($_GET['token'] ?? '');

if ($expectedToken === '' || ! hash_equals($expectedToken, $providedToken)) {
    http_response_code(404);
    exit("Not found\n");
}

echo "RANAYA deploy check\n";
echo 'PHP: '.PHP_VERSION."\n";

$directories = [
    'ranaya/storage/app/private',
    'ranaya/storage/fonts',
    'ranaya/storage/framework/cache/data',
    'ranaya/storage/framework/cache/locks',
    'ranaya/storage/framework/sessions',
    'ranaya/storage/framework/views',
    'ranaya/storage/logs',
    'ranaya/bootstrap/cache',
];

if (isset($_GET['fix'])) {
    echo "--- membuat folder yang hilang ---\n";
    foreach ($directories as $path) {
        $full = $base.'/'.$path;
        if (! is_dir($full)) {
            $ok = @mkdir($full, 0775, true);
            echo "mkdir {$path}: ".($ok ? 'dibuat' : 'GAGAL')."\n";
        }
        @chmod($full, 0775);
    }
}

$extensions = ['pdo_mysql', 'mbstring', 'openssl', 'dom', 'xml', 'fileinfo', 'ctype', 'tokenizer', 'session', 'gd', 'curl', 'zip'];

foreach ($extensions as $extension) {
    echo "ext {$extension}: ".(extension_loaded($extension) ? 'ok' : 'MISSING')."\n";
}

foreach ($directories as $path) {
    $full = $base.'/'.$path;
    echo "{$path}: ".(is_dir($full) ? (is_writable($full) ? 'writable' : 'NOT WRITABLE') : 'MISSING')."\n";
}

if ($env === []) {
    echo "env: MISSING (ranaya/.env)\n";
} else {
    echo 'env APP_ENV: '.($env['APP_ENV'] ?? '-')."\n";
    echo 'env APP_DEBUG: '.($env['APP_DEBUG'] ?? '-')."\n";
    echo 'env DB configured: '.(isset($env['DB_HOST'], $env['DB_DATABASE'], $env['DB_USERNAME']) ? 'yes' : 'no')."\n";
}

if (isset($env['DB_HOST'], $env['DB_DATABASE'], $env['DB_USERNAME'])) {
    try {
        $dsn = 'mysql:host='.$env['DB_HOST'].';port='.($env['DB_PORT'] ?? '3306').';dbname='.$env['DB_DATABASE'].';charset=utf8mb4';
        $pdo = new PDO($dsn, $env['DB_USERNAME'], $env['DB_PASSWORD'] ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 5,
        ]);
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        echo 'DB connection: OK ('.count($tables)." tables)\n";

        $columnChecks = [
            'orders' => 'payment_deadline_at',
            'order_businesses' => 'shipping_fee',
        ];

        foreach ($columnChecks as $table => $column) {
            $statement = $pdo->prepare("SHOW COLUMNS FROM `{$table}` LIKE ?");
            $statement->execute([$column]);
            echo "schema {$table}.{$column}: ".($statement->fetch() ? 'ok' : 'MISSING — jalankan ALTER TABLE')."\n";
        }

        $requiredTables = ['product_bundles', 'product_variants', 'vouchers', 'platform_settings', 'order_disputes', 'conversations', 'messages'];
        $missingTables = array_values(array_diff($requiredTables, $tables));
        echo 'missing tables: '.($missingTables === [] ? 'none' : implode(', ', $missingTables))."\n";
    } catch (Throwable $e) {
        echo "DB connection: ERROR (periksa kredensial database)\n";
    }
}

echo "--- boot test ---\n";
try {
    require_once $base.'/ranaya/vendor/autoload.php';
    $app = require_once $base.'/ranaya/bootstrap/app.php';
    $app->usePublicPath($base);
    $app->make(Kernel::class)->bootstrap();

    if (isset($_GET['migrate']) && isset($pdo)) {
        echo "--- menjalankan migrasi ---\n";
        $existingMigrations = $pdo->query('SELECT migration FROM `migrations`')->fetchAll(PDO::FETCH_COLUMN);
        $maxBatch = (int) $pdo->query('SELECT COALESCE(MAX(batch), 0) FROM `migrations`')->fetchColumn();
        $alreadyApplied = [
            '2026_12_18_024404_add_payment_deadline_to_orders_table' => ['orders', 'payment_deadline_at'],
            '2026_12_18_024405_add_shipping_fee_to_order_businesses_table' => ['order_businesses', 'shipping_fee'],
        ];
        foreach ($alreadyApplied as $migrationName => [$tbl, $col]) {
            if (! in_array($migrationName, $existingMigrations, true)) {
                $stmt = $pdo->prepare("SHOW COLUMNS FROM `{$tbl}` LIKE ?");
                $stmt->execute([$col]);
                if ($stmt->fetch()) {
                    $ins = $pdo->prepare('INSERT INTO `migrations` (`migration`, `batch`) VALUES (?, ?)');
                    $ins->execute([$migrationName, $maxBatch + 1]);
                    echo "marked existing: {$migrationName}\n";
                }
            }
        }
        Artisan::call('migrate', ['--force' => true]);
        echo Artisan::output();
    }

    $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
    $response = $kernel->handle(Request::create('/', 'GET'));
    echo 'HTTP / status: '.$response->getStatusCode()."\n";
    if ($response->getStatusCode() >= 500) {
        echo 'HTTP / snippet: '.substr(strip_tags((string) $response->getContent()), 0, 300)."\n";
    }
} catch (Throwable $e) {
    echo 'BOOT ERROR: '.get_class($e).': '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine()."\n";
}

$logFile = $base.'/ranaya/storage/logs/laravel.log';
if (is_file($logFile)) {
    $log = (string) file_get_contents($logFile);
    $parts = preg_split('/\n(?=\[\d{4}-\d{2}-\d{2})/', $log);
    $last = is_array($parts) ? trim((string) end($parts)) : '';
    echo "--- error terakhir (baris awal) ---\n";
    if (preg_match('/production\.ERROR:\s*([^\n]+)/', $last, $matches)) {
        echo 'PESAN: '.substr($matches[1], 0, 300)."\n";
    }
} else {
    echo "laravel.log: belum ada\n";
}
