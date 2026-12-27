@extends('layouts.app')

@section('content')
@include('layouts/langpacksteps')

<style>
    #tile-order-list .tile-dragging {
        background-color: #dbeafe;
        outline: 2px solid #2563eb;
        outline-offset: -2px;
    }
</style>

<div class="prose">
    <h1>{{ __('Reorder tiles') }}</h1>
    <p>{{ __('Drag tiles to arrange the App Order. You can also focus a handle and use the up and down arrow keys.') }}</p>
    @if(session('success'))
        <div class="p-3 text-green-700 bg-green-300 rounded">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-error">{{ $errors->first() }}</div>
    @endif

    <form method="post" action="{{ route('tiles.reorder.save', $languagePack) }}" id="tile-order-form">
        @csrf
        <input type="hidden" name="original_order" value="{{ json_encode($tiles->pluck('id')->map(fn ($id) => (string) $id)->all()) }}">
        <input type="hidden" name="order" id="tile-order" value="{{ json_encode($tiles->pluck('id')->map(fn ($id) => (string) $id)->all()) }}">
        <ol id="tile-order-list" class="list-none p-0" style="max-width: 32rem;">
            @foreach($tiles as $tile)
                <li data-id="{{ $tile->id }}" class="flex items-center gap-3 p-2 mb-1 border rounded bg-white">
                    <button type="button" class="tile-drag-handle" style="cursor: grab; touch-action: none; padding: 0.4rem;" aria-label="{{ __('Reorder') }}: {{ $tile->value }}" aria-describedby="reorder-help">☰</button>
                    <span>{{ $tile->value }}</span>
                </li>
            @endforeach
        </ol>
        <span id="reorder-help" class="sr-only">{{ __('Use the up and down arrow keys to move this tile.') }}</span>
        <span id="reorder-status" class="sr-only" aria-live="polite"></span>
        <p>
            <button type="submit" class="btn-sm btn-primary">{{ __('Save App Order') }}</button>
            <a href="{{ url('/languagepack/tiles/' . $languagePack->id) }}" class="btn btn-sm btn-secondary no-underline">{{ __('Back to Tiles') }}</a>
        </p>
    </form>
</div>
@endsection

@section('scripts')
<script>
const tileList = document.getElementById('tile-order-list');
const tileOrder = document.getElementById('tile-order');
const reorderStatus = document.getElementById('reorder-status');
let activeDrag = null;

function updateTileOrder(item) {
    const rows = Array.from(tileList.children);
    tileOrder.value = JSON.stringify(rows.map(row => row.dataset.id));
    if (item) reorderStatus.textContent = `${item.querySelector('span').textContent}: ${rows.indexOf(item) + 1} / ${rows.length}`;
}

tileList.querySelectorAll('.tile-drag-handle').forEach(handle => {
    handle.addEventListener('pointerdown', event => {
        if (event.button !== 0) return;
        event.preventDefault();
        handle.focus();
        activeDrag = { handle: handle, pointerId: event.pointerId };
        handle.parentElement.classList.add('tile-dragging');
        handle.style.cursor = 'grabbing';
    });
    handle.addEventListener('keydown', event => {
        const item = handle.parentElement;
        if (event.key === 'ArrowUp' && item.previousElementSibling) {
            event.preventDefault();
            tileList.insertBefore(item, item.previousElementSibling);
        } else if (event.key === 'ArrowDown' && item.nextElementSibling) {
            event.preventDefault();
            tileList.insertBefore(item, item.nextElementSibling.nextSibling);
        } else return;
        handle.focus();
        updateTileOrder(item);
    });
});
document.addEventListener('pointermove', event => {
    if (!activeDrag || activeDrag.pointerId !== event.pointerId) return;
    if (event.clientY < 60) window.scrollBy(0, -20);
    if (event.clientY > window.innerHeight - 60) window.scrollBy(0, 20);
    const item = activeDrag.handle.parentElement;
    const target = document.elementFromPoint(event.clientX, event.clientY)?.closest('#tile-order-list > li');
    if (!target || target === item) return;
    const midpoint = target.getBoundingClientRect().top + target.offsetHeight / 2;
    tileList.insertBefore(item, event.clientY < midpoint ? target : target.nextSibling);
    updateTileOrder(item);
});
function endDrag(event) {
    if (!activeDrag || activeDrag.pointerId !== event.pointerId) return;
    activeDrag.handle.parentElement.classList.remove('tile-dragging');
    activeDrag.handle.style.cursor = 'grab';
    activeDrag = null;
}
document.addEventListener('pointerup', endDrag);
document.addEventListener('pointercancel', endDrag);
</script>
@endsection
