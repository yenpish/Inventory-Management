<x-app-layout title="Find">
    @if($errors->any())
        <x-form-errors />
    @elseif($search === '')
        <p class="text-sm text-slate-500">Find equipment, items or locations by tag, code or name.</p>
    @elseif(collect($groups)->every(fn ($records) => $records->isEmpty()))
        <p role="status" class="text-sm text-slate-600">No matching records for “{{ $search }}”.</p>
    @else
        <div class="space-y-4">
            @foreach($groups as $label => $records)
                @if($records->isNotEmpty())
                    <section aria-label="{{ $label }} results">
                        <div class="mb-2 flex flex-wrap items-center gap-2"><h2 class="text-sm font-semibold">{{ $label }}</h2>@if($records->count() > 10)<p class="text-xs text-slate-500">First 10 matches. Refine your search for more.</p>@endif</div>
                        <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white">
                            @foreach($records->take(10) as $record)
                                @php
                                    $equipment = $label === 'Equipment';
                                    $url = route(match($label) { 'Equipment' => 'equipment.show', 'Items' => 'items.show', default => 'locations.show' }, $record);
                                    $code = $equipment ? $record->asset_tag : $record->code;
                                    $name = $equipment ? $record->item->name : $record->name;
                                @endphp
                                <li><a href="{{ $url }}" class="flex min-w-0 items-start justify-between gap-3 rounded-lg px-4 py-3 text-sm hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-emerald-600">
                                    <div class="min-w-0"><p class="font-medium text-emerald-900 wrap-anywhere"><span class="font-mono">{{ $code }}</span> · {{ $name }}</p>
                                        <p class="mt-1 text-xs text-slate-500 wrap-anywhere">@if($equipment){{ $record->location->name }} · {{ \App\Models\Equipment::Statuses[$record->status] }}@elseif($label === 'Items'){{ $record->tracking_type === 'stock' ? 'Stock' : 'Asset' }}@elseif($record->parent){{ $record->parent->name }} · {{ $record->parent->code }}@else Top-level location @endif @if($record->trashed()) · Archived @elseif(!$equipment && !$record->is_active) · Inactive @endif</p>
                                        @if($equipment && ($record->serial_number || $record->brand || $record->model))<p class="mt-1 text-xs text-slate-500 wrap-anywhere">{{ implode(' · ', array_filter([$record->serial_number ? 'Serial '.$record->serial_number : null, trim($record->brand.' '.$record->model)])) }}</p>@endif
                                    </div><x-icon name="arrow" class="mt-0.5 size-4 text-slate-400" />
                                </a></li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            @endforeach
        </div>
    @endif
</x-app-layout>
