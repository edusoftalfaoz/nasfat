<?php

namespace App\Filament\Resources\ResultUploadResource\Pages;

use App\Filament\Resources\ResultUploadResource;
use App\Services\ResultService;
use App\Support\Results\ResultImportException;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class EditResultUpload extends EditRecord
{
    protected static string $resource = ResultUploadResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        // Manually entered results are edited on the manual entry screen, not by uploading a file.
        if ($this->record->entry_type === 'manual') {
            $this->redirect(ResultUploadResource::getUrl('manual-entry', [
                'result_root_id' => $this->record->result_root_id,
                'class_id' => $this->record->class_id,
                'subject_id' => $this->record->subject_id,
            ]));
        }
    }

    protected function getHeaderActions(): array
    {
        return [Actions\DeleteAction::make()];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['file_path'] = null; // replacing the file is optional; don't pre-load the old one
        unset($data['card_items']);

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (empty($data['file_path'])) {
            return $record;
        }

        try {
            $result = app(ResultService::class)->importFile(
                $data['file_path'], $record->result_root_id, $record->class_id, $record->subject_id, auth()->id()
            );
        } catch (ResultImportException $e) {
            Notification::make()->danger()->persistent()
                ->title('Upload rejected — the existing result was kept')
                ->body(nl2br(e($e->summary())))
                ->send();

            throw new Halt();
        }

        return $result['upload'];
    }
}
