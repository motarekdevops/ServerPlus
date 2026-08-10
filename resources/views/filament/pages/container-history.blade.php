<div class="space-y-2">
    @forelse ($events as $event)
        <div class="flex items-center justify-between rounded-lg border p-3 dark:border-gray-700">
            <div>
                <p class="text-sm font-medium">
                    {{ $event->from_state ?? '—' }} → {{ $event->to_state }}
                    <span class="text-xs text-gray-500">({{ $event->event_type }})</span>
                </p>
                <p class="text-xs text-gray-500">
                    By {{ $event->triggered_by ?? 'unknown' }}
                </p>
            </div>
            <div class="text-right">
                <p class="text-sm">{{ $event->occurred_at->format('Y-m-d H:i:s') }}</p>
                <p class="text-xs text-gray-500">{{ $event->occurred_at->diffForHumans() }}</p>
            </div>
        </div>
    @empty
        <p class="text-sm text-gray-500">No events recorded yet.</p>
    @endforelse
</div>
