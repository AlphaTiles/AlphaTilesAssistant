@extends('layouts.app')

@section('content')
<div class="container mx-auto max-w-2xl">
    <div class="card p-6">
        <h1 class="text-xl font-semibold">{{ __('Duplicate language pack') }}</h1>
        <p class="mt-2">{{ __('Choose which tabs to copy from :name.', ['name' => $languagePack->name]) }}</p>
        @if ($errors->any())
            <div class="alert alert-error mt-4"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        <form method="POST" action="{{ route('languagepack.duplicate.store', $languagePack) }}" class="mt-4">
            @csrf
            <label for="name" class="block font-semibold">{{ __('Name') }}</label>
            <input id="name" name="name" class="input input-bordered w-full mt-1" value="{{ old('name', __(':name (copy)', ['name' => $languagePack->name])) }}" maxlength="255" required>
            <fieldset class="mt-5">
                <legend class="font-semibold">{{ __('Duplicate tabs') }}</legend>
                @foreach ($sections as $key => [$label])
                    <div class="flex items-center justify-between gap-4 py-2 border-b">
                        <span>{{ __($label) }}</span>
                        <div class="flex gap-4">
                            <label><input type="radio" name="sections[{{ $key }}]" value="1" @checked(old("sections.$key", '1') == '1')> {{ __('Yes') }}</label>
                            <label><input type="radio" name="sections[{{ $key }}]" value="0" @checked(old("sections.$key", '1') == '0')> {{ __('No') }}</label>
                        </div>
                    </div>
                @endforeach
            </fieldset>
            <div class="flex gap-2 mt-5">
                <button type="submit" class="btn btn-primary">{{ __('Duplicate') }}</button>
                <a href="{{ route('dashboard') }}" class="btn btn-secondary">{{ __('Cancel') }}</a>
            </div>
        </form>
    </div>
</div>
@endsection
