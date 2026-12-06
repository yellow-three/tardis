<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tardis\Bread\Sources\JsonBreadSource;

class ModelOptionPost extends Model
{
    protected $table = 'model_option_posts';

    protected $guarded = [];

    protected $casts = ['flags' => 'array'];

    public function statusList(): array
    {
        return ['draft' => 'Draft from model', 'published' => 'Published from model'];
    }

    public function flagsList(): array
    {
        return ['featured' => 'Featured from model', 'pinned' => 'Pinned from model'];
    }

    public function kindList(): Collection
    {
        return collect(['news' => 'News from model', 'blog' => 'Blog from model']);
    }
}

class PlainOptionPost extends Model
{
    protected $table = 'plain_option_posts';

    protected $guarded = [];
}

function modelOptionBread(string $slug, string $model, bool $choiceFields): array
{
    $fields = [
        ['name' => 'status', 'type' => 'select', 'label' => 'Status', 'validation' => ['nullable'], 'options' => ['archived' => 'Archived static']],
    ];

    if ($choiceFields) {
        $fields[] = ['name' => 'flags', 'type' => 'select_multiple', 'label' => 'Flags', 'validation' => ['nullable'], 'options' => ['legacy' => 'Legacy static']];
        $fields[] = ['name' => 'kind', 'type' => 'radio', 'label' => 'Kind', 'validation' => ['nullable'], 'options' => ['other' => 'Other static']];
    }

    return [
        'slug' => $slug,
        'model' => $model,
        'name' => 'Post',
        'name_plural' => 'Posts',
        'fields' => $fields,
    ];
}

beforeEach(function () {
    Schema::create('model_option_posts', function (Blueprint $table) {
        $table->id();
        $table->string('status')->nullable();
        $table->text('flags')->nullable();
        $table->string('kind')->nullable();
        $table->timestamps();
    });

    Schema::create('plain_option_posts', function (Blueprint $table) {
        $table->id();
        $table->string('status')->nullable();
        $table->timestamps();
    });

    $this->path = sys_get_temp_dir().'/tardis-model-options-'.uniqid();
    app()->instance(JsonBreadSource::class, $source = new JsonBreadSource($this->path));

    $source->save(modelOptionBread('model-option-posts', ModelOptionPost::class, true));
    $source->save(modelOptionBread('plain-option-posts', PlainOptionPost::class, false));
});

afterEach(fn () => File::deleteDirectory($this->path));

test('the create form shows the model list method options instead of the static ones', function () {
    $html = Livewire::test('tardis::pages.bread.create', ['slug' => 'model-option-posts'])->html();

    expect($html)
        ->toContain('Draft from model')
        ->toContain('Published from model')
        ->toContain('Featured from model')
        ->toContain('News from model')
        ->not->toContain('Archived static')
        ->not->toContain('Legacy static')
        ->not->toContain('Other static');
});

test('a value outside the model options fails validation and one inside passes', function () {
    $page = Livewire::test('tardis::pages.bread.create', ['slug' => 'model-option-posts'])
        ->set('form.status', 'archived')
        ->call('save')
        ->assertHasErrors(['form.status']);

    expect(ModelOptionPost::count())->toBe(0);

    $page->set('form.status', 'draft')
        ->call('save')
        ->assertHasNoErrors();

    expect(ModelOptionPost::first()->status)->toBe('draft');
});

test('the list and read pages show the chosen label', function () {
    $post = ModelOptionPost::create([
        'status' => 'draft',
        'flags' => ['featured'],
        'kind' => 'news',
    ]);

    Livewire::test('tardis::pages.bread.index', ['slug' => 'model-option-posts'])
        ->assertSee('Draft from model')
        ->assertSee('Featured from model');

    Livewire::test('tardis::pages.bread.read', ['slug' => 'model-option-posts', 'id' => $post->id])
        ->assertSee('Draft from model')
        ->assertSee('News from model');
});

test('a field without the method keeps its static options, display and validation', function () {
    $page = Livewire::test('tardis::pages.bread.create', ['slug' => 'plain-option-posts'])
        ->assertSee('Archived static');

    expect($page->html())->not->toContain('Draft from model');

    $page->set('form.status', 'anything')
        ->call('save')
        ->assertHasNoErrors();

    $post = PlainOptionPost::first();

    expect($post->status)->toBe('anything');

    Livewire::test('tardis::pages.bread.index', ['slug' => 'plain-option-posts'])
        ->assertSee('anything');

    Livewire::test('tardis::pages.bread.read', ['slug' => 'plain-option-posts', 'id' => $post->id])
        ->assertSee('anything');
});

test('the CSV export writes the model option labels', function () {
    ModelOptionPost::create(['status' => 'draft']);

    $download = Livewire::test('tardis::pages.bread.index', ['slug' => 'model-option-posts'])
        ->call('export')
        ->effects['download'];

    expect(base64_decode($download['content']))->toContain('Draft from model');
});

test('the CSV import accepts a model option label as well as its value', function () {
    $page = Livewire::test('tardis::pages.bread.index', ['slug' => 'model-option-posts'])
        ->set('importFile', UploadedFile::fake()->createWithContent('posts.csv', "status\nPublished from model\n"))
        ->call('import');

    expect($page->get('importReport')['errors'])->toBe([])
        ->and($page->get('importReport')['created'])->toBe(1)
        ->and(ModelOptionPost::where('status', 'published')->exists())->toBeTrue();
});
