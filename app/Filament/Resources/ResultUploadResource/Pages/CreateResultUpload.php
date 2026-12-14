<?php

namespace App\Filament\Resources\ResultUploadResource\Pages;

use App\Filament\Actions\ResultTemplateDownload;
use App\Filament\Resources\ResultUploadResource;
use App\Services\ResultService;
use App\Support\Results\ResultImportException;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

class CreateResultUpload extends CreateRecord
{
    protected static string $resource = ResultUploadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('download_template')
                ->label('Download template')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->visible(fn () => ResultTemplateDownload::allowed())
                ->modalSubmitActionLabel('Download')
                ->form(ResultTemplateDownload::form())
                ->action(fn (array $data) => ResultTemplateDownload::handle($data)),
        ];
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Upload Result')->icon('heroicon-s-arrow-up-on-square');
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            $result = app(ResultService::class)->importFile(
                $data['file_path'], (int) $data['result_root_id'], (int) $data['class_id'], (int) $data['subject_id'], auth()->id()
            );
        } catch (ResultImportException $e) {
            Notification::make()->danger()->persistent()
                ->title('Upload rejected — nothing was saved')
                ->body(nl2br(e($e->summary())))
                ->send();

            throw new Halt();
        }

        $body = "{$result['students']} student(s) graded.";
        if ($result['replaced']) {
            $body .= ' The previous result for this class and subject was replaced.';
        }
        if ($result['missing']) {
            $body .= ' Not in the file (no result): ' . implode(', ', array_slice($result['missing'], 0, 8)) . (count($result['missing']) > 8 ? '…' : '') . '.';
        }
        if ($result['ignored_columns']) {
            $body .= ' Ignored columns: ' . implode(', ', $result['ignored_columns']) . '.';
        }

        Notification::make()->success()->title('Result uploaded')->body($body)->persistent()->send();

        return $result['upload'];
    }

    protected function getCreatedNotification(): ?Notification
    {
        return null; // handled above with richer detail
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    public function getTitle(): string|Htmlable
    {
        return 'Upload Result';
    }

    public function getBreadcrumb(): string
    {
        return 'upload';
    }
}
