<?php

namespace Database\Seeders;

use App\Models\BoardMember;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class BoardMemberSeeder extends Seeder
{
    public function run(): void
    {
        $members = [
            [
                'name' => 'Hajia Mariam Garba',
                'position' => 'Chairperson',
                'category' => 'board',
                'photo' => 'images/board-members/hajia-mariam-garba-chairperson.jpeg',
                'is_featured' => true,
                'sort_order' => 1,
            ],
            [
                'name' => 'Engr Abdulrasheed Oyegiola',
                'position' => 'Vice Chairman',
                'category' => 'board',
                'photo' => 'images/board-members/engr-abdulrasheed-oyegiola-vice-chairman.png',
                'is_featured' => true,
                'sort_order' => 2,
            ],
            [
                'name' => 'Hajia Yusuf Ganiyat Bisola',
                'position' => 'Secretary',
                'category' => 'board',
                'photo' => 'images/board-members/hajia-yusuf-ganiyat-bisola-secretary.png',
                'is_featured' => true,
                'sort_order' => 3,
            ],
            [
                'name' => 'Dr Kayode Jimog',
                'position' => 'Member',
                'category' => 'board',
                'photo' => 'images/board-members/dr-kayode-jimoh-member.jpeg',
                'is_featured' => false,
                'sort_order' => 4,
            ],
            [
                'name' => 'Hajia Abdulganiy Ramat',
                'position' => 'Member',
                'category' => 'board',
                'photo' => 'images/board-members/hajia-abdulganiy-ramat-member.jpeg',
                'is_featured' => false,
                'sort_order' => 5,
            ],
            [
                'name' => 'Hajia Raji Risikat',
                'position' => 'Member',
                'category' => 'board',
                'photo' => 'images/board-members/hajia-raji-risikat-member.jpeg',
                'is_featured' => false,
                'sort_order' => 6,
            ],
            [
                'name' => 'Hajia Salamat Oba',
                'position' => 'Member',
                'category' => 'board',
                'photo' => 'images/board-members/hajia-salamat-oba-member.jpeg',
                'is_featured' => false,
                'sort_order' => 7,
            ],
            [
                'name' => 'Hajia Silifat Dupe',
                'position' => 'Member',
                'category' => 'board',
                'photo' => 'images/board-members/hajia-silifat-dupe-member.jpeg',
                'is_featured' => false,
                'sort_order' => 8,
            ],
            [
                'name' => 'Imam Saka Said',
                'position' => 'Member',
                'category' => 'board',
                'photo' => 'images/board-members/imam-saka-said-member.jpeg',
                'is_featured' => false,
                'sort_order' => 9,
            ],
        ];

        foreach ($members as $data) {
            $member = BoardMember::query()->where('name', $data['name'])->first();

            $payload = [
                ...$data,
                'slug' => $member?->slug ?: Str::slug($data['name']),
                'is_active' => true,
            ];

            BoardMember::query()->updateOrCreate(
                ['name' => $data['name']],
                $payload
            );
        }
    }
}
