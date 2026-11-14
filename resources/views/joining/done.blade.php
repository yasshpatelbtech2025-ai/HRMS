<x-joining-layout>
    <div class="mx-auto max-w-lg rounded-lg border border-line bg-surface px-6 py-10 text-center shadow-hairline">
        <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-success-soft text-success">
            <x-icon name="check" class="size-6" stroke="2.5" />
        </span>
        <h1 class="mt-4 text-xl font-semibold text-ink">{{ __('Thank you, your details have been sent') }}</h1>
        <p class="mt-2 text-sm text-ink-3">{{ __('HR will check them and contact you if anything is missing. You can close this page.') }}</p>
        @if ($sent ?? false)
            <a href="{{ route('joining.pf-nomination', $token) }}" target="_blank" class="mt-6 inline-flex items-center gap-1.5 rounded-md border border-line-strong bg-surface px-4 py-2 text-sm font-medium text-ink hover:bg-sunken">{{ __('Print my PF nomination (Form 2)') }}</a>
            <p class="mt-2 text-xs text-ink-3">{{ __('Print it, sign it and hand it to HR.') }}</p>
        @endif
    </div>
</x-joining-layout>
