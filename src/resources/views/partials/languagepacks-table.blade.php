@php
use App\Enums\ImportStatus;
use App\Enums\LangInfoEnum;
@endphp

@if(count($languagepacks) > 0)
<div class="overflow-x-auto mt-5">
    <table class="table table-compact w-full">
        <thead>
        <tr>
            <th>{{ __('Edit') }}</th>
            <th>{{ __('Users') }}</th>
            <th style="width: 1%; white-space: normal;">{{ __('Project number') }}</th>
            <th>{{ __('Name') }}</th>
            <th>{{ __('Ethnologue code') }}</th>
            @if($showOwnerColumn ?? false)
                <th>{{ __('Owner') }}</th>
                <th>{{ __('Collaborator') }}</th>
            @endif
            <th>{{ __('Date Created') }}</th>
        </tr>
        </thead>
        <tbody>
        @foreach($languagepacks as $languagepack)
        <tr>
            <td>
                <a href="/languagepack/edit/{{ $languagepack->id }}">
                    <i class="fa-regular fa-pen-to-square"></i>
                </a>
                @unless($showOwnerColumn ?? false)
                    <a href="{{ route('languagepack.duplicate', $languagepack) }}" class="ml-2" title="{{ __('Duplicate language pack') }}" aria-label="{{ __('Duplicate :name', ['name' => $languagepack->name]) }}">
                        <i class="fa-regular fa-clone" aria-hidden="true"></i>
                    </a>
                @endunless
            </td>
            <td>
                @php
                    $isAdminUser = Auth::user()->isAdmin() || strtolower(Auth::user()->email ?? '') === strtolower(env('ADMIN_EMAIL', ''));
                @endphp
                @if($languagepack->user_id == Auth::id() || $isAdminUser)
                    <a href="/languagepack/users/{{ $languagepack->id }}">
                        <i class="fa-solid fa-people-group"></i>
                    </a>
                @else
                    <a href="#" onClick="confirmRemoveCollaboration({{ json_encode($languagepack->id) }});">
                        <i class="fa-solid fa-user-minus"></i>
                    </a>
                @endif
            </td>
            <td>{{ $languagepack->id }}</td>
            <td>
                <a href="/languagepack/edit/{{ $languagepack->id }}">
                    {{ $languagepack->name }}
                    @if($languagepack->appId)
                        ({{ $languagepack->appId }})
                    @endif
                </a>
                @if($languagepack->import_status === ImportStatus::IMPORTING->value)
                    <span class="text-blue-700 ml-4">{{ __('Import in progress') }}</span>
                @endif
                @if($languagepack->import_status === ImportStatus::FAILED->value)
                    <span class="text-red-500 ml-4">{{ __('Import failed') }}</span>
                @endif
            </td>
            <td>{{ $languagepack->langInfo->firstWhere('name', LangInfoEnum::ETHNOLOGUE_CODE->value)->value ?? '' }}</td>
            @if($showOwnerColumn ?? false)
                <td>{{ $languagepack->owner->name ?? '' }} ({{ $languagepack->owner->email ?? '' }})</td>
                <td>{{ $languagepack->collaborators->first()?->user?->name ?? '' }}</td>
            @endif
            <td>{{ $languagepack->created_at->format("d/m/Y") }}</td>
        </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endif
