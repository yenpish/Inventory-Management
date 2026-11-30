@php
    $single = count($rows) === 1;
    $heading = ucfirst($action).' '.($single ? $rows[0]['name'] : count($rows).' records').'?';
    $blocked = $action === 'delete' ? $deletion['blocked'] : (collect($rows)->firstWhere('reason', '!=', null)['reason'] ?? null);
    $relatedCount = $action === 'delete' ? array_sum($deletion['counts']) - count($rows) : 0;
@endphp
<x-app-layout :title="$heading" :wrap-title="true">
    <div class="mx-auto max-w-xl space-y-3 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
        <x-form-errors />
        @if(!$single)
            <ul aria-label="Selected records" class="max-h-60 space-y-2 overflow-y-auto text-sm">
                @foreach($rows as $row)
                    <li class="min-w-0 wrap-anywhere"><span class="font-medium">{{ $row['name'] }}</span>@if($row['code'] !== $row['name'])<span class="ml-1 text-xs text-slate-500">{{ $row['code'] }}</span>@endif
                        @if(!empty($row['summary']))<span class="block text-xs text-slate-500">{{ $row['summary'] }}</span>@endif
                    </li>
                @endforeach
            </ul>
        @elseif($rows[0]['code'] !== $rows[0]['name'])
            <p class="text-sm text-slate-500 wrap-anywhere">{{ $rows[0]['code'] }}</p>
        @endif
        @if($blocked)
            <p role="alert" class="text-sm text-red-800">{{ $blocked }}</p>
        @elseif($action === 'delete' && $relatedCount > 0)
            <p class="text-sm text-slate-600">Also deletes <strong class="text-slate-800">{{ $relatedCount }} related {{ $relatedCount === 1 ? 'record' : 'records' }}</strong>@if($deletion['impact']) ({{ $deletion['impact'] }})@endif{{ $deletion['counterparts'] ? '; other equipment and its assignments are kept.' : '.' }}</p>
        @endif
        @unless($blocked)
            <form method="POST" action="{{ route('record-batches.store') }}" class="space-y-3" data-submit-once>
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                @if($action !== 'delete')<x-record-input name="confirmation" label="Type CONFIRM" placeholder="CONFIRM" required />@endif
                <div class="flex flex-wrap justify-end gap-2">
                    <a class="button-secondary" href="{{ route($kind.'.index') }}">Cancel</a>
                    <button class="{{ $action === 'delete' ? 'button-danger' : 'button-primary' }}">{{ $action === 'delete' ? 'Delete permanently' : ucfirst($action) }}</button>
                </div>
            </form>
        @else
            <div class="flex justify-end"><a class="button-secondary" href="{{ route($kind.'.index') }}">Cancel</a></div>
        @endunless
    </div>
</x-app-layout>
