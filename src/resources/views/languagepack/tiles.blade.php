<?php
use App\Enums\TabEnum;
use Illuminate\Support\Arr;
$tabEnum = TabEnum::TILE;
?>

@extends('layouts.app')

@section('content')

@include('layouts/langpacksteps')    

<div class="prose">

    <h1>{{ __('Tiles') }}</h1>
    <p><a href="{{ route('languagepack.media-import.create', ['languagePack' => $languagePack, 'section' => 'tiles']) }}">{{ __('Import tile audio from Google Drive') }}</a></p>
	
	<div>
		<div x-data="{ showMessage: true }" x-show="showMessage" x-init="setTimeout(() => showMessage = false, 3000)">
			@if (session()->has('success'))
			<div class="p-3 text-green-700 bg-green-300 rounded">
				{{ session()->get('success') }}
			</div>
			@endif
		</div>	
		<?php 
		$itemsData = old('items') ?? request()['items'] ?? $items;
		$deleteValues = old('items') ? Arr::pluck(old('items') , 'delete') : Arr::pluck($itemsData , 'delete'); 
		$deleteValues = array_pad($deleteValues, count($items), null);
		?>
		@if($items && in_array(1, $deleteValues))
		<form method="post" action="{{ route('delete-tiles', $languagePack->id) . '?' . http_build_query(request()->query()) }}" enctype="multipart/form-data">			
		@csrf
		@method('DELETE')
		<div class="alert mb-3">  				
			<div class="block p-2">
				<h3 class="mt-0">{{ __('Are you sure want to delete the following items?') }}</h3>
				<?php $tileDeleteIds = []; ?>
				@foreach ($items as $key => $tile)					
					@if(isset($deleteValues[$key]))
						<?php array_push($tileDeleteIds, $tile->id); ?>
						<div>{{ $tile->value }}</div>
					@endif
				@endforeach					
				<div class="mt-2">
					<input type="hidden" name="deleteIds" value="{{ implode(',', $tileDeleteIds); }}" />
					<button name="btnCancel" value="cancel" class="btn btn-sm">{{ __('Cancel') }}</button>
					<button name="btnDelete" value="delete" class="btn btn-sm btn-primary">{{ __('Yes') }}</button>
				</div>
			</div>
		</div>	
		</form>						
		@endif

	@php
		$validationErrors = $validationErrors ?? session('validationErrors');
		$saveMessage = $saveMessage ?? session('saveMessage');
	@endphp

	@if(!empty($saveMessage))
	<div class="p-3 mb-3 text-blue-700 bg-blue-100 rounded">
		{{ $saveMessage }}
	</div>
	@endif

	@if(!empty($validationErrors))
	<x-validation-errors
		:languagePack="$languagePack"
		:errors=$validationErrors
		:tab="$tabEnum"
	/>	
	@endif	

	@if ($errors->any())
	<div class="alert alert-error">
		<ul class="block">
			<?php 
			$errorKeys = $errors->keys();
			$errorsUnique = array_unique($errors->all());
			?>
			@foreach ($errorsUnique as $error)
				<li class="block">{{ $error }}</li>
			@endforeach
		</ul>
	</div>
	@endif

	@if($languagePack->tiles()->exists())
	<div class="flex flex-wrap items-center gap-4 my-4" style="margin-top: 1.5rem;">
		@if(count($items) > 0)
		<div>
			<input type="radio" form="tiles-edit-form" name="orderBy" value="value" {{ $orderby == 'value' ? 'checked' : '' }} onChange="this.form.submit();"> {{ __('Sort Tiles A to Z') }}
			<input type="radio" form="tiles-edit-form" name="orderBy" value="id" {{ $orderby == 'id' ? 'checked' : '' }} onChange="this.form.submit();"> {{ __('App Order') }}
			<a href="{{ route('tiles.reorder', $languagePack) }}" class="btn btn-sm btn-secondary ml-2 no-underline" onclick="event.preventDefault(); autoSavePage(this.href);">{{ __('Reorder tiles') }}</a>
		</div>
		@endif
		<x-paginated-search :url="url('/languagepack/tiles/' . $languagePack->id)" :results="$items" />
	</div>
	@endif
	<form id="tiles-edit-form" method="post" action="{{ route('update-tiles', $languagePack->id) . '?' . http_build_query(request()->query()) }}" enctype="multipart/form-data">
	@csrf
	@method('PATCH')
	@if(count($items) > 0)
		<div>
			<table class="table table-compact w-full">
				<colgroup>
					<col span="1" style="width: 5%;">
					<col span="1" style="width: 5%;">
					<col span="1" style="width: 15%;">
					<col span="1" style="width: 15%;">
					<col span="1" style="width: 35%;">
					<col span="1" style="width: 10%;">
					<col span="1" style="width: 20%;">
				</colgroup>                        
				<thead>
				<tr>
					<th>{{ __('Tile') }}</th> 
					<th>{{ __('Uppercase') }}</th> 
					<th>{{ __('Type') }}</th>
					<th>{{ __('Distractors') }} <a href="#" onClick="openAlert('{{ __('Distractors') }}', '{{ __('The three columns (Or1, Or2, Or3) contain “distractors”. They are used to provide alternative (incorrect) answers. For example, in the word-builder game to the right, the player has compared the two purple items and has correctly selected |r| and not |i|. The game tile |i| appears as an option because in the gameitems tab, the letter “i” is listed to the right of the row for the letter “r”. You should only select distractors from the items found in the first column of the gameitems tab.') }}', '/images/help/distractors.png');"><i class="fa-solid fa-circle-info"></i></a></th>                             
					<th>{{ __('Audio') }}</th>
					<th>{{ __('Stage') }} <a href="#" onClick="openAlert('{{ __('First Stage') }}', '{{ __('Define in which stage the tile should first appear') }}');"><i class="fa-solid fa-circle-info"></i></a></th>
					<th><input type="checkbox" onClick="checkAll(this, 'items')" /> {{ __('Delete') }}</th>
				</tr>
				</thead> 
				<tbody>
				@foreach($items as $key => $tile)
				<tr>
					<td>
					<input type="hidden" name="items[{{ $key }}][languagepackid]" value="{{ $tile->languagepackid }}">
						<input type="hidden" name="items[{{ $key }}][id]" value="{{ $tile->id }}" />
						<input type="hidden" name="items[{{ $key }}][value]" value="{{ $tile->value }}" />
						<a href="#" onClick="showTileInfo({{ $languagePack->id }}, {{ $tile->id }});">{{ $tile->value }}</a>
					</td> 
					<td>								
						<input type="text" size=2 name="items[{{ $key }}][upper]" value="{{ $tile->upper }}" />
					</td> 
					<td>						
						<div class="h-7">
						<x-select-type 
							:nr="1"
							:key=$key
							:tile=$tile
							:error-keys="$errorKeys ?? null"
						/>
						</div>
						<div class="mt-1">
						<x-select-type 
							:nr="2"
							:key=$key
							:tile=$tile
							:error-keys="$errorKeys ?? null"
						/>
						</div>
						<div class="mt-1">
						<x-select-type 
							:nr="3"
							:key=$key
							:tile=$tile
							:error-keys="$errorKeys ?? null"
						/>
						</div>
					</td> 
					<td>
						<?php $errorClass = isset($errorKeys) && in_array('items.' . $key . '.or_1', $errorKeys) ? 'inputError' : ''; ?>
						<input type="text" size=2 name="items[{{ $key }}][or_1]" value="{{ old('items.' . $key . '.or_1') ?? $tile->or_1 }}" class="{{ $errorClass }}" />
						<?php $errorClass = isset($errorKeys) && in_array('items.' . $key . '.or_2', $errorKeys) ? 'inputError' : ''; ?>
						<input type="text" size=2 name="items[{{ $key }}][or_2]" value="{{ old('items.' . $key . '.or_2') ?? $tile->or_2 }}" class="{{ $errorClass }}" />
						<?php $errorClass = isset($errorKeys) && in_array('items.' . $key . '.or_3', $errorKeys) ? 'inputError' : ''; ?>
						<input type="text" size=2 name="items[{{ $key }}][or_3]" value="{{ old('items.' . $key . '.or_3') ?? $tile->or_3 }}" class="{{ $errorClass }}" />
					</td> 
					<td>
						<div class="custom-file h-7">
							<x-select-file
							:nr="1"
							:key=$key
							:prefix="'tile'"
							:item=$tile
							:error-keys="$errorKeys ?? null"
							/>
						</div>
						<div class="mt-1 custom-file">						
							<x-select-file
							:nr="2"
							:key=$key
							:prefix="'tile'"
							:item=$tile
							:error-keys="$errorKeys ?? null"
							/>
						</div>
						<div class="mt-1 custom-file">						
							<x-select-file
							:nr="3"
							:key=$key
							:prefix="'tile'"
							:item=$tile
							:error-keys="$errorKeys ?? null"
							/>
						</div>
					</td> 
					<td>								
						<div class="h-7">1: <input type="number" min="0" size=3 name="items[{{ $key }}][stage]" value="{{ $tile->stage }}" /></div>
						<div id="stage{{ $key }}_2" class="{{ empty($tile->type2) ? 'hidden' : '' }}"><div class='h-7'>2: <input type="number" min="0" size=3 name="items[{{ $key }}][stage2]" value="{{ $tile->stage2 }}" /></div></div>
						<div id="stage{{ $key }}_3" class="{{ empty($tile->type3) ? 'hidden' : '' }}"><div class='h-7'>3: <input type="number" min="0" size=3 name="items[{{ $key }}][stage3]" value="{{ $tile->stage3 }}" /></div></div>
					</td> 					
					<td>
						<?php $delete = $deleteValues[$key] === '1'; ?>
						<input type="checkbox" name="items[{{ $key }}][delete]" value="1" 
							{{  $delete ? 'checked' : '' }} />
					</td>
				</tr>
				@endforeach
			</table>                    
		</div>

		<div>
			{!! $pagination !!}
		</div>

		<p class="p-3 bg-blue-200 rounded">{{ __('To delete an item, first select the check box(es) in the Delete column, then click on "Save".') }}</p>
		<p>
			<input type="submit" name="btnHiddenSave" id="saveButton" value="{{ __('Save') }}" class="hidden" />
			<input type="submit" name="btnSave" value="{{ __('Save') }}" class="btn-sm btn-primary ml-1" onClick='handleSaveReset();' />
		</p>			
	@endif

		</div>
	</form>

	<form id="formAddItems" method="post" action="/languagepack/tiles/{{ $languagePack->id }}" data-add-items-message="{{ __('Make sure you only include a single column of data that has the tiles.') }}">
		@csrf
		<div>
			<label for="add_items">{{ __('Add items (one tile per line):') }}</label><br>
			<textarea id="txtAddItems" name="add_items" rows=7 cols=40 class="leading-tight">{{ old('add_items') }}</textarea>
		</div>

		<div class="mt-3 w-9/12">		
			<input type="hidden" name="id" value="{{ $languagePack->id }}" />
			<input type="submit" name="btnAdd" value="{{ __('Add items') }}" class="btn-sm btn-primary ml-1" />
		</div>
	</form>
	<div class="mt-6 w-9/12">	
		<a href="#" onClick='autoSavePage("/languagepack/edit/{{ $languagePack->id }}");' class="inline-block no-underline btn-sm btn-secondary pt-0.5 font-normal">{{ __('Back') }}</a>
		@if($languagePack->tiles->count() > 0)
			<a href="#" onClick='autoSavePage("/languagepack/wordlist/{{ $languagePack->id }}");' class="inline-block no-underline btn-sm btn-primary ml-1 pt-0.5 text-white font-normal">{{ __('Next') }}</a>		
		@endif
	</div>

	<div class="mt-4">
		<a href="/dashboard">{{ __('Back to Dashboard') }}</a>
	</div>
</div>

@endsection

@section('scripts')
<script>	
function addType(event, key, nr) {
	var typeId = 'type' + key + '_' + nr;
	document.getElementById('remove_' + typeId).value = '0';
	var showType = document.getElementById('show_' + typeId);
	showType.classList.remove('hidden');

	var fileId = 'file' + key + '_' + nr;
	var showFile = document.getElementById('show_' + fileId);
	showFile.classList.remove('hidden');

	var stageId = 'stage' + key + '_' + nr;
	var showStage = document.getElementById(stageId);
	showStage.classList.remove('hidden');

	updateAddTypeLinks(key);

	event.preventDefault();
}

function removeType(key, nr) {
	var typeId = 'type' + key + '_' + nr;
	document.getElementById('remove_' + typeId).value = '1';
	var typeRow = document.getElementById('show_' + typeId);
	typeRow.querySelector('select').value = '';
	typeRow.classList.add('hidden');
	var fileRow = document.getElementById('show_file' + key + '_' + nr);
	fileRow.classList.add('hidden');
	fileRow.querySelectorAll('input[type="file"]').forEach(input => input.value = '');
	fileRow.querySelectorAll('input[type="hidden"]').forEach(input => input.remove());
	fileRow.querySelectorAll('audio, img').forEach(preview => preview.remove());
	var stageRow = document.getElementById('stage' + key + '_' + nr);
	stageRow.classList.add('hidden');
	stageRow.querySelector('input').value = '';
	updateAddTypeLinks(key);
}

function updateAddTypeLinks(key) {
	var hasSecond = !document.getElementById('show_type' + key + '_2').classList.contains('hidden');
	var hasThird = !document.getElementById('show_type' + key + '_3').classList.contains('hidden');
	document.getElementById('add_type' + key + '_2').classList.toggle('hidden', hasSecond);
	document.getElementById('add_type' + key + '_3').classList.toggle('hidden', !hasSecond || hasThird);
}

function showTileInfo(languagePackId, tileId) {

	fetch(`/api/tiles/words/${languagePackId}/${tileId}`)
		.then(response => response.json())
		.then(words => {
			const wordList = words.map(word => `<li>${word}</li>`).join('');			
			Swal.fire({
				title: "{{ __('Words in which tile is used') }}",
				html: `<ul>${wordList}</ul>`,
				confirmButtonColor: 'blue',
				confirmButtonText: "{{ __('Close') }}"
			});
		})
		.catch(error => {
			console.error('Error fetching words:', error);
			Swal.fire({
				title: "{{ __('Error') }}",
				text: "{{ __('Could not fetch words for the selected tile.') }}",
				confirmButtonText: "{{ __('Close') }}"
			});
		});
}

</script>
<script src="{{ asset('js/shared-scripts.js') }}"></script>
@endsection
