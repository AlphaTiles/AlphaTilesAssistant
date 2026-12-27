<?php
use App\Enums\TileTypeEnum;
?>

<?php 
$typeField = $nr > 1 ? 'type' . $nr : 'type';
$errorClass = isset($errorKeys) && in_array('items{{ $nr }}.' . $key . '.type', $errorKeys) ? 'inputError' : ''; 
$hideTypeSelectionClass = '';
$hideAddLinkClass = (!empty($tile->{$typeField}) || ($nr === 3 && empty($tile->type2))) ? 'hidden' : '';
?>
@if($nr > 1)
    <?php $hideTypeSelectionClass = empty($tile->{$typeField}) ? 'hidden' : ''; ?>
    <input type="hidden" id="remove_type{{ $key }}_{{ $nr }}" name="items[{{ $key }}][remove_type{{ $nr }}]" value="0">
    <div id="add_type{{ $key }}_{{ $nr }}" class="{{$hideAddLinkClass}} text-xs">
        <a href="#" onclick="addType(event, {{ $key }}, {{ $nr }})">{{ __('Add type') }}</a>
        <button type="button" aria-label="{{ __('Additional types') }}" data-title="{{ __('Additional types') }}" data-help="{{ __('In most cases, setup for multi-function symbols is not necessary. See this YouTube <a href=\'https://www.youtube.com/watch?v=s-HAUAc6tAg\' target=\'_blank\'>video</a> for more information.') }}" onclick="openAlert(this.dataset.title, this.dataset.help)"><i class="fa-solid fa-circle-info" aria-hidden="true"></i></button>
    </div>
@endif
<div id="show_type{{ $key }}_{{ $nr }}" class="{{$hideTypeSelectionClass}} h-7">
    {{ $nr }}:
    <select name="items[{{ $key }}][{{ $typeField }}]" class="{{ $errorClass }}">
        <option value=""></option>
    @foreach(TileTypeEnum::cases() as $optionKey => $typeEnum)
        <?php 
        $typeValue = old('items{{ $nr }}.' . $key . '.type') ?? $tile->{$typeField};
        $selected = $typeValue === $typeEnum->value ? 'selected' : ''; 
        ?>								
        <option value="{{ $typeEnum->value }}" {{ $selected }}>{{ $typeEnum->value }}: {{ $typeEnum->label() }}</option>
    @endforeach		
    </select>
    @if($nr > 1)
        <button type="button" onclick="removeType({{ $key }}, {{ $nr }})" class="text-red-700 text-xs" aria-label="{{ __('Remove type') }} {{ $nr }}: {{ $tile->value }}">{{ __('Remove') }}</button>
    @endif
</div>
