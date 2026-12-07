<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tardis\Bread\BreadManager;
use Tests\Browser\Support\BrowserUser;

class CoordinatesMapBrowserPlace extends Model
{
    protected $table = 'coordinates_map_browser_places';

    protected $guarded = [];
}

beforeEach(function () {
    Schema::create('users', function ($table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->string('password');
        $table->rememberToken();
        $table->timestamps();
    });

    config()->set('auth.providers.users.model', BrowserUser::class);
    $this->path = sys_get_temp_dir().'/tardis-browser-'.uniqid();
    config()->set('tardis.bread.path', $this->path);

    // A local URL that need not answer: the test only needs Leaflet to build
    // the map, not for a tile to load.
    config()->set('tardis.maps.tiles', 'http://127.0.0.1:1/tiles/{z}/{x}/{y}.png');
    config()->set('tardis.maps.attribution', 'Local test tiles');
    config()->set('tardis.maps.center', [41.0082, 28.9784]);
    config()->set('tardis.maps.zoom', 13);

    $this->artisan('migrate');

    Schema::create('coordinates_map_browser_places', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('location')->nullable();
        $table->timestamps();
    });

    app(BreadManager::class)->save([
        'slug' => 'places',
        'model' => CoordinatesMapBrowserPlace::class,
        'name' => 'Place',
        'name_plural' => 'Places',
        'search_key' => 'name',
        'fields' => [
            ['name' => 'name', 'type' => 'text', 'label' => 'Name', 'validation' => ['required', 'max:120']],
            ['name' => 'location', 'type' => 'coordinates', 'label' => 'Location', 'validation' => []],
        ],
        'relationships' => [],
    ]);

    addBreadRoutes();

    BrowserUser::create(['name' => 'Ada', 'email' => 'ada@example.test', 'password' => Hash::make('correct horse')]);
});

afterEach(fn () => File::deleteDirectory($this->path));

/*
 * One test that signs in (see BreadFlowTest): the map picker loads Leaflet in
 * a real browser, a click writes both inputs, and the same pair is saved.
 */
test('clicking the coordinates map fills the inputs and saves the lat,lng pair', function () {
    $page = visit('/admin/login')
        ->type('#email', 'ada@example.test')
        ->type('#password', 'correct horse')
        ->press(__('tardis::auth.log_in'))
        ->assertPathIs('/admin/dashboard');

    $page->navigate('/admin/places/create')
        ->assertSee('Location')
        ->wait(1)
        ->assertScript('document.querySelector("[data-tardis-coordinates-map][data-map-ready]") !== null', true)
        ->type('#field_form_name', 'Istanbul')
        ->click('[data-tardis-coordinates-map]');

    $values = $page->script(
        'function () { return { lat: document.querySelector("[data-tardis-coordinates-lat]").value, lng: document.querySelector("[data-tardis-coordinates-lng]").value }; }',
    );

    expect($values['lat'])->toMatch('/^-?\d+(\.\d+)?$/')
        ->and($values['lng'])->toMatch('/^-?\d+(\.\d+)?$/')
        ->and((float) $values['lat'])->toBeGreaterThanOrEqual(-90)
        ->and((float) $values['lat'])->toBeLessThanOrEqual(90)
        ->and((float) $values['lng'])->toBeGreaterThanOrEqual(-180)
        ->and((float) $values['lng'])->toBeLessThanOrEqual(180);

    // Let the two $wire.set calls reach Livewire before the form is submitted.
    $page->wait(1)
        ->press(__('tardis::bread.save'))
        ->assertPathIs('/admin/places')
        ->assertSee('Istanbul')
        ->assertNoJavaScriptErrors();

    $place = CoordinatesMapBrowserPlace::firstOrFail();
    $parts = explode(',', (string) $place->location);

    expect($parts)->toHaveCount(2)
        ->and((float) $parts[0])->toBe((float) $values['lat'])
        ->and((float) $parts[1])->toBe((float) $values['lng']);
});
