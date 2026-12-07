<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tardis\Assets\AssetHashes;
use Tardis\Assets\AssetManager;
use Tardis\Bread\Sources\JsonBreadSource;
use Tardis\Formfields\FormfieldManager;
use Tardis\Formfields\Types\CoordinatesField;

class CoordinatesMapPagePlace extends Model
{
    protected $table = 'coordinates_map_page_places';

    protected $guarded = [];
}

class CoordinatesMapBrokenField extends CoordinatesField
{
    public function __construct(string $name, string|array|null $label = null)
    {
        throw new RuntimeException('needs a real field');
    }
}

beforeEach(function () {
    config()->set('tardis.maps.tiles', null);
    config()->set('tardis.maps.attribution', '');
    config()->set('tardis.maps.center', [41.0082, 28.9784]);
    config()->set('tardis.maps.zoom', 13);

    AssetHashes::flush();
});

function coordinatesFieldHtml(CoordinatesField $field): string
{
    return view('tardis::formfields.coordinates', $field->viewData())->render();
}

test('the coordinates field has no map and needs no assets by default', function () {
    $field = new CoordinatesField('location');
    $html = coordinatesFieldHtml($field);
    $data = $field->viewData();

    expect($html)
        ->toContain('wire:model="form.location.lat"')
        ->toContain('wire:model="form.location.lng"')
        ->not->toContain('data-tardis-coordinates-map')
        ->not->toContain('tardisCoordinatesMap')
        ->and($data['mapEnabled'])->toBeFalse()
        ->and($field->mapEnabled())->toBeFalse()
        ->and($field->assets())->toBe([]);
});

test('a configured tile url adds a map with its data and the leaflet assets', function () {
    config()->set('tardis.maps.tiles', 'https://tiles.example.test/{z}/{x}/{y}.png');
    config()->set('tardis.maps.attribution', 'Example tiles');
    config()->set('tardis.maps.center', [48.8566, 2.3522]);
    config()->set('tardis.maps.zoom', 9);

    $field = new CoordinatesField('location');
    $html = coordinatesFieldHtml($field);
    $data = $field->viewData();

    expect($html)
        ->toContain('data-tardis-coordinates-map')
        ->toContain('tardisCoordinatesMap(')
        ->toContain('data-tardis-coordinates-lat')
        ->toContain('data-tardis-coordinates-lng')
        ->toContain('wire:model="form.location.lat"')
        ->toContain('wire:ignore')
        ->and($data['mapEnabled'])->toBeTrue()
        ->and($data['mapTiles'])->toBe('https://tiles.example.test/{z}/{x}/{y}.png')
        ->and($data['mapAttribution'])->toBe('Example tiles')
        ->and($data['mapCenter'])->toBe([48.8566, 2.3522])
        ->and($data['mapZoom'])->toBe(9);

    $assets = $field->assets();

    expect($assets)->toHaveCount(2)
        ->and($assets[0]->type)->toBe('css')
        ->and($assets[0]->file)->toEndWith('/resources/compiled/leaflet/leaflet.css')
        ->and($assets[1]->type)->toBe('js')
        ->and($assets[1]->file)->toEndWith('/resources/compiled/leaflet/leaflet.js');
});

test('a field can opt out of the map with the map option', function () {
    config()->set('tardis.maps.tiles', 'https://tiles.example.test/{z}/{x}/{y}.png');

    $field = new CoordinatesField('location');
    $field->configure(['map' => false]);
    $html = coordinatesFieldHtml($field);

    expect($html)
        ->toContain('wire:model="form.location.lat"')
        ->not->toContain('data-tardis-coordinates-map')
        ->and($field->mapEnabled())->toBeFalse()
        ->and($field->assets())->toBe([]);
});

test('disabled and readonly fields still show a map, only not editable', function () {
    config()->set('tardis.maps.tiles', 'https://tiles.example.test/{z}/{x}/{y}.png');

    $field = new CoordinatesField('location');
    $field->disabled()->readonly();
    $html = coordinatesFieldHtml($field);
    $data = $field->viewData();

    expect($html)
        ->toContain('data-tardis-coordinates-map')
        ->toContain('disabled')
        ->toContain('readonly')
        ->and($data['disabled'])->toBeTrue()
        ->and($data['readonly'])->toBeTrue();
});

test('the leaflet hashes resolve in a request where no form was rendered', function () {
    config()->set('tardis.maps.tiles', 'https://tiles.example.test/{z}/{x}/{y}.png');

    [$css, $js] = (new CoordinatesField('location'))->assets();

    $this->withoutMiddleware();

    $cssResponse = $this->get('/admin/_assets/'.$css->hash().'.css');

    $cssResponse->assertOk()
        ->assertHeader('Content-Type', 'text/css; charset=UTF-8');

    expect($cssResponse->getContent())->toContain('.leaflet-container');

    $jsResponse = $this->get('/admin/_assets/'.$js->hash().'.js');

    $jsResponse->assertOk()
        ->assertHeader('Content-Type', 'application/javascript; charset=UTF-8');

    expect($jsResponse->getContent())->toContain('circleMarker');

    $this->get('/admin/_assets/'.str_repeat('a', 16).'.css')->assertNotFound();
});

test('a formfield type that cannot be built does not break the core asset route', function () {
    config()->set('tardis.maps.tiles', 'https://tiles.example.test/{z}/{x}/{y}.png');

    app(FormfieldManager::class)->registerType('coordinates_map_broken', CoordinatesMapBrokenField::class);

    $core = app(AssetManager::class)->coreAssets()[0];
    [$css] = (new CoordinatesField('location'))->assets();

    $this->withoutMiddleware();

    $this->get('/admin/_assets/'.$core->hash().'.css')->assertOk();
    $this->get('/admin/_assets/'.$css->hash().'.css')->assertOk();
});

test('the create page writes the leaflet stylesheet and script for its map', function () {
    config()->set('tardis.maps.tiles', 'https://tiles.example.test/{z}/{x}/{y}.png');

    Schema::create('coordinates_map_page_places', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('location')->nullable();
        $table->timestamps();
    });

    $path = sys_get_temp_dir().'/tardis-bread-coordinates-'.uniqid();
    app()->instance(JsonBreadSource::class, $source = new JsonBreadSource($path));

    $source->save([
        'slug' => 'coordinate-places',
        'model' => CoordinatesMapPagePlace::class,
        'name' => 'Place',
        'name_plural' => 'Places',
        'fields' => [
            ['name' => 'name', 'type' => 'text', 'label' => 'Name', 'validation' => ['required']],
            ['name' => 'location', 'type' => 'coordinates', 'label' => 'Location'],
        ],
        'relationships' => [],
    ]);

    reloadAdminRoutes();

    [$css, $js] = (new CoordinatesField('location'))->assets();

    $html = $this->withoutMiddleware()->get('/admin/coordinate-places/create')
        ->assertOk()
        ->assertSee('Location')
        ->getContent();

    expect($html)
        ->toContain(route('tardis.assets', ['hash' => $css->hash(), 'extension' => 'css']))
        ->toContain(route('tardis.assets', ['hash' => $js->hash(), 'extension' => 'js']))
        ->toContain('data-tardis-coordinates-map');

    File::deleteDirectory($path);
});
