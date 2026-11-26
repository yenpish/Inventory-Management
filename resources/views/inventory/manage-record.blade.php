<x-app-layout title="Manage record">
    <div class="mx-auto max-w-2xl space-y-4"><x-form-errors />
        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-500">{{ ucfirst($kind) }}</p><h2 class="mt-1 text-lg font-semibold wrap-anywhere">{{ $record->name ?? $record->asset_tag }}</h2><p class="mt-1 text-sm text-slate-500">{{ $record->code ?? $record->serial_number }}</p>
            @unless($record->trashed())<a class="button-secondary mt-3" href="{{ $kind === 'equipment' ? route('equipment.edit', $record) : route('catalog.edit', ['kind' => $kind, 'record' => $record->id]) }}">Edit details</a>@endunless
            @if($record->trashed())
                <p class="mt-4 text-sm">Restore makes this record visible again. It does not restore parents or change operational status.</p><form class="mt-4" method="POST" action="{{ route('records.update', [$kind, $record->id]) }}">@csrf<input type="hidden" name="action" value="restore"><button class="button-primary">Restore record</button></form>
            @else
                <div class="mt-4 border-t border-slate-100 pt-4"><h3 class="font-medium">Archive</h3><p class="mt-1 text-sm text-slate-500">Hide from ordinary listings; preserve identity and history. This is not retirement or disposal.</p>
                    @if($archiveReason)<p role="status" class="mt-2 text-sm text-amber-800">{{ $archiveReason }}</p>@else<form class="mt-3" method="POST" action="{{ route('records.update', [$kind, $record->id]) }}">@csrf<input type="hidden" name="action" value="archive"><button class="button-secondary">Archive record</button></form>@endif
                </div>
            @endif
            <div class="mt-5 border-t border-slate-100 pt-4"><h3 class="font-medium">Permanent deletion</h3>
                @if($deleteReason)<p role="status" class="mt-2 text-sm text-slate-600">{{ $deleteReason }}</p>@else<p class="mt-1 text-sm text-slate-600">No dependencies were found. Deletion cannot be undone. Type DELETE to remove this record only.</p><form method="POST" action="{{ route('records.update', [$kind, $record->id]) }}" class="mt-3 flex flex-wrap items-end gap-3">@csrf<input type="hidden" name="action" value="delete"><div><label for="confirmation" class="block text-xs font-medium">Confirmation <x-required-mark /></label><input id="confirmation" name="confirmation" required pattern="DELETE" autocomplete="off" class="form-control mt-1" placeholder="DELETE"></div><button class="button-danger">Permanently delete</button></form>@endif
            </div>
        </div>
    </div>
</x-app-layout>
