<x-filament-panels::page>
    <form wire:submit="loadStudents" class="space-y-4">
        {{ $this->form }}
        <x-filament::button type="submit" icon="heroicon-m-users">Load students</x-filament::button>
    </form>

    @if ($loaded && count($students))
        <form wire:submit="save" class="space-y-4">
            <x-filament::section>
                <x-slot name="heading">Enter scores for {{ count($students) }} students</x-slot>
                <x-slot name="description">Leave a box empty for a student who was absent (counts as 0). A score can't exceed the maximum shown in the heading.</x-slot>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left border-b border-gray-200 dark:border-white/10">
                                <th class="py-2 pr-3">#</th>
                                <th class="py-2 pr-3">Student</th>
                                <th class="py-2 pr-3">Reg. No.</th>
                                @foreach ($columns as $col)
                                    <th class="py-2 pr-3 whitespace-nowrap">{{ $col['label'] }}
                                        <span class="text-gray-500 font-normal">/ {{ \App\Support\Results\ResultCalculator::fmt($col['max']) }}</span>
                                    </th>
                                @endforeach
                                <th class="py-2 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($students as $n => $student)
                                <tr class="border-b border-gray-100 dark:border-white/5"
                                    x-data="{ get total() { return Object.values($wire.scores[{{ $student['id'] }}] ?? {}).reduce((a, v) => a + (parseFloat(v) || 0), 0) } }">
                                    <td class="py-1 pr-3 text-gray-500">{{ $n + 1 }}</td>
                                    <td class="py-1 pr-3 font-medium">{{ $student['name'] }}</td>
                                    <td class="py-1 pr-3 text-gray-500">{{ $student['reg'] }}</td>
                                    @foreach ($columns as $i => $col)
                                        <td class="py-1 pr-3">
                                            <input type="number" step="0.01" min="0" max="{{ $col['max'] }}"
                                                wire:model="scores.{{ $student['id'] }}.{{ $i }}"
                                                class="w-20 rounded-lg border-gray-300 text-sm dark:bg-white/5 dark:border-white/10"
                                                aria-label="{{ $student['name'] }} {{ $col['label'] }}">
                                        </td>
                                    @endforeach
                                    <td class="py-1 text-right font-semibold" x-text="Math.round(total * 100) / 100"></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>

            <x-filament::button type="submit" color="success" icon="heroicon-m-check">Save results</x-filament::button>
        </form>
    @endif
</x-filament-panels::page>
