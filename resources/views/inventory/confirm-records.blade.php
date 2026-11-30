<x-app-layout :title="ucfirst($action).' selected records'">
    <div class="mx-auto max-w-3xl space-y-4">
        <x-form-errors />
        <p class="text-sm">{{ ucfirst($action) }} {{ count($rows) }} selected {{ count($rows) === 1 ? ['categories' => 'category', 'items' => 'item', 'locations' => 'location', 'equipment' => 'equipment record'][$kind] : $kind }}. {{ $action === 'delete' ? 'Permanent deletion cannot be undone.' : 'Identity and operational history will be preserved.' }}</p>
        <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white px-4">
            @foreach($rows as $row)
                <li class="py-3"><p class="font-medium wrap-anywhere">{{ $row['name'] }} @if($row['code'] !== $row['name'])<span class="font-mono text-xs text-slate-500">{{ $row['code'] }}</span>@endif</p><p class="mt-1 text-sm {{ $row['reason'] ? 'text-red-800' : 'text-slate-600' }}">{{ $row['reason'] ?? 'Eligible' }}</p></li>
            @endforeach
        </ul>
        @if(collect($rows)->contains(fn ($row) => $row['reason'] !== null))
            <p role="alert" class="text-sm text-red-800">Nothing will be changed by ordinary deletion. Choose another option or change the selection.</p>
        @else
            <form method="POST" action="{{ route('record-batches.store') }}" class="space-y-3" data-submit-once>
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <x-record-input name="confirmation" label="Type CONFIRM" placeholder="CONFIRM" required />
                <button class="{{ $action === 'delete' ? 'button-danger' : 'button-primary' }}">Confirm {{ $action }} of {{ count($rows) }} {{ count($rows) === 1 ? 'record' : 'records' }}</button>
            </form>
        @endif
        @if($action === 'delete')
            <section class="space-y-2 rounded-lg border border-slate-200 bg-white p-3">
                <h2 class="text-sm font-semibold">Other options</h2>
                <form method="POST" action="{{ route('record-batches.preview') }}">
                    @csrf
                    <input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="action" value="archive">
                    @foreach($rows as $row)<input type="hidden" name="ids[]" value="{{ $row['id'] }}">@endforeach
                    <button class="button-secondary">Review Archive</button>
                </form>
                @if(app()->environment('local') && in_array(config('database.connections.'.config('database.default').'.database'), ['inventory_management', 'inventory_demo'], true))
                    @if(app(\App\LocalMaintenance::class)->candidate())
                        <form method="POST" action="{{ route('local-maintenance.preview') }}">
                            @csrf
                            <input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="action" value="purge">
                            @foreach($rows as $row)<input type="hidden" name="ids[]" value="{{ $row['id'] }}">@endforeach
                            <button class="button-danger">Delete permanently with related data</button>
                        </form>
                    @else
                        <a href="{{ route('local-maintenance.index') }}" class="text-sm font-medium text-red-800 underline">Local cleanup options</a>
                    @endif
                @endif
            </section>
        @endif
        <a class="button-secondary" href="{{ route($kind === 'equipment' ? 'equipment.index' : $kind.'.index') }}">Cancel</a>
    </div>
</x-app-layout>
