<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tardis\Bread\Sources\JsonBreadSource;

class RowRuleParent extends Model
{
    protected $table = 'row_rule_parents';

    protected $guarded = [];

    protected $casts = ['links' => 'array'];

    public function children(): HasMany
    {
        return $this->hasMany(RowRuleChild::class, 'parent_id');
    }
}

class RowRuleChild extends Model
{
    protected $table = 'row_rule_children';

    protected $guarded = [];
}

beforeEach(function () {
    Schema::create('row_rule_parents', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->json('links')->nullable();
        $table->timestamps();
    });
    Schema::create('row_rule_children', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('parent_id');
        $table->string('body')->nullable();
        $table->timestamps();
    });

    $this->breadPath = sys_get_temp_dir().'/tardis-row-rules-'.uniqid();
    app()->instance(JsonBreadSource::class, $source = new JsonBreadSource($this->breadPath));
    $source->save([
        'slug' => 'row-rules',
        'model' => RowRuleParent::class,
        'name' => 'Parent',
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'validation' => ['required']],
            ['name' => 'links', 'type' => 'repeater', 'label' => 'Links', 'fields' => [
                ['name' => 'url', 'validation' => ['required', 'url']],
                ['name' => 'note'],
            ]],
            ['name' => 'children', 'type' => 'has_many', 'label' => 'Children', 'relation' => 'children', 'model' => RowRuleChild::class, 'fields' => [
                ['name' => 'body', 'validation' => ['required', 'max:5']],
            ]],
        ],
    ]);
});

afterEach(fn () => File::deleteDirectory($this->breadPath));

test('the create form names the row that fails and saves nothing', function () {
    Livewire::test('tardis::pages.bread.create', ['slug' => 'row-rules'])
        ->set('form.title', 'One')
        ->set('form.links', [['url' => 'https://a.test', 'note' => ''], ['url' => 'nope', 'note' => '']])
        ->call('save')
        ->assertHasErrors(['form.links.1.url'])
        ->assertSee('Row 2:');

    expect(RowRuleParent::count())->toBe(0);
});

test('a blank row does not stop the form and is not stored', function () {
    Livewire::test('tardis::pages.bread.create', ['slug' => 'row-rules'])
        ->set('form.title', 'One')
        ->set('form.links', [['url' => 'https://a.test', 'note' => 'x'], ['url' => '', 'note' => '']])
        ->call('save')
        ->assertHasNoErrors();

    expect(RowRuleParent::first()->links)->toBe([['url' => 'https://a.test', 'note' => 'x']]);
});

test('an old child row that breaks a rule does not block editing the parent', function () {
    $parent = RowRuleParent::create(['title' => 'One']);
    $parent->children()->create(['body' => 'far too long']);

    Livewire::test('tardis::pages.bread.edit', ['slug' => 'row-rules', 'id' => $parent->id])
        ->set('form.title', 'Two')
        ->call('save')
        ->assertHasNoErrors();

    expect($parent->fresh()->title)->toBe('Two')
        ->and($parent->children()->pluck('body')->all())->toBe(['far too long']);
});

test('a changed child row is checked on the edit form', function () {
    $parent = RowRuleParent::create(['title' => 'One']);
    $child = $parent->children()->create(['body' => 'ok']);

    Livewire::test('tardis::pages.bread.edit', ['slug' => 'row-rules', 'id' => $parent->id])
        ->set('form.children', [['id' => $child->id, 'body' => 'far too long']])
        ->call('save')
        ->assertHasErrors(['form.children.0.body']);

    expect($child->fresh()->body)->toBe('ok');
});
