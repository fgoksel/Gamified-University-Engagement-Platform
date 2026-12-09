{{-- The points of one event, every award and every take-back (Task #178). --}}
<div class="overflow-x-auto">
    <table class="w-full text-left text-sm">
        <caption class="sr-only">{{ __('admin.event_moderation.points_history') }}</caption>
        <thead class="text-xs text-gray-500 dark:text-gray-400">
            <tr>
                <th scope="col" class="py-2 pe-3 font-medium">{{ __('admin.event_moderation.history_when') }}</th>
                <th scope="col" class="py-2 pe-3 font-medium">{{ __('admin.event_moderation.history_who') }}</th>
                <th scope="col" class="py-2 pe-3 text-end font-medium">{{ __('admin.event_moderation.history_points') }}</th>
                <th scope="col" class="py-2 pe-3 font-medium">{{ __('admin.event_moderation.history_how') }}</th>
                <th scope="col" class="py-2 font-medium">{{ __('admin.event_moderation.history_by') }}</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
            @foreach ($rows as $row)
                <tr>
                    <td class="py-2 pe-3 whitespace-nowrap">{{ $row['when'] }}</td>
                    <td class="py-2 pe-3">{{ $row['who'] }}</td>
                    <td class="py-2 pe-3 text-end tabular-nums {{ $row['reversal'] ? 'text-danger-600 dark:text-danger-400' : '' }}">{{ $row['points'] }}</td>
                    <td class="py-2 pe-3">
                        {{ $row['how'] }}
                        @if ($row['note'])
                            <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $row['note'] }}</span>
                        @endif
                    </td>
                    <td class="py-2">{{ $row['by'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
