<x-app-layout title="Review replacement">
    <x-form-errors />
    <p class="mb-4 text-sm">Custody handover to <strong>{{ $scope['recipient'] }}</strong>@if($scope['department']) ({{ $scope['department'] }}) @endif</p>
    <div class="mb-4 grid gap-4 sm:grid-cols-2">
        <section class="rounded-xl border border-amber-200 bg-amber-50 p-4"><h2 class="text-xs font-medium text-amber-900">Faulty unit → Maintenance</h2><p class="my-2 font-mono text-lg font-semibold">{{ $scope['faulty_tag'] }}</p><p class="text-sm">{{ $scope['faulty_from'] }} → {{ $scope['repair_to'] }}</p><p class="mt-2 text-sm">{{ $scope['problem'] }}</p><p class="mt-2 text-xs text-slate-600">Current assignment will be returned.</p></section>
        <section class="rounded-xl border border-emerald-200 bg-emerald-50 p-4"><h2 class="text-xs font-medium text-emerald-900">Replacement → Assigned</h2><p class="my-2 font-mono text-lg font-semibold">{{ $scope['spare_tag'] }}</p><p class="text-sm">{{ $scope['spare_from'] }} → {{ $scope['spare_to'] }}</p><p class="mt-2 text-sm">{{ $scope['reason'] }}</p><p class="mt-2 text-xs text-slate-600">Only the reviewed physical movements are recorded.</p></section>
    </div>
    <form method="POST" action="{{ route('replacements.store') }}" class="space-y-3" data-submit-once>
        @csrf<input type="hidden" name="token" value="{{ $token }}">
        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="handover_confirmed" value="1" required class="mt-1 size-4 shrink-0 accent-emerald-700"><span>Confirm the custody handover to {{ $scope['recipient'] }} and the locations shown.</span></label>
        <div class="flex flex-wrap gap-2"><button class="button-primary">Confirm replacement</button><a class="button-secondary" href="{{ route('replacements.create', $scope['faulty_id']) }}">Start again</a><a class="button-secondary" href="{{ route('equipment.show', $scope['faulty_id']) }}">Cancel</a></div>
    </form>
</x-app-layout>
