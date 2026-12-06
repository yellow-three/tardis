<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tardis\Bread\BreadDefinition;
use Tardis\Bread\BreadManager;
use Tardis\Bread\FieldValidationRules;
use Tardis\Bread\Sources\JsonBreadSource;
use Tardis\Formfields\FormfieldManager;
use Tardis\Formfields\Types\TextField;

class BreadPageUnsupportedTranslatableModel extends Model
{
    protected $table = 'bread_page_unsupported_translatable';

    protected $guarded = [];

    public $timestamps = true;

    protected $casts = [
        'body' => 'array',
    ];
}

/** A host-registered type that says nothing about translation. */
class HostPlainProbeField extends TextField
{
    public function type(): string
    {
        return 'host_plain_probe';
    }
}

beforeEach(function () {
    Schema::create('bread_page_unsupported_translatable', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->integer('votes')->nullable();
        $table->json('body')->nullable();
        $table->timestamps();
    });

    app()->instance(JsonBreadSource::class, new JsonBreadSource(__DIR__.'/../Fixtures/bread'));
});

afterEach(function () {
    // A definition saved to a temp path in these tests, if any.
    File::deleteDirectory($this->unsupportedTempPath ?? '');
});

function unsupportedDefinition(): BreadDefinition
{
    $definition = app(BreadManager::class)->find('bread-page-unsupported-translatable');

    expect($definition)->not->toBeNull();

    return $definition;
}

test('the stored definition keeps the translatable key, the runtime view drops it', function () {
    $definition = unsupportedDefinition();

    // toArray() is what a save round-trips: the key must survive so the
    // doctor and the builder can still see (and report) the mistake.
    $votes = collect($definition->toArray()['fields'])->firstWhere('name', 'votes');

    expect($votes['translatable'])->toBeTrue();

    // toDisplayArray() is the one place every runtime path reads (pages,
    // saver, validation, list, API, CSV, history): the key is gone there.
    $displayed = collect($definition->toDisplayArray()['fields'])->keyBy('name');

    expect($displayed['votes'])->not->toHaveKey('translatable')
        ->and($displayed['body']['translatable'])->toBeTrue();
});

test('a type a host registers keeps its translatable flag in the runtime view', function () {
    $path = sys_get_temp_dir().'/tardis-unsupported-host-'.uniqid();
    $this->unsupportedTempPath = $path;

    app(FormfieldManager::class)->registerType('host_plain_probe', HostPlainProbeField::class);

    (new JsonBreadSource($path))->save([
        'slug' => 'host-probe-posts',
        'model' => BreadPageUnsupportedTranslatableModel::class,
        'name' => 'Probe Post',
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'add' => true],
            ['name' => 'body', 'type' => 'host_plain_probe', 'label' => 'Body', 'add' => true, 'translatable' => true, 'locales' => ['en', 'tr']],
        ],
    ]);

    app()->instance(JsonBreadSource::class, new JsonBreadSource($path));

    $displayed = collect(app(BreadManager::class)->find('host-probe-posts')->toDisplayArray()['fields'])->firstWhere('name', 'body');

    expect($displayed['translatable'])->toBeTrue();
});

test('the create page seeds and binds a number marked translatable as a plain field', function () {
    $component = Livewire::test('tardis::pages.bread.create', ['slug' => 'bread-page-unsupported-translatable']);

    // One plain control bound to form.votes; no locale map is seeded, no
    // per-locale control or tab exists for it — while the text field next to
    // it still renders its per-locale tab.
    $html = $component->html();

    expect($html)->toContain('wire:model="form.votes"')
        ->and($html)->not->toContain('form.votes.en')
        ->and($html)->toContain('wire:model="form.body.en"');

    expect($component->instance()->form)->not->toHaveKey('votes');
});

test('the validation rules keep a number marked translatable on its plain key', function () {
    $component = Livewire::test('tardis::pages.bread.create', ['slug' => 'bread-page-unsupported-translatable']);

    $rules = (new ReflectionMethod($component->instance(), 'validationRules'))->invoke($component->instance());

    expect($rules)->toHaveKey('form.votes')
        ->and($rules['form.votes'])->toBe(['required', 'integer'])
        ->and($rules)->not->toHaveKey('form.votes.en')
        ->and($rules)->not->toHaveKey('form.votes.tr')
        // The text field keeps its per-locale keys, as before.
        ->and($rules)->toHaveKey('form.body.en')
        ->and($rules)->toHaveKey('form.body.tr');
});

test('a number marked translatable saves a plain value and fails on its plain key', function () {
    Livewire::test('tardis::pages.bread.create', ['slug' => 'bread-page-unsupported-translatable'])
        ->set('form.title', 'Plain votes post')
        ->set('form.votes', 5)
        ->set('form.body.en', 'Hello')
        ->set('form.body.tr', 'Merhaba')
        ->call('save')
        ->assertHasNoErrors();

    $post = BreadPageUnsupportedTranslatableModel::where('title', 'Plain votes post')->first();

    // No locale map is stored for the number; the text field still is one.
    expect($post->votes)->toBe(5)
        ->and($post->body)->toBe(['en' => 'Hello', 'tr' => 'Merhaba']);

    // An invalid value is reported on the field's own key, not a locale's.
    Livewire::test('tardis::pages.bread.create', ['slug' => 'bread-page-unsupported-translatable'])
        ->set('form.title', 'Bad votes post')
        ->set('form.votes', 'abc')
        ->call('save')
        ->assertHasErrors(['form.votes'])
        ->assertHasNoErrors(['form.votes.en']);
});

test('the edit page prefills and saves a plain value for a number marked translatable', function () {
    $post = BreadPageUnsupportedTranslatableModel::create([
        'title' => 'Editable',
        'votes' => 3,
        'body' => ['en' => 'Hello', 'tr' => 'Merhaba'],
    ]);

    Livewire::test('tardis::pages.bread.edit', ['slug' => 'bread-page-unsupported-translatable', 'id' => $post->id])
        ->assertSet('form.votes', 3)
        ->assertSet('form.body', ['en' => 'Hello', 'tr' => 'Merhaba'])
        ->set('form.votes', 7)
        ->call('save')
        ->assertHasNoErrors();

    expect($post->fresh()->votes)->toBe(7);
});

test('the rule builder agrees: fed the runtime field arrays, it builds no locale key', function () {
    // The create/edit pages, the JSON API and the CSV importer all hand
    // FieldValidationRules the display array's fields, so the key the pages
    // no longer have cannot come back as a validation rule.
    $fields = collect(unsupportedDefinition()->toDisplayArray()['fields'])->values()->all();

    $rules = FieldValidationRules::for($fields, ['votes' => 5], null, 'add');

    expect($rules)->toHaveKey('form.votes')
        ->and($rules)->not->toHaveKey('form.votes.en');
});
