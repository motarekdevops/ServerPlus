<x-filament-panels::page>
    {{ $this->table }}

    @if ($this->editingTemplate)
        <div
            x-data="{
                lineCount: 1,
                jar: null,
                updateLineCount(text) {
                    this.lineCount = (text.match(/\n/g) || []).length + 1;
                },
                initEditor(el, lang) {
                    this.jar = window.initTemplateEditor(el, lang, {
                        set: (code) => {
                            this.updateLineCount(code);
                            $wire.set('editorContent', code, false);
                        }
                    });
                }
            }"
            x-init="updateLineCount($wire.editorContent)"
            style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 9999; display: flex; align-items: center; justify-content: center; background: rgba(0,0,0,0.8); padding: 1rem;"
        >
            <div style="display: flex; flex-direction: column; width: 100%; max-width: 56rem; height: 90vh; border-radius: 0.75rem; border: 1px solid #374151; background: #111827; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.5);">
                <div style="display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid #374151; padding: 0.75rem 1.25rem;">
                    <div>
                        <h2 style="font-size: 1rem; font-weight: 600; color: white; margin: 0;">{{ $this->editingTemplate->name }}</h2>
                        <p style="font-size: 0.75rem; color: #9ca3af; margin: 0;">{{ $this->editingTemplate->description }}</p>
                    </div>
                    <button wire:click="cancelEditing" style="color: #9ca3af; background: none; border: none; cursor: pointer; padding: 0.375rem; border-radius: 0.5rem;">
                        <x-heroicon-o-x-mark style="width: 1.25rem; height: 1.25rem;" />
                    </button>
                </div>

                <div style="display: flex; align-items: center; gap: 0.75rem; border-bottom: 1px solid #374151; padding: 0.75rem 1.25rem;">
                    <label style="font-size: 0.875rem; font-weight: 500; color: #d1d5db;">Target server</label>
                    <select wire:model="selectedServerId" style="border-radius: 0.5rem; border: 1px solid #4b5563; background: #1f2937; color: white; font-size: 0.875rem; padding: 0.25rem 0.5rem;">
                        <option value="">Select a server</option>
                        @foreach (\App\Models\Server::all() as $server)
                            <option value="{{ $server->id }}">{{ $server->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div style="display: flex; flex-direction: column; flex: 1; min-height: 400px; overflow: hidden;">
                    <div style="display: flex; align-items: center; gap: 0.5rem; background: #0d1117; padding: 0.5rem 1rem; font-size: 0.75rem; color: #9ca3af;">
                        <span style="width: 0.625rem; height: 0.625rem; border-radius: 9999px; background: #ef4444;"></span>
                        <span style="width: 0.625rem; height: 0.625rem; border-radius: 9999px; background: #eab308;"></span>
                        <span style="width: 0.625rem; height: 0.625rem; border-radius: 9999px; background: #22c55e;"></span>
                        <span style="margin-left: 0.5rem;">{{ $this->fileName }}</span>
                    </div>

                    <div style="display: flex; flex: 1; overflow: hidden; background: #0d1117;">
                        <div style="user-select: none; overflow: hidden; background: #0d1117; padding: 0.75rem; text-align: right; font-family: monospace; font-size: 0.75rem; line-height: 1.5rem; color: #4b5563; min-width: 3rem;">
                            <template x-for="n in lineCount" :key="n">
                                <div x-text="n"></div>
                            </template>
                        </div>
                        <div
                            wire:ignore
                            x-init="initEditor($el, '{{ $this->editingTemplate->type }}')"
                            data-initial="{{ $this->editorContent }}"
                            spellcheck="false"
                            class="template-editor"
                            style="flex: 1; overflow: auto; background: #0d1117 !important; color: #e5e7eb !important; padding: 0.75rem; font-family: monospace; font-size: 0.75rem; line-height: 1.5rem; tab-size: 2;"
                        ></div>
                    </div>
                </div>

                @if ($applyError)
                    <div style="margin: 0 1.25rem 0.75rem; display: flex; align-items: flex-start; gap: 0.5rem; border-radius: 0.5rem; border: 1px solid #991b1b; background: rgba(127,29,29,0.5); padding: 0.75rem; font-size: 0.875rem; color: #fca5a5;">
                        <x-heroicon-o-exclamation-triangle style="width: 1rem; height: 1rem; flex-shrink: 0; margin-top: 0.125rem;" />
                        <pre style="white-space: pre-wrap; font-family: monospace; font-size: 0.75rem; margin: 0;">{{ $applyError }}</pre>
                    </div>
                @endif

                @if ($applySuccess)
                    <div style="margin: 0 1.25rem 0.75rem; display: flex; align-items: flex-start; gap: 0.5rem; border-radius: 0.5rem; border: 1px solid #166534; background: rgba(20,83,45,0.5); padding: 0.75rem; font-size: 0.875rem; color: #86efac;">
                        <x-heroicon-o-check-circle style="width: 1rem; height: 1rem; flex-shrink: 0; margin-top: 0.125rem;" />
                        <span>{{ $applySuccess }}</span>
                    </div>
                @endif

                <div style="display: flex; align-items: center; justify-content: flex-end; gap: 0.5rem; border-top: 1px solid #374151; padding: 0.75rem 1.25rem;">
                    <x-filament::button color="gray" wire:click="cancelEditing">
                        Cancel
                    </x-filament::button>
                    <x-filament::button color="primary" wire:click="submitTemplate" wire:loading.attr="disabled" wire:target="submitTemplate">
                        <span wire:loading.remove wire:target="submitTemplate">Apply</span>
                        <span wire:loading wire:target="submitTemplate">Applying…</span>
                    </x-filament::button>
                </div>
            </div>
        </div>
    @endif
</x-filament-panels::page>
