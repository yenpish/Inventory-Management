@props(['item' => null, 'available' => '0.0000', 'itemId' => '', 'quantity' => '', 'index' => 'new', 'errors' => null])
@php($errors ??= new \Illuminate\Support\ViewErrorBag)
<div data-issue-row data-item-id="{{ $itemId }}" data-available="{{ $available }}" data-unit="{{ $item?->unit_of_measure }}" class="grid items-start gap-3 border-t border-slate-100 pt-3 sm:grid-cols-[minmax(0,1fr)_11rem_auto]">
    <input type="hidden" name="rows[{{ $index }}][item_id]" value="{{ $itemId }}">
    <div class="min-w-0">
        <p data-issue-name class="text-sm font-medium wrap-anywhere">{{ $item?->name ?? 'Unavailable item' }}</p>
        <p data-issue-code class="mt-1 font-mono text-xs text-slate-500 wrap-anywhere">{{ $item?->code }}</p>
        <p data-issue-available class="mt-1 text-xs text-slate-500 wrap-anywhere">Available: {{ \App\QuantityFormatter::format($available) }} {{ $item?->unit_of_measure }}</p>
    </div>
    <div class="min-w-0">
        <label for="issue-quantity-{{ $index }}" class="block text-sm font-medium">Quantity to issue <x-required-mark /><span data-issue-quantity-item class="sr-only"> for {{ $item?->name }}</span></label>
        <input id="issue-quantity-{{ $index }}" name="rows[{{ $index }}][quantity]" data-issue-quantity type="text" inputmode="decimal" required maxlength="19" value="{{ $quantity }}" aria-describedby="issue-feedback-{{ $index }}" @if($errors->has('rows.'.$index.'.quantity')) aria-invalid="true" @endif class="form-control mt-1">
        <div id="issue-feedback-{{ $index }}" data-issue-feedback class="mt-1 text-xs">
            <output data-issue-remaining aria-live="polite" hidden></output>
            @error('rows.'.$index.'.quantity')<p data-issue-server-error class="mt-1 text-red-700">{{ $message }}</p>@enderror
            @error('rows.'.$index.'.item_id')<p class="mt-1 text-red-700">{{ $message }}</p>@enderror
        </div>
    </div>
    <button type="button" data-issue-remove class="button-secondary sm:mt-6" aria-label="Remove {{ $item?->name ?? 'item' }}">Remove</button>
</div>
