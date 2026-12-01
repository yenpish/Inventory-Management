@php
    $single = count($rows) === 1;
    $heading = match($action) { 'permanent' => 'Delete permanently', 'recover' => 'Restore', default => ucfirst($action) }.' '.($single ? $rows[0]['name'] : count($rows).' records').'?';
    $blocked = in_array($action, ['delete', 'permanent'], true) ? $deletion['blocked'] : (collect($rows)->firstWhere('reason', '!=', null)['reason'] ?? null);
    $relatedCount = in_array($action, ['delete', 'permanent'], true) ? array_sum($deletion['counts']) - count($rows) : 0;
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
        @elseif(in_array($action, ['delete', 'permanent'], true) && $relatedCount > 0)
            <p class="text-sm text-slate-600">{{ $action === 'delete' ? 'Also moves' : 'Also deletes' }} <strong class="text-slate-800">{{ $relatedCount }} related {{ $relatedCount === 1 ? 'record' : 'records' }}</strong>{{ $action === 'delete' ? ' to Deleted Items.' : ' and their history.' }}</p>
        @endif
        @if($action === 'permanent' && !$blocked)
            <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-xs text-slate-600">
                @foreach($deletion['counts'] as $table => $count)
                    @if($count > 0)<div class="flex justify-between gap-2"><dt>{{ App\InventoryPurger::LABELS[$table] }}</dt><dd>{{ $count }}</dd></div>@endif
                @endforeach
            </dl>
        @endif
        @unless($blocked)
            <form method="POST" action="{{ route(in_array($action, ['recover', 'permanent'], true) ? 'deleted-records.store' : 'record-batches.store') }}" class="space-y-3" data-submit-once>
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                @if(!in_array($action, ['delete', 'recover', 'permanent'], true))<x-record-input name="confirmation" label="Type CONFIRM" placeholder="CONFIRM" required />@endif
                @if($action === 'permanent' && $relatedCount > 0)<label class="flex items-start gap-2 text-sm"><input type="checkbox" name="erase_history" value="1" required class="mt-1 shrink-0"><span>Permanently remove the related history.</span></label>@endif
                <div class="flex flex-wrap justify-end gap-2">
                    <a class="button-secondary" href="{{ route($kind.'.index') }}">Cancel</a>
                    <button class="{{ in_array($action, ['delete', 'permanent'], true) ? 'button-danger' : 'button-primary' }}">{{ match($action) { 'delete' => 'Delete', 'permanent' => 'Delete permanently', 'recover' => 'Restore', default => ucfirst($action) } }}</button>
                </div>
            </form>
        @else
            <div class="flex justify-end"><a class="button-secondary" href="{{ route($kind.'.index') }}">Cancel</a></div>
        @endunless
    </div>
</x-app-layout>
