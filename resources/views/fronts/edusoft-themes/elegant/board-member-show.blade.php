@extends('fronts.edusoft-themes.layouts.app')

@section('title', $member->name . ' | Board & Membership | ' . $schoolDetails['school_name'])

@section('content')
    @include('fronts.edusoft-themes.elegant.includes.header')

    @php
        $photo = $member->photo_url;
        $initials = collect(preg_split('/\s+/', trim($member->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
        $paragraphs = preg_split('/\R{2,}/u', trim((string) $member->bio)) ?: [];
    @endphp

    <main id="main">
        <section class="page-head board-profile-head">
            <div class="wrap">
                <a class="link-back link-back--light" href="{{ route('board-members.index') }}">All board & membership</a>
                <div class="board-profile-hero">
                    <div class="board-profile-hero__media">
                        @if($photo)
                            <img src="{{ $photo }}" alt="{{ $member->name }}" class="board-profile-hero__photo">
                        @else
                            <div class="board-profile-hero__placeholder" aria-hidden="true">{{ $initials ?: 'BM' }}</div>
                        @endif
                    </div>
                    <div class="board-profile-hero__content">
                        <p class="eyebrow eyebrow--light">{{ $member->category_label }}</p>
                        <h1 class="h1 board-profile-hero__name">{{ $member->name }}</h1>
                        <p class="board-profile-hero__title">{{ $member->position }}</p>

                        <div class="board-profile-meta">
                            @if(filled($member->email))
                                <a class="board-profile-meta__item" href="mailto:{{ $member->email }}">
                                    @include('fronts.edusoft-themes.elegant.includes.icon', ['name' => 'mail'])
                                    <span>{{ $member->email }}</span>
                                </a>
                            @endif
                            @if(filled($member->phone))
                                <a class="board-profile-meta__item" href="tel:{{ preg_replace('/[^\d+]/', '', $member->phone) }}">
                                    @include('fronts.edusoft-themes.elegant.includes.icon', ['name' => 'phone'])
                                    <span>{{ $member->phone }}</span>
                                </a>
                            @endif
                            @if(filled($member->linkedin_url))
                                <a class="board-profile-meta__item" href="{{ $member->linkedin_url }}" target="_blank" rel="noopener noreferrer">
                                    @include('fronts.edusoft-themes.elegant.includes.icon', ['name' => 'arrow'])
                                    <span>LinkedIn profile</span>
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="section">
            <div class="wrap wrap--narrow">
                <div class="board-profile-body">
                    <p class="eyebrow">Profile</p>
                    <h2 class="h2">About {{ \Illuminate\Support\Str::of($member->name)->before(' ') }}</h2>
                    @if(count(array_filter($paragraphs, fn ($p) => filled($p))))
                        <div class="article__body board-profile-bio">
                            @foreach($paragraphs as $para)
                                @if(filled($para))<p>{!! nl2br(e($para)) !!}</p>@endif
                            @endforeach
                        </div>
                    @else
                        <p class="board-profile-bio board-profile-bio--empty">
                            {{ $member->name }} serves as {{ $member->position }} at {{ $schoolDetails['school_name'] }}.
                        </p>
                    @endif
                </div>
            </div>
        </section>

        @if($others->count())
            <section class="section news">
                <div class="wrap">
                    <div class="section__head section__head--row">
                        <div>
                            <p class="eyebrow">Leadership team</p>
                            <h2 class="h2">Other members</h2>
                        </div>
                        <a class="link-arrow" href="{{ route('board-members.index') }}">View all @include('fronts.edusoft-themes.elegant.includes.icon', ['name' => 'arrow'])</a>
                    </div>
                    <div class="board-grid">
                        @foreach($others as $other)
                            @include('fronts.edusoft-themes.elegant.includes.board-member-card', ['member' => $other])
                        @endforeach
                    </div>
                </div>
            </section>
        @endif
    </main>

    @include('fronts.edusoft-themes.elegant.includes.footer')
@endsection
