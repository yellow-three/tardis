<div class="flex flex-wrap gap-2"@if ($mapEnabled) x-data="tardisCoordinatesMap(@js([
    'model' => $model,
    'tiles' => $mapTiles,
    'attribution' => $mapAttribution,
    'center' => $mapCenter,
    'zoom' => $mapZoom,
    'disabled' => $disabled,
    'readonly' => $readonly,
]))"@endif>
    <input
        type="number"
        step="any"
        wire:model="{{ $model }}.lat"
        placeholder="{{ __('tardis::bread.latitude') }}"
        @disabled($disabled) @readonly($readonly)
        class="input w-full flex-1"
        @if ($mapEnabled) data-tardis-coordinates-lat x-on:input="followInputs()" @endif
        @foreach ($extraAttributes as $attr => $attrValue) {{ $attr }}="{{ $attrValue }}" @endforeach
    />
    <input
        type="number"
        step="any"
        wire:model="{{ $model }}.lng"
        placeholder="{{ __('tardis::bread.longitude') }}"
        @disabled($disabled) @readonly($readonly)
        class="input w-full flex-1"
        @if ($mapEnabled) data-tardis-coordinates-lng x-on:input="followInputs()" @endif
        @foreach ($extraAttributes as $attr => $attrValue) {{ $attr }}="{{ $attrValue }}" @endforeach
    />
    @if ($mapEnabled)
        <div wire:ignore data-tardis-coordinates-map class="mt-2 h-64 w-full rounded-lg border border-base-300"></div>
    @endif
</div>
