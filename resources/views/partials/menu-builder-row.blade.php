{{-- One row of the admin menu builder. $row is the item, $rows the top level (the parent choices), $child whether it sits under another item. --}}
<div class="flex flex-wrap items-center gap-2 p-2 {{ $row['hidden'] ? 'opacity-50' : '' }}">
    <button type="button" wire:sort:handle data-drag-handle class="btn btn-ghost btn-xs cursor-grab" aria-label="{{ __('tardis::menu_builder.drag') }}" title="{{ __('tardis::menu_builder.drag') }}">
        <x-heroicon-o-bars-2 class="h-4 w-4" />
    </button>

    <input type="text" value="{{ $row['title'] }}" wire:change="rename(@js($row['id']), $event.target.value)" class="input input-sm w-full max-w-xs flex-1" aria-label="{{ __('tardis::menu_builder.title_label') }}" />

    @unless ($child)
        <input type="text" value="{{ $row['section'] }}" wire:change="resection(@js($row['id']), $event.target.value)" class="input input-sm w-full max-w-[12rem]" aria-label="{{ __('tardis::menu_builder.section') }}" placeholder="{{ __('tardis::menu_builder.section') }}" />
    @endunless

    <select wire:change="setParent(@js($row['id']), $event.target.value)" class="select select-sm w-full max-w-[12rem]" aria-label="{{ __('tardis::menu_builder.parent') }}" @disabled($row['hasChildren'])>
        <option value="" @selected($row['parent'] === null)>{{ __('tardis::menu_builder.top_level') }}</option>
        @foreach ($rows as $option)
            @continue($option['id'] === $row['id'])
            <option value="{{ $option['id'] }}" @selected($row['parent'] === $option['id'])>{{ $option['title'] }}</option>
        @endforeach
    </select>

    <div class="ms-auto flex gap-1">
        <button type="button" wire:click="move(@js($row['id']), -1)" class="btn btn-ghost btn-xs" aria-label="{{ __('tardis::menu_builder.move_up') }}">▲</button>
        <button type="button" wire:click="move(@js($row['id']), 1)" class="btn btn-ghost btn-xs" aria-label="{{ __('tardis::menu_builder.move_down') }}">▼</button>
        <button type="button" wire:click="toggle(@js($row['id']))" class="btn btn-ghost btn-xs">{{ $row['hidden'] ? __('tardis::menu_builder.show') : __('tardis::menu_builder.hide') }}</button>
        @if ($row['custom'])
            <button type="button" wire:click="removeLink(@js($row['id']))" wire:confirm="{{ __('tardis::menu_builder.confirm_remove') }}" class="btn btn-ghost btn-xs text-error">{{ __('tardis::menu_builder.remove') }}</button>
        @endif
    </div>
</div>
