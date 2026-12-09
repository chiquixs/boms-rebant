<?php

use App\Models\Platform;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\E2eDatabase;

$baseDir = dirname(__DIR__);
$sqlitePath = $baseDir.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'e2e.sqlite';

if (! file_exists($sqlitePath)) {
    touch($sqlitePath);
}

putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$sqlitePath);
putenv('DB_URL=');
putenv('CACHE_STORE=database');
putenv('SESSION_DRIVER=file');
putenv('MAIL_MAILER=array');

$_ENV['DB_CONNECTION'] = 'sqlite';
$_ENV['DB_DATABASE'] = $sqlitePath;
$_ENV['DB_URL'] = '';
$_ENV['CACHE_STORE'] = 'database';
$_ENV['SESSION_DRIVER'] = 'file';
$_ENV['MAIL_MAILER'] = 'array';

$_SERVER['DB_CONNECTION'] = 'sqlite';
$_SERVER['DB_DATABASE'] = $sqlitePath;
$_SERVER['DB_URL'] = '';
$_SERVER['CACHE_STORE'] = 'database';
$_SERVER['SESSION_DRIVER'] = 'file';
$_SERVER['MAIL_MAILER'] = 'array';

require $baseDir.'/vendor/autoload.php';
$app = require $baseDir.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config([
    'database.default' => 'sqlite',
    'database.connections.sqlite.database' => $sqlitePath,
    'cache.default' => 'database',
    'session.driver' => 'file',
    'mail.default' => 'array',
]);

DB::purge('sqlite');

$preset = $argv[1] ?? 'baseline';

E2eDatabase::buildSchema();

if ($preset === 'empty') {
    $adminRole = Role::create(['name' => 'admin']);
    $prodRole = Role::create(['name' => 'produksi']);
    $ownerRole = Role::create(['name' => 'bisnis owner']);
    $pw = Hash::make('password123');

    User::create(['role_id' => $adminRole->id, 'name' => 'Admin E2E', 'email' => 'admin@rebant.e2e', 'password' => $pw, 'is_active' => true]);
    User::create(['role_id' => $prodRole->id, 'name' => 'Produksi E2E', 'email' => 'produksi@rebant.e2e', 'password' => $pw, 'is_active' => true]);
    User::create(['role_id' => $ownerRole->id, 'name' => 'Owner E2E', 'email' => 'owner@rebant.e2e', 'password' => $pw, 'is_active' => true]);
    Platform::create(['name' => 'Shopee']);
    Platform::create(['name' => 'TikTok Shop']);
} elseif ($preset === 'owner_analytics') {
    E2eDatabase::seedOwnerAnalytics(10, 8, 10, 4);
} elseif ($preset === 'owner_zero_prev') {
    E2eDatabase::seedOwnerAnalytics(5, 0, 10, 4);
} else {
    E2eDatabase::seedBaseline();
}

echo json_encode(['status' => 'ok', 'preset' => $preset, 'db' => $sqlitePath]).PHP_EOL;
