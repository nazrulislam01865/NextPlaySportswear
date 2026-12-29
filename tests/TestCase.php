<?php

namespace Tests;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Support\MarketContext;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Cached bootstrap files written by `php artisan config:cache`, `route:cache`
     * or `optimize` contain the developer's real .env values (including the
     * MySQL connection). If tests load them, phpunit.xml's in-memory SQLite
     * settings are ignored and RefreshDatabase runs migrate:fresh on the real
     * database. Tests therefore always bypass those caches.
     */
    private const BYPASSED_BOOTSTRAP_CACHES = [
        'APP_CONFIG_CACHE' => 'config',
        'APP_ROUTES_CACHE' => 'routes',
        'APP_EVENTS_CACHE' => 'events',
    ];

    private static ?string $isolatedCachePrefix = null;

    protected function setUp(): void
    {
        parent::setUp();

        // The pre-master regression suite deliberately uses US-authored catalogue
        // fixtures. Preserve that market as an explicit fixture, not as the
        // production default. GBP/master tests opt out and exercise migrated data.
        if ($this->usesLegacyUsdStorefrontFixture() && Schema::hasColumn('invoice_currencies', 'storefront_default')) {
            $this->configureStorefrontDefaultFixture();
        }
    }

    protected function usesLegacyUsdStorefrontFixture(): bool
    {
        return true;
    }

    protected function configureStorefrontDefaultFixture(string $currency = 'USD'): void
    {
        DB::table('invoice_currencies')->where('storefront_default', true)->update(['storefront_default' => false]);
        DB::table('invoice_currencies')->where('code', $currency)->update(['storefront_default' => true, 'storefront_enabled' => true]);

        // Match the selected market's conventional position in those original fixtures.
        DB::table('invoice_currencies')->where('code', 'USD')->update(['storefront_sort_order' => $currency === 'USD' ? 10 : 20]);
        DB::table('invoice_currencies')->where('code', 'GBP')->update(['storefront_sort_order' => $currency === 'GBP' ? 10 : 20]);
        MarketContext::invalidateAvailability();
    }

    public function createApplication()
    {
        self::$isolatedCachePrefix ??= sys_get_temp_dir().DIRECTORY_SEPARATOR.'nextplay-testing-'.bin2hex(random_bytes(16));
        foreach (self::BYPASSED_BOOTSTRAP_CACHES as $key => $name) {
            $path = self::$isolatedCachePrefix."-{$name}-cache.php";
            putenv("{$key}={$path}");
            $_ENV[$key] = $_SERVER[$key] = $path;
        }

        $app = parent::createApplication();

        $this->assertSafeTestDatabase($app);

        return $app;
    }

    /**
     * Last line of defence before any trait (RefreshDatabase, DatabaseMigrations,
     * DatabaseTruncation) can touch a database: only the in-memory SQLite
     * database from phpunit.xml is allowed.
     */
    private function assertSafeTestDatabase(Application $app): void
    {
        $config = $app['config'];
        $default = (string) $config->get('database.default');
        $driver = (string) $config->get("database.connections.{$default}.driver");
        $database = (string) $config->get("database.connections.{$default}.database");

        $url = $config->get("database.connections.{$default}.url");

        if ($app->configurationIsCached() || $driver !== 'sqlite' || $database !== ':memory:' || filled($url)) {
            throw new RuntimeException(sprintf(
                'Refusing to run tests against database connection "%s" (driver "%s", database "%s"%s). '
                .'Tests may only use the in-memory SQLite database configured in phpunit.xml. '
                .'Unset any DB_CONNECTION/DB_DATABASE overrides in your shell before running tests.',
                $default,
                $driver,
                $database,
                $app->configurationIsCached() ? ', cached configuration loaded' : ''
            ));
        }
    }
}
