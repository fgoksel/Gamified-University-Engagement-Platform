<x-filament-panels::page>
    <ul class="divide-y divide-gray-200 rounded-xl border border-gray-200 bg-white dark:divide-white/10 dark:border-white/10 dark:bg-gray-900">
        @foreach ($features as $feature)
            <li class="flex flex-wrap items-start justify-between gap-4 p-4">
                <div class="min-w-0 flex-1">
                    <p class="flex flex-wrap items-center gap-2 font-medium text-gray-950 dark:text-white">
                        {{ $feature['label'] }}
                        <x-filament::badge :color="$feature['on'] ? 'success' : 'gray'">
                            {{ $feature['on'] ? __('features.page.on') : __('features.page.off') }}
                        </x-filament::badge>
                    </p>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ $feature['description'] }}</p>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        {{ __('features.page.waits_for', ['question' => $feature['question']]) }}
                    </p>
                </div>
                <x-filament::button
                    :color="$feature['on'] ? 'gray' : 'primary'"
                    wire:click="toggle('{{ $feature['key'] }}')"
                    data-test="toggle-{{ $feature['key'] }}"
                >
                    {{ $feature['on'] ? __('features.page.turn_off') : __('features.page.turn_on') }}
                </x-filament::button>
            </li>
        @endforeach
    </ul>
</x-filament-panels::page>
