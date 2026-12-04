<x-app-layout title="Return equipment" :back-url="route('equipment.show', $unit)" :back-label="$unit->asset_tag">
    <div class="mx-auto w-full max-w-2xl">
        <form action="{{ route('equipment.return', [$unit, $assignment]) }}" method="POST" data-submit-once class="space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
            @csrf
            <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
            <input type="hidden" name="return_confirmed" value="1">
            <x-form-errors />
            <div class="min-w-0"><p class="font-semibold wrap-anywhere">{{ $unit->asset_tag }}</p><p class="mt-1 text-sm text-slate-600 wrap-anywhere">{{ $unit->item->name }}</p></div>
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div class="min-w-0"><dt class="text-xs text-slate-500">Current recipient</dt><dd class="mt-1 wrap-anywhere">{{ $assignment->recipient_name }}</dd></div>
                <div class="min-w-0"><dt class="text-xs text-slate-500">Physical location</dt><dd class="mt-1 wrap-anywhere">{{ $unit->location->name }}</dd></div>
            </dl>
            <p class="text-sm text-slate-600">This ends the assignment and makes the equipment Available.</p>
            <div class="flex flex-wrap gap-2 border-t border-slate-100 pt-3"><a class="button-secondary" href="{{ route('equipment.show', $unit) }}">Cancel</a><button class="button-primary">Confirm return</button></div>
        </form>
    </div>
</x-app-layout>
