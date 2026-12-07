<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tardis\Models\Media;
use Tests\Browser\Support\BrowserUser;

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

    $this->artisan('migrate');

    BrowserUser::create(['name' => 'Ada', 'email' => 'ada@example.test', 'password' => Hash::make('correct horse')]);
});

/** A real 100x80 JPEG, encoded for the browser and written for the server. */
function mediaCropBrowserImage(): string
{
    $image = imagecreatetruecolor(100, 80);
    imagefill($image, 0, 0, imagecolorallocate($image, 200, 60, 40));
    imagefilledrectangle($image, 50, 0, 99, 79, imagecolorallocate($image, 40, 60, 200));

    ob_start();
    imagejpeg($image, null, 90);
    $bytes = (string) ob_get_clean();
    imagedestroy($image);

    return $bytes;
}

/*
 * One test that signs in (see BreadFlowTest): the crop rectangle is a real
 * pointer drag through the Alpine component, which no Livewire::test() call
 * exercises. The image's own URL may not be servable in the test app, so the
 * browser-side picture is swapped for the same bytes as a data URI; the server
 * still reads and validates the real file on disk.
 */
test('a dragged selection is saved as a new media file and opened for editing', function () {
    if (! extension_loaded('gd')) {
        $this->markTestSkipped('The GD extension is not installed.');
    }

    $bytes = mediaCropBrowserImage();
    Storage::disk('public')->put('media/photo.jpg', $bytes);

    $media = Media::create([
        'name' => 'photo.jpg',
        'original_name' => 'photo.jpg',
        'path' => 'media/photo.jpg',
        'disk' => 'public',
        'mime_type' => 'image/jpeg',
        'size' => strlen($bytes),
        'collection' => 'media',
    ]);

    $dataUri = 'data:image/jpeg;base64,'.base64_encode($bytes);

    $page = visit('/admin/login')
        ->type('#email', 'ada@example.test')
        ->type('#password', 'correct horse')
        ->press(__('tardis::auth.log_in'))
        ->assertPathIs('/admin/dashboard');

    $page->navigate('/admin/media/'.$media->id.'/edit')
        ->assertSee(__('tardis::media.crop'))
        ->assertPresent('img[x-ref="image"]')
        ->assertScript(
            'function() {
                const image = document.querySelector(\'img[x-ref="image"]\');
                image.style.width = "200px";
                image.style.height = "150px";
                image.src = '.json_encode($dataUri).';
                return true;
            }',
            true,
        )
        ->wait(1)
        ->assertScript(
            'function() {
                const image = document.querySelector(\'img[x-ref="image"]\');
                const stage = image.parentElement;
                const rect = stage.getBoundingClientRect();
                const point = (x, y) => new PointerEvent("pointermove", {
                    clientX: rect.left + x,
                    clientY: rect.top + y,
                    pointerType: "mouse",
                    button: 0,
                    bubbles: true,
                });
                stage.dispatchEvent(new PointerEvent("pointerdown", {
                    clientX: rect.left + 10,
                    clientY: rect.top + 10,
                    pointerType: "mouse",
                    button: 0,
                    bubbles: true,
                }));
                window.dispatchEvent(point(60, 50));
                window.dispatchEvent(point(110, 90));
                window.dispatchEvent(new PointerEvent("pointerup", { bubbles: true }));
                return !!document.querySelector("[data-crop-save-copy]");
            }',
            true,
        )
        ->wait(1)
        ->click('[data-crop-save-copy]')
        ->wait(2);

    $copy = Media::query()->where('path', 'media/photo-cropped.jpg')->first();

    expect($copy)->not->toBeNull()
        ->and($copy->size)->toBeGreaterThan(0);

    $page->assertPathIs('/admin/media/'.$copy->id.'/edit')
        ->assertSee(__('tardis::media.crop'))
        ->assertNoJavaScriptErrors();
});
