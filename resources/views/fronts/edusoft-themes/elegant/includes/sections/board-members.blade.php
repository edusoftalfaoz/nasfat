@if(isset($boardMembers) && $boardMembers->count())
<section class="section board-home" id="board">
    <div class="wrap">
        <div class="section__head section__head--row">
            <div>
                <p class="eyebrow">Leadership & Governance</p>
                <h2 class="h2">Meet our board</h2>
                <p class="section__intro">Dedicated leaders providing vision, stewardship, and support for our school community.</p>
            </div>
            <a class="link-arrow" href="{{ route('board-members.index') }}">View all members @include('fronts.edusoft-themes.elegant.includes.icon', ['name' => 'arrow'])</a>
        </div>

        <div class="board-grid">
            @foreach($boardMembers->take(4) as $member)
                @include('fronts.edusoft-themes.elegant.includes.board-member-card', ['member' => $member])
            @endforeach
        </div>
    </div>
</section>
@endif
