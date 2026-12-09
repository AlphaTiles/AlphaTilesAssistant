<?php
$repositoryClass = \App\Repositories\GameSettingsRepository::class;
$languagePackId = $languagePack ? $languagePack->id : '';
?>
@extends('layouts.app')

@section('content')

@include('layouts/langpacksteps')    

<div class="prose">

    <h1>{{ __('Game Settings') }}</h1>

	@if (!$hasAppId)
		<div class="mt-5 mb-5 flex max-w-3xl items-start gap-3 rounded-lg border border-amber-300 bg-amber-50 p-4 text-amber-900 shadow-sm" role="alert">
			<div>
				<div class="flex items-center gap-2">
					<i class="fa-solid fa-triangle-exclamation text-amber-600" aria-hidden="true"></i>
					<p class="m-0 font-semibold">{{ __('Must enter App ID') }}</p>
				</div>
				<p class="mt-1 text-sm">{{ __('Enter an App ID before continuing. An App ID is required to download the ZIP file from the Export tab.') }}</p>
			</div>
		</div>
	@endif

	<x-edit-settings 
		:language-pack-id=$languagePackId
		:settings=$settings
		:repository-class="$repositoryClass"
		:show-next=true
		form-path="game_settings"
		next-path="games"
		back-path="resources"
	/>
	
	<div class="mt-4">
		<a href="/dashboard">{{ __('Back to Dashboard') }}</a>
	</div>
</div>

@endsection
