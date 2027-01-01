<?php

// Opt-in worker launched only by the isolated Redis concurrency test.
if (getenv('NEXTPLAY_TEST_REDIS') !== '1' || getenv('REDIS_HOST') !== '127.0.0.1'
    || ! preg_match('/^[0-9a-f]{64}$/D', (string) getenv('REDIS_PASSWORD'))
    || (int) getenv('REDIS_PORT') < 1024 || getenv('REDIS_URL')
    || getenv('DB_CONNECTION') !== 'sqlite' || getenv('DB_DATABASE') !== ':memory:' || getenv('DB_URL')
    || ! str_starts_with($argv[1] ?? '', 'catalog-generation-test-')) {
    throw new RuntimeException('Refusing to run outside the dedicated Redis test instance.');
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$endpoint = [
    'url' => null, 'host' => '127.0.0.1', 'username' => null,
    'port' => (int) getenv('REDIS_PORT'), 'password' => getenv('REDIS_PASSWORD'),
];
if ($app->configurationIsCached() || config('database.default') !== 'sqlite'
    || config('database.connections.sqlite.database') !== ':memory:'
    || config('database.connections.sqlite.url')) {
    throw new RuntimeException('Unsafe worker database or cached configuration.');
}
config([
    'database.redis.client' => 'phpredis',
    'database.redis.default' => $endpoint + ['database' => 0],
    'database.redis.cache' => $endpoint + ['database' => 1],
    'cache.stores.redis.connection' => 'cache',
    'cache.stores.redis.lock_connection' => 'default',
    'cache.default' => 'redis', 'cache.prefix' => $argv[1],
]);
request()->attributes->set('nextplay.market_master', ['GBP' => [], 'USD' => [], 'CAD' => []]);
$cache = app(\App\Services\Storefront\ProductCatalogCacheService::class);
$first = $cache->versions();
for ($i = 0; $i < (int) $argv[3]; $i++) {
    if ($argv[2] === 'category') {
        app(\App\Services\Catalog\CategoryTreeService::class)->flushCache();
    } elseif ($argv[2] === 'product') {
        $cache->flush();
    } else {
        throw new InvalidArgumentException('Unknown version dimension.');
    }
}
echo json_encode(['first' => $first, 'last' => $cache->versions()], JSON_THROW_ON_ERROR);
