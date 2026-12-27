@props(['url', 'results'])

<form id="paginated-search-form" method="get" action="{{ $url }}" class="my-0">
    @foreach(\Illuminate\Support\Arr::except(request()->query(), ['search', 'page', 'reordered']) as $queryKey => $queryValue)
        @if(is_scalar($queryValue))
            <input type="hidden" name="{{ $queryKey }}" value="{{ $queryValue }}">
        @elseif(is_array($queryValue))
            @foreach($queryValue as $nestedValue)
                @if(is_scalar($nestedValue))<input type="hidden" name="{{ $queryKey }}[]" value="{{ $nestedValue }}">@endif
            @endforeach
        @endif
    @endforeach
    <label for="paginated-search" class="sr-only">{{ __('Search') }}</label>
    <input id="paginated-search" type="search" name="search" value="{{ is_string(request()->query('search')) ? request()->query('search') : '' }}" style="border: 1px solid #6b7280 !important; border-radius: 4px;">
    <button type="submit" class="btn btn-sm btn-primary">{{ __('Search') }}</button>
    @if(is_string(request()->query('search')) && request()->query('search') !== '')
        <button type="submit" class="btn btn-sm btn-secondary" onclick="this.form.elements.search.value = ''">{{ __('Clear search') }}</button>
    @endif
</form>
<script>
(() => {
    const searchForm = document.getElementById('paginated-search-form');
    let editsPending = false;

    function markEdits(event) {
        const saveButton = document.getElementById('saveButton');
        if (saveButton && event.target.form === saveButton.form) editsPending = true;
    }

    document.addEventListener('input', markEdits);
    document.addEventListener('change', markEdits);
    searchForm.addEventListener('submit', event => {
        if (!editsPending) {
            localStorage.removeItem('redirectUrl');
            return;
        }
        event.preventDefault();
        const url = new URL(searchForm.action);
        url.search = new URLSearchParams(new FormData(searchForm)).toString();
        autoSavePage(url.toString());
    });
})();
</script>
@if(is_string(request()->query('search')) && trim(request()->query('search')) !== '' && $results->total() === 0)
    <p>{{ __('No matching results found.') }}</p>
@endif
