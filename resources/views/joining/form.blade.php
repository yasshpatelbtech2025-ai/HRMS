<x-joining-layout>
    <div class="mb-5">
        <h1 class="text-2xl font-bold text-gray-900">{{ __('Joining form') }}</h1>
        <p class="mt-1 max-w-2xl text-sm text-ink-3">
            {{ __('Welcome! Please fill in your details and attach the documents asked for. Fields marked * are required. HR will check them and set up your employee record.') }}
        </p>
    </div>

    @include('employees._form')
</x-joining-layout>
