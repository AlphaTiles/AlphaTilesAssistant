<?php

$typeField = $nr > 1 ? 'type' . $nr : 'type';
$fileField = $nr > 1 ? "file{$nr}" : 'file';
$fileIdKey = $nr > 1 ? "file{$nr}_id" : 'file_id';
$fileRelation = $fileField;
$hideFileSelectionClass = ''; 
$previousFileValue = old('items' . $nr . '.' . $key . '.file');

if(empty($item->{$typeField}) && $nr > 1) {
    $hideFileSelectionClass = 'hidden';
}
?>

<div id="show_file{{ $key }}_{{ $nr }}" class="h-7 {{$hideFileSelectionClass}} flex">
    <div>
    {{ $nr }}:
    <input type="file" name="items[{{ $key }}][{{ $fileField }}]" class="custom-file-input" id="chooseFile" value="{{ $previousFileValue }}">
    </div>   
    @if($errors->has('items.' . $key . '.' . $fileField))
        <div class="error">{{ __('The file upload failed.') }}</div>
    @else
        <div>
        @if($item->{$fileRelation} && $item->{$fileRelation}->file_path)
            @php
                $storedFilename = basename($item->{$fileRelation}->file_path);
                $extension = strtolower(pathinfo($storedFilename, PATHINFO_EXTENSION));
            @endphp
            @if($extension === 'mp3')
                <audio controls style="width: 200px; height: 30px; margin-top: 5px;">
                    <source src="/languagepack/items/{{ $item->languagepackid }}/download/{{ rawurlencode($storedFilename) }}?{{ time() }}" type="audio/mpeg">
                    {{ __('Your browser does not support the audio element.') }}
                </audio> 								
            @else
                <img width="30" src="/languagepack/items/{{ $item->languagepackid }}/download/{{ rawurlencode($storedFilename) }}?{{ time() }}" />
            @endif
        @endif
        @if(!empty($item->{$fileIdKey}))
            <input type="hidden" name="items[{{ $key }}][{{ $fileIdKey }}]" value="{{ $item->$fileIdKey }}">
        @endif
        </div>
    @endif									
</div>
