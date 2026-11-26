<x-app-layout :title="ucfirst($action).' selected records'">
    <div class="mx-auto max-w-3xl space-y-4">
        <x-form-errors />
        <p class="text-sm">{{ ucfirst($action) }} {{ count($rows) }} selected {{ count($rows) === 1 ? ['categories' => 'category', 'items' => 'item', 'locations' => 'location', 'equipment' => 'equipment record'][$kind] : $kind }}. {{ $action === 'delete' ? 'Permanent deletion cannot be undone.' : 'Identity and operational history will be preserved.' }}</p>
        <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white px-4">
            @foreach($rows as $row)
                <li class="py-3"><p class="font-medium wrap-anywhere">{{ $row['name'] }} <span class="font-mono text-xs text-slate-500">{{ $row['code'] }}</span></p><p class="mt-1 text-sm {{ $row['reason'] ? 'text-red-800' : 'text-slate-600' }}">{{ $row['reason'] ?? 'Eligible' }}</p></li>
            @endforeach
        </ul>
        @if(collect($rows)->contains(fn ($row) => $row['reason'] !== null))
            <p role="alert" class="text-sm text-red-800">Nothing will be changed. Remove blocked records from the selection and review again.</p>
        @else
            <form method="POST" action="{{ route('record-batches.store') }}" class="space-y-3" data-submit-once>
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <x-record-input name="confirmation" label="Type CONFIRM" placeholder="CONFIRM" required />
                <button class="{{ $action === 'delete' ? 'button-danger' : 'button-primary' }}">Confirm {{ $action }} of {{ count($rows) }} {{ count($rows) === 1 ? 'record' : 'records' }}</button>
            </form>
        @endif
        <a class="button-secondary" href="{{ route($kind === 'equipment' ? 'equipment.index' : $kind.'.index') }}">Cancel</a>
    </div>
</x-app-layout>
