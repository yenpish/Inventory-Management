<x-app-layout title="Bulk receive" :back-url="route('stock.create', ['operation' => 'receive'])" back-label="Receive Stock">
    <div class="mx-auto w-full max-w-2xl">
        <form method="POST" action="{{ route('bulk-receipts.preview') }}" enctype="multipart/form-data" class="space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
            @csrf
            <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
            <x-form-errors />
            <div class="flex flex-wrap items-center justify-between gap-2"><p class="text-sm text-slate-600">UTF-8 CSV · Up to 100 rows · 256 KB</p><a class="button-secondary" href="{{ route('bulk-receipts.sample') }}">Download example CSV</a></div>
            <p class="text-xs text-slate-500">Replace example codes with your saved item and location codes. Reference is optional.</p>
            <div><label class="block text-sm font-medium" for="csv">CSV file <x-required-mark /></label><input id="csv" name="csv" type="file" accept=".csv,text/csv" required aria-describedby="csv-feedback" @if($errors->has('csv')) aria-invalid="true" @endif class="form-control mt-1 file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-1 file:text-sm"><div id="csv-feedback" class="mt-1 text-xs text-slate-500">One row per item/location position. @error('csv')<span class="block text-red-700">{{ $message }}</span>@enderror</div></div>
            <div class="flex flex-wrap gap-2 border-t border-slate-100 pt-3"><button class="button-primary">Review CSV</button><a class="button-secondary" href="{{ route('stock.create', ['operation' => 'receive']) }}">Cancel</a></div>
        </form>
    </div>
</x-app-layout>
