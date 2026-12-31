@extends('layouts.app')

@section('content')
<div class="container mx-auto max-w-2xl">
    <h1 class="text-xl font-semibold">{{ __('Import media') }}</h1>
    <p class="mt-3">{{ __('Language pack') }}: <strong>{{ $languagePack->name }}</strong></p>
    <p class="mt-3">{{ __('Choose the Google Drive folder previously exported from this language pack. Media names are read from the wordlist, gametiles and syllables sheets. Missing files are left unchanged.') }}</p>
    <fieldset class="mt-4">
        <legend class="font-semibold">{{ __('Replace') }}</legend>
        <label class="block mt-2"><input type="checkbox" name="type" value="word_audio" @checked($section === 'wordlist')> {{ __('Word audio (audio_words)') }}</label>
        <label class="block mt-2"><input type="checkbox" name="type" value="word_image"> {{ __('Word images (images_words)') }}</label>
        <label class="block mt-2"><input type="checkbox" name="type" value="tile_audio" @checked($section === 'tiles')> {{ __('Tile audio (audio_tiles_optional)') }}</label>
        <label class="block mt-2"><input type="checkbox" name="type" value="syllable_audio" @checked($section === 'syllables')> {{ __('Syllable audio (audio_syllables_optional)') }}</label>
    </fieldset>
    <p class="mt-3 text-sm">{{ __('Audio must be MP3 and no larger than 50 KB. Images must be PNG or JPG and no larger than 300 KB.') }}</p>
    <button id="select-folder" type="button" class="btn btn-primary mt-4">{{ __('Select Google Drive Folder') }}</button>
    <div id="result" role="status" aria-live="polite" class="mt-4"></div>
    <p class="mt-4"><a href="{{ url('/languagepack/' . $section . '/' . $languagePack->id) }}">{{ __('Back') }}</a></p>
</div>
@endsection

@section('scripts')
@include('partials.drive-folder-browser')
<script>
    const importUrl = @json(route('languagepack.media-import.store', $languagePack));
    const statusUrl = @json(route('languagepack.media-import.status', [$languagePack, 'JOB_ID']));
    const pageUrl = @json(route('languagepack.media-import.create', ['languagePack' => $languagePack, 'section' => $section]));
    const result = document.getElementById('result');
    const button = document.getElementById('select-folder');
    const statusKey = 'word-media-import-{{ $languagePack->id }}';
    const headers = { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) };

    async function poll(jobId) {
        try {
            const response = await fetch(statusUrl.replace('JOB_ID', encodeURIComponent(jobId)), { headers });
            if (!response.ok) throw new Error(@json(__('Could not check import status.')));
            const data = await response.json();
            if (data.status === 'running') {
                result.textContent = @json(__('Import in progress. You can return to this page to see the result.'));
                setTimeout(() => poll(jobId), 3000);
                return;
            }
            localStorage.removeItem(statusKey);
            button.disabled = false;
            if (data.status === 'failed') throw new Error(@json(__('The import failed. Some files may already have been replaced.')));
            result.textContent = @json(__('Files updated:')) + ' ' + data.updated;
            if (data.errors.length) {
                const list = document.createElement('ul');
                data.errors.forEach(message => { const item = document.createElement('li'); item.textContent = message; list.appendChild(item); });
                result.appendChild(list);
            }
        } catch (error) {
            result.textContent = error.message;
            button.disabled = false;
        }
    }

    button.addEventListener('click', async () => {
        const types = Array.from(document.querySelectorAll('input[name="type"]:checked'), input => input.value);
        if (!types.length) { result.textContent = @json(__('Select at least one type of media.')); return; }
        button.disabled = true;
        try {
            const folder = await selectDriveFolder({ title: @json(__('Select the exported language pack folder')), onUnauthorized: () => { window.location.href = pageUrl; } });
            if (!folder) { button.disabled = false; return; }
            const response = await fetch(importUrl, { method: 'POST', headers, body: JSON.stringify({ folderId: folder.id, types }) });
            const data = await response.json();
            if (response.status === 401) { window.location.href = pageUrl; return; }
            if (!response.ok) throw new Error(data.message || @json(__('Could not start the import.')));
            localStorage.setItem(statusKey, data.jobId);
            poll(data.jobId);
        } catch (error) {
            result.textContent = error.message;
            button.disabled = false;
        }
    });
    const activeJob = localStorage.getItem(statusKey);
    if (activeJob) { button.disabled = true; poll(activeJob); }
</script>
@endsection
