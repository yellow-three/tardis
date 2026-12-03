<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tardis\Bread\BreadManager;
use Tardis\Import\Voyager\FieldMapper;

class VoyagerImportedListModel extends Model
{
    protected $table = 'voyager_imported_lists';

    protected $guarded = [];

    protected $casts = ['gallery' => 'array', 'topics' => 'array'];
}

afterEach(fn () => File::deleteDirectory(config('tardis.bread.path')));

test('imported list fields open on every record screen and survive a save', function () {
    config()->set('tardis.bread.path', sys_get_temp_dir().'/tardis-lists-'.uniqid());
    Schema::create('voyager_imported_lists', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->text('gallery')->nullable();
        $table->text('topics')->nullable();
        $table->timestamps();
    });

    $mapper = new FieldMapper;
    app(BreadManager::class)->save([
        'slug' => 'lists', 'model' => VoyagerImportedListModel::class, 'name' => 'List', 'name_plural' => 'Lists',
        'fields' => [
            $mapper->map(['field' => 'title', 'type' => 'text']),
            $mapper->map(['field' => 'gallery', 'type' => 'multiple_images']),
            $mapper->map(['field' => 'topics', 'type' => 'multiple_checkbox', 'details' => ['options' => ['a' => 'Alpha', 'b' => 'Beta']]]),
        ],
    ]);

    // The shape Voyager leaves in the columns.
    $record = VoyagerImportedListModel::create(['title' => 'One', 'gallery' => ['lists/a.jpg', 'lists/b.jpg'], 'topics' => ['a' => 'a', 'b' => 'b']]);

    Livewire::test('tardis::pages.bread.index', ['slug' => 'lists'])->assertOk()->assertSee('lists/a.jpg, lists/b.jpg');
    Livewire::test('tardis::pages.bread.read', ['slug' => 'lists', 'id' => $record->id])->assertOk()->assertSee('lists/a.jpg, lists/b.jpg');
    Livewire::test('tardis::pages.bread.edit', ['slug' => 'lists', 'id' => $record->id])
        ->assertOk()
        ->set('form.title', 'Two')
        ->call('save')
        ->assertHasNoErrors();

    $record->refresh();

    expect($record->title)->toBe('Two')
        ->and($record->gallery)->toBe(['lists/a.jpg', 'lists/b.jpg'])
        ->and($record->topics)->toBe(['a', 'b']);
});
