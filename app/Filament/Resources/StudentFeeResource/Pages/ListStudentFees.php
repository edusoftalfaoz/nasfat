<?php

namespace App\Filament\Resources\StudentFeeResource\Pages;

use App\Filament\Resources\StudentFeeResource;
use App\Filament\Widgets\FeeStatsOverview;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStudentFees extends ListRecords
{
    protected static string $resource = StudentFeeResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New invoice')];
    }

    protected function getHeaderWidgets(): array
    {
        return [FeeStatsOverview::class];
    }
}
