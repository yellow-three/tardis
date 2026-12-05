<?php

declare(strict_types=1);

use Tardis\Formfields\Formfield;
use Tardis\Formfields\FormfieldManager;
use Tardis\Formfields\Types\NumberField;
use Tardis\Formfields\Types\TextField;

/**
 * A host-registered type that says nothing about translation: it must inherit
 * the "translatable allowed" default, never be refused by the built-ins' list.
 */
class PlainProbeField extends TextField
{
    public function type(): string
    {
        return 'plain_probe';
    }
}

/**
 * A host-registered type built on a type that cannot translate: it must
 * inherit the refusal, so a host cannot widen it back by subclassing.
 */
class NumericProbeField extends NumberField
{
    public function type(): string
    {
        return 'numeric_probe';
    }
}

test('text-like types can be translatable', function () {
    foreach (['text', 'textarea', 'rich_text', 'markdown', 'slug', 'code_editor', 'select', 'radio', 'tags', 'select_multiple', 'simple_array'] as $type) {
        $class = (new FormfieldManager)->resolveType($type);

        expect($class::supportsTranslation())->toBeTrue($type.' should stay translatable');
    }
});

test('types whose value is not text cannot be translatable', function () {
    foreach (['number', 'slider', 'toggle', 'checkbox', 'password', 'hidden', 'color', 'date', 'datetime', 'time', 'coordinates', 'file', 'image', 'media_picker', 'repeater', 'belongs_to', 'belongs_to_many', 'has_one', 'has_many'] as $type) {
        $class = (new FormfieldManager)->resolveType($type);

        expect($class::supportsTranslation())->toBeFalse($type.' cannot hold a locale map');
    }
});

test('every registered type answers the flag, and exactly the non-text ones refuse', function () {
    // The partition is the contract: a type moved between the lists is a
    // behaviour change for definitions marked translatable, so both sides are
    // pinned here rather than only the refusals.
    $refusing = [
        'number', 'slider', 'toggle', 'checkbox', 'password', 'hidden', 'color',
        'date', 'datetime', 'time', 'coordinates', 'file', 'image', 'media_picker',
        'repeater', 'belongs_to', 'belongs_to_many', 'has_one', 'has_many',
    ];

    foreach ((new FormfieldManager)->types() as $type => $class) {
        expect(is_subclass_of($class, Formfield::class))->toBeTrue($class.' is not a Formfield')
            ->and($class::supportsTranslation())->toBe(! in_array($type, $refusing, true), $type.' sits on the wrong side of the list');
    }
});

test('a type a host registers inherits the default: translatable allowed', function () {
    app(FormfieldManager::class)->registerType('plain_probe', PlainProbeField::class);

    expect(PlainProbeField::supportsTranslation())->toBeTrue();
});

test('a host subclass of a refusing type keeps refusing', function () {
    app(FormfieldManager::class)->registerType('numeric_probe', NumericProbeField::class);

    expect(NumericProbeField::supportsTranslation())->toBeFalse();
});
