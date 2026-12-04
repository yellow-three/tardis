<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tardis\Bread\Import\CsvImporter;
use Tardis\Bread\Sources\JsonBreadSource;
use Tardis\Contracts\Plugins\AuthorizationPlugin;
use Tardis\Plugins\PluginManager;

class ValidationMessagePost extends Model
{
    protected $table = 'validation_message_posts';

    protected $guarded = [];

    public $timestamps = false;
}

class ValidationMessageTranslatablePost extends Model
{
    protected $table = 'validation_message_translatable_posts';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = [
        'title' => 'array',
    ];
}

class ValidationMessageUser extends Authenticatable
{
    protected $table = 'users';

    protected $guarded = [];
}

class ValidationMessageAuthorization implements AuthorizationPlugin
{
    /** @var list<string> */
    public static array $allowed = [];

    public function name(): string
    {
        return 'validation-message-authz';
    }

    public function can(string $ability, mixed $model = null): bool
    {
        return in_array($ability, static::$allowed, true);
    }

    public function authorize(string $ability, mixed $model = null): void
    {
        abort_unless($this->can($ability, $model), 403);
    }
}

function allowValidationMessages(array $abilities): void
{
    ValidationMessageAuthorization::$allowed = ['access admin', ...$abilities];
}

function loadValidationMessageApiRoutes(): void
{
    Route::group([], __DIR__.'/../../routes/api.php');
    app('router')->getRoutes()->refreshNameLookups();
}

beforeEach(function () {
    Schema::create('users', function ($table) {
        $table->id();
        $table->string('name')->nullable();
        $table->timestamps();
    });
    Schema::create('validation_message_posts', function (Blueprint $table) {
        $table->id();
        $table->string('title')->nullable();
    });

    $this->breadPath = sys_get_temp_dir().'/tardis-validation-messages-'.uniqid();
    app()->instance(JsonBreadSource::class, $this->source = new JsonBreadSource($this->breadPath));
    $this->source->save([
        'slug' => 'posts',
        'model' => ValidationMessagePost::class,
        'name' => 'Post',
        'name_plural' => 'Posts',
        'search_key' => 'title',
        'fields' => [
            [
                'name' => 'title',
                'type' => 'text',
                'label' => 'Title',
                'inline' => true,
                'validation' => ['required', 'max:5'],
                'validation_messages' => [
                    'required' => ['en' => 'Every post needs a title.', 'tr' => 'Her yazının bir başlığı olmalı.'],
                    'max' => 'Keep the title under :max characters.',
                ],
            ],
        ],
    ]);

    config()->set('auth.providers.users.model', ValidationMessageUser::class);
    $this->artisan('migrate');

    $this->user = ValidationMessageUser::create(['name' => 'Ada']);
});

afterEach(fn () => File::deleteDirectory($this->breadPath));

test('the create form shows the custom message with a filled :max placeholder', function () {
    Livewire::actingAs($this->user)
        ->test('tardis::pages.bread.create', ['slug' => 'posts'])
        ->set('form.title', 'too long')
        ->call('save')
        ->assertHasErrors(['form.title' => 'Keep the title under 5 characters.']);
});

test('the edit form shows the custom message', function () {
    $post = ValidationMessagePost::create(['title' => 'Hi']);

    Livewire::actingAs($this->user)
        ->test('tardis::pages.bread.edit', ['slug' => 'posts', 'id' => $post->id])
        ->set('form.title', '')
        ->call('save')
        ->assertHasErrors(['form.title' => 'Every post needs a title.']);
});

test('the inline list edit shows the custom message', function () {
    $post = ValidationMessagePost::create(['title' => 'Hi']);

    allowValidationMessages(['browse posts', 'edit posts']);
    $manager = app(PluginManager::class);
    $manager->register('validation-message-authz', ValidationMessageAuthorization::class);
    $manager->enable('validation-message-authz');

    Livewire::actingAs($this->user)
        ->test('tardis::pages.bread.index', ['slug' => 'posts'])
        ->call('updateInline', $post->id, 'title', 'too long')
        ->assertDispatched('tardis-toast', message: 'Keep the title under 5 characters.', type: 'error');

    expect($post->fresh()->title)->toBe('Hi');
});

test('the API returns the custom message in the error response', function () {
    config()->set('tardis.api.enabled', true);
    config()->set('tardis.api.middleware', ['api']);
    loadValidationMessageApiRoutes();

    allowValidationMessages(['browse posts', 'add posts']);
    $manager = app(PluginManager::class);
    $manager->register('validation-message-authz', ValidationMessageAuthorization::class);
    $manager->enable('validation-message-authz');

    $this->actingAs($this->user)
        ->postJson('/api/tardis/posts', ['title' => 'too long'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.title.0', 'Keep the title under 5 characters.');
});

test('the CSV import reports the custom message', function () {
    allowValidationMessages(['add posts']);
    $manager = app(PluginManager::class);
    $manager->register('validation-message-authz', ValidationMessageAuthorization::class);
    $manager->enable('validation-message-authz');

    $file = tempnam(sys_get_temp_dir(), 'tardis-csv-');
    file_put_contents($file, "title\nToo long\n");

    try {
        $result = (new CsvImporter('posts', app(JsonBreadSource::class)->find('posts')))
            ->import($file);
    } finally {
        @unlink($file);
    }

    expect($result->created)->toBe(0)
        ->and($result->errors[2][0])->toBe('Keep the title under 5 characters.');
});

test('a locale map resolves to Turkish when the app locale is tr', function () {
    app()->setLocale('tr');

    Livewire::actingAs($this->user)
        ->test('tardis::pages.bread.create', ['slug' => 'posts'])
        ->set('form.title', '')
        ->call('save')
        ->assertHasErrors(['form.title' => 'Her yazının bir başlığı olmalı.']);
});

test('a definition without validation_messages still shows Laravel’s default message', function () {
    $this->source->save([
        'slug' => 'plain-posts',
        'model' => ValidationMessagePost::class,
        'name' => 'Plain Post',
        'name_plural' => 'Plain Posts',
        'fields' => [
            [
                'name' => 'title',
                'type' => 'text',
                'label' => 'Title',
                'validation' => ['required', 'max:5'],
            ],
        ],
    ]);

    $component = Livewire::actingAs($this->user)
        ->test('tardis::pages.bread.create', ['slug' => 'plain-posts'])
        ->set('form.title', 'too long')
        ->call('save')
        ->assertHasErrors(['form.title']);

    $errors = $component->errors()->get('form.title');
    expect($errors)->not->toBeEmpty()
        ->and($errors[0])->not->toBe('Keep the title under 5 characters.')
        ->and($errors[0])->toContain('5');
});

test('the create form shows the panel-locale message when the content locale differs', function () {
    Schema::create('validation_message_translatable_posts', function (Blueprint $table) {
        $table->id();
        $table->json('title')->nullable();
    });

    $this->source->save([
        'slug' => 'translatable-posts',
        'model' => ValidationMessageTranslatablePost::class,
        'name' => 'Translatable Post',
        'name_plural' => 'Translatable Posts',
        'fields' => [
            [
                'name' => 'title',
                'type' => 'text',
                'label' => 'Title',
                'translatable' => true,
                'locales' => ['en', 'tr'],
                'validation' => ['required'],
                'validation_messages' => [
                    'required' => ['en' => 'Every post needs a title.', 'tr' => 'Her yazının bir başlığı olmalı.'],
                ],
            ],
        ],
    ]);

    app()->setLocale('tr');

    Livewire::actingAs($this->user)
        ->test('tardis::pages.bread.create', ['slug' => 'translatable-posts'])
        ->call('setActiveLocale', 'en')
        ->assertSet('activeLocale', 'en')
        ->set('form.title.en', '')
        ->set('form.title.tr', 'Tamam')
        ->call('save')
        ->assertHasErrors(['form.title.en' => 'Her yazının bir başlığı olmalı.']);
});

test('the edit form shows the panel-locale message when the content locale differs', function () {
    Schema::create('validation_message_translatable_posts', function (Blueprint $table) {
        $table->id();
        $table->json('title')->nullable();
    });

    $this->source->save([
        'slug' => 'translatable-posts',
        'model' => ValidationMessageTranslatablePost::class,
        'name' => 'Translatable Post',
        'name_plural' => 'Translatable Posts',
        'fields' => [
            [
                'name' => 'title',
                'type' => 'text',
                'label' => 'Title',
                'translatable' => true,
                'locales' => ['en', 'tr'],
                'validation' => ['required'],
                'validation_messages' => [
                    'required' => ['en' => 'Every post needs a title.', 'tr' => 'Her yazının bir başlığı olmalı.'],
                ],
            ],
        ],
    ]);

    $post = ValidationMessageTranslatablePost::create(['title' => ['en' => 'Hi', 'tr' => 'Selam']]);

    app()->setLocale('tr');

    Livewire::actingAs($this->user)
        ->test('tardis::pages.bread.edit', ['slug' => 'translatable-posts', 'id' => $post->id])
        ->call('setActiveLocale', 'en')
        ->assertSet('activeLocale', 'en')
        ->set('form.title.en', '')
        ->set('form.title.tr', 'Tamam')
        ->call('save')
        ->assertHasErrors(['form.title.en' => 'Her yazının bir başlığı olmalı.']);
});
