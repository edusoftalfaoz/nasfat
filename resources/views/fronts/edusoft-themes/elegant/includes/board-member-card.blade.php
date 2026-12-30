@php
    $photo = $member->photo_url;
    $initials = collect(preg_split('/\s+/', trim($member->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
@endphp
<article class="board-card">
    <a class="board-card__media" href="{{ route('board-members.show', $member) }}" aria-label="View {{ $member->name }} profile">
        @if($photo)
            <img src="{{ $photo }}" alt="{{ $member->name }}" loading="lazy">
        @else
            <span class="board-card__placeholder" aria-hidden="true">{{ $initials ?: 'BM' }}</span>
        @endif
    </a>
    <div class="board-card__body">
        <p class="board-card__role">{{ $member->position }}</p>
        <h3 class="board-card__name">
            <a href="{{ route('board-members.show', $member) }}">{{ $member->name }}</a>
        </h3>
        <p class="board-card__category">{{ $member->category_label }}</p>
        <a class="board-card__link" href="{{ route('board-members.show', $member) }}">
            View profile
            @include('fronts.edusoft-themes.elegant.includes.icon', ['name' => 'arrow'])
        </a>
    </div>
</article>
