<x-joining-layout>
    <div class="mb-5">
        <h1 class="text-2xl font-bold text-gray-900">{{ __('Joining form') }}</h1>
        <p class="mt-1 max-w-2xl text-sm text-ink-3">
            {{ __('Welcome! Please fill in your details and attach the documents asked for. Fields marked * are required. HR will check them and set up your employee record.') }}
        </p>
        <p class="mt-1 max-w-2xl text-sm text-ink-3">
            {{ __('Press Save on any page to keep what you have filled in (Next saves too). You can close this page and open the link again on this phone or computer to carry on.') }}
        </p>
    </div>

    @include('employees._form')

    <script>
        // Save: send what is filled in so far (and any documents attached) to keep for this browser.
        window.saveJoiningDraft = async (form, quiet = false) => {
            const status = document.getElementById('joining-save-status');
            const say = (text, error = false) => { if (status) { status.textContent = text; status.classList.toggle('text-danger', error); } };
            if (! quiet) say(@js(__('Saving…')));
            const data = new FormData(form);
            data.delete('_method');
            // Only files actually chosen are sent.
            for (const [key, value] of [...data.entries()]) if (value instanceof File && value.size === 0) data.delete(key);
            try {
                const response = await fetch(@js(route('joining.draft', $token)), { method: 'POST', body: data, headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
                const result = await response.json().catch(() => ({}));
                if (! response.ok) {
                    say(result.errors ? Object.values(result.errors).flat().join(' ') : @js(__('Could not save. Check the connection and try again.')), true);
                    return;
                }
                // Saved documents are kept: they need not be attached again.
                for (const [field, name] of Object.entries(result.files || {})) {
                    const input = form.querySelector(`input[type=file][name="${field}"]`);
                    if (! input) continue;
                    input.value = '';
                    input.required = false;
                    let note = input.parentElement.querySelector('[data-saved-file]');
                    if (! note) { note = document.createElement('p'); note.dataset.savedFile = ''; note.className = 'mt-1 text-xs text-success'; input.insertAdjacentElement('afterend', note); }
                    note.textContent = @js(__('Saved:')) + ' ' + name;
                }
                say(@js(__('Saved')) + ' ' + result.saved_at);
            } catch (e) {
                say(@js(__('Could not save. Check the connection and try again.')), true);
            }
        };
    </script>
</x-joining-layout>
