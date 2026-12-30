<?php

namespace App\Http\Controllers;

use App\Models\BoardMember;
use App\Models\HomepageSetting;
use Illuminate\Support\Facades\Schema;

class BoardMemberController extends Controller
{
    public function index()
    {
        $ready = Schema::hasTable('board_members');

        $members = $ready
            ? BoardMember::query()->active()->ordered()->get()
            : collect();

        $featured = $members->where('is_featured', true)->values();
        $others = $members->where('is_featured', false)->values();

        // If no one is marked featured, show everyone in the main grid.
        if ($featured->isEmpty()) {
            $featured = $members;
            $others = collect();
        }

        return view('fronts.edusoft-themes.elegant.board-members-index', [
            'schoolDetails' => getSchoolDetails(),
            'page' => Schema::hasTable('homepage_settings') ? HomepageSetting::current() : new HomepageSetting(),
            'featured' => $featured,
            'members' => $others,
            'allMembers' => $members,
        ]);
    }

    public function show(BoardMember $boardMember)
    {
        abort_unless($boardMember->is_active, 404);

        $others = Schema::hasTable('board_members')
            ? BoardMember::query()->active()->whereKeyNot($boardMember->id)->ordered()->limit(4)->get()
            : collect();

        return view('fronts.edusoft-themes.elegant.board-member-show', [
            'schoolDetails' => getSchoolDetails(),
            'page' => Schema::hasTable('homepage_settings') ? HomepageSetting::current() : new HomepageSetting(),
            'member' => $boardMember,
            'others' => $others,
        ]);
    }
}
