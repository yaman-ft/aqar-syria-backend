<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function actingAsPanel(User $user): static
    {
        $this->flushSession();
        session()->regenerate(true);
        $this->actingAs($user, 'web')->withSession(['admin.panel_user' => $user->getKey()]);

        return $this->withSession([
            'admin.panel_session' => session()->getId(),
            'admin.authenticated_at' => now()->getTimestamp(),
            'admin.last_activity_at' => now()->getTimestamp(),
        ])
            ->withCookie(config('session.cookie'), session()->getId())
            ->withCredentials();
    }

    public function createApplication()
    {
        $app = parent::createApplication();
        $connection = $app->make('db')->connection();
        $driver = $connection->getDriverName();
        $database = $connection->getDatabaseName();

        if ($driver === 'sqlite' && $database === ':memory:') {
            return $app;
        }

        if ($driver === 'pgsql' && getenv('AQAR_DISPOSABLE_POSTGRES') === '1'
            && preg_match('/\Aaqar_test_[a-z0-9_]+\z/', $database)) {
            return $app;
        }

        throw new \RuntimeException('Tests require in-memory SQLite or an explicitly enabled disposable aqar_test_* PostgreSQL database.');
    }
}
