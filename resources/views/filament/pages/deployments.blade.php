<x-filament-panels::page>
    <div style="display:flex; gap:.75rem; align-items:center;">
        <x-filament::input.wrapper>
            <x-filament::input.select wire:model.live="serverId">
                <option value="">Select a server</option>
                @foreach ($servers as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
        <x-filament::button wire:click="load" wire:loading.attr="disabled">Load running deployments</x-filament::button>
    </div>

    @foreach ($problems as $problem)
        <p style="color:#ef4444">{{ $problem }}</p>
    @endforeach

    @foreach ($items as $item)
        <x-filament::section collapsible collapsed>
            <x-slot name="heading">{{ $item['kind'] }} · {{ $item['name'] }} · {{ $item['state'] }}</x-slot>
            @foreach ($item['details'] as $label => $values)
                @if ($values)
                    <p style="font-weight:600; margin-top:.5rem">{{ $label }}</p>
                    @foreach ($values as $value)
                        <code style="display:block; word-break:break-all">{{ $value }}</code>
                    @endforeach
                @endif
            @endforeach
        </x-filament::section>
    @endforeach

    <x-filament::section heading="Deployed from ServerPlus (last 30)">
        @forelse ($history as $row)
            <details style="margin-bottom:.5rem">
                <summary>{{ $row->success ? '✅' : '❌' }} {{ $row->template }} → {{ $row->server->name }} · {{ $row->user?->name }} · {{ $row->created_at }}</summary>
                <pre style="white-space:pre-wrap">{{ $row->content }}</pre>
                <pre style="white-space:pre-wrap">{{ $row->output }}</pre>
            </details>
        @empty
            <p>No deployments yet.</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
