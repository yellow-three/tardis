<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Tardis\Bread\BreadDefinition;
use Tardis\Bread\BreadManager;
use Tardis\Http\BreadRoutes;

test('reserved slug warning is logged once across two route registrations', function () {
    config()->set('cache.default', 'array');

    $definition = new BreadDefinition(slug: 'users', model: stdClass::class, name: 'Users', namePlural: 'Users');

    $this->app->instance(BreadManager::class, new class($definition)
    {
        public function __construct(private BreadDefinition $definition) {}

        public function all()
        {
            return collect(['users' => $this->definition]);
        }
    });

    Log::spy();

    $method = new ReflectionMethod(BreadRoutes::class, 'definitions');
    $method->setAccessible(true);
    $method->invoke(null);
    $method->invoke(null);

    Log::shouldHaveReceived('warning')
        ->with('Skipping routes for a BREAD with a reserved slug.', ['slug' => 'users'])
        ->once();
});
