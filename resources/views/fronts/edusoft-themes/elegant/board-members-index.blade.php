@extends('fronts.edusoft-themes.layouts.app')

@section('title', 'Board & Membership | ' . $schoolDetails['school_name'])

@section('content')
    @include('fronts.edusoft-themes.elegant.includes.header')

    <main id="main">
        <section class="page-head">
            <div class="wrap">
                <p class="eyebrow eyebrow--light">Leadership & Governance</p>
                <h1 class="h1">Board & Membership</h1>
                <p class="lead">Meet the people providing stewardship, guidance, and vision for {{ $schoolDetails['school_name'] }}.</p>
            </div>
        </section>

        <section class="section">
            <div class="wrap">
                @if($allMembers->count())
                    @if($featured->count() && $members->count())
                        <div class="section__head">
                            <p class="eyebrow">Leadership</p>
                            <h2 class="h2">Our Board</h2>
                            <p class="section__intro">The dedicated leaders overseeing the direction and values of our school community.</p>
                        </div>
                        <div class="board-grid">
                            @foreach($featured as $member)
                                @include('fronts.edusoft-themes.elegant.includes.board-member-card', ['member' => $member])
                            @endforeach
                        </div>

                        <div class="section__head board-section-gap">
                            <p class="eyebrow">Members</p>
                            <h2 class="h2">Board Members</h2>
                        </div>
                        <div class="board-grid">
                            @foreach($members as $member)
                                @include('fronts.edusoft-themes.elegant.includes.board-member-card', ['member' => $member])
                            @endforeach
                        </div>
                    @else
                        <div class="section__head section__head--row">
                            <div>
                                <p class="eyebrow">Our People</p>
                                <h2 class="h2">The team behind our mission</h2>
                                <p class="section__intro">A committed group of leaders and members serving our school community.</p>
                            </div>
                            <p class="board-count">{{ $allMembers->count() }} {{ \Illuminate\Support\Str::plural('member', $allMembers->count()) }}</p>
                        </div>

                        <div class="board-grid">
                            @foreach($featured as $member)
                                @include('fronts.edusoft-themes.elegant.includes.board-member-card', ['member' => $member])
                            @endforeach
                        </div>
                    @endif
                @else
                    <div class="empty">
                        <h2 class="h3">Board profiles coming soon</h2>
                        <p>Our leadership and membership profiles will appear here once they are published.</p>
                        <a class="btn btn--blue" href="{{ url('/') }}">Back to home</a>
                    </div>
                @endif
            </div>
        </section>
    </main>

    @include('fronts.edusoft-themes.elegant.includes.footer')
@endsection
