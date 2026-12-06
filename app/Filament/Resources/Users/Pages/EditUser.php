<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\UserStatus;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    /**
     * status / leaderboard_name / approval fields are deliberately not mass-assignable
     * on the model, so write them explicitly here.
     *
     * @param  User  $record
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $status = UserStatus::from($data['status'] ?? $record->status->value);
        $leaderboardName = filled($data['leaderboard_name'] ?? null) ? trim($data['leaderboard_name']) : null;

        if ($status === UserStatus::Approved && $leaderboardName === null) {
            throw ValidationException::withMessages([
                'data.leaderboard_name' => 'Approved players need a leaderboard name.',
            ]);
        }

        if ($data['whatsapp_opt_in'] ?? false) {
            $data['whatsapp_opt_in_at'] = $record->whatsapp_opt_in ? $record->whatsapp_opt_in_at : now();
        } else {
            $data['whatsapp_opt_in_at'] = null;
        }

        $record->fill($data);
        $record->leaderboard_name = $leaderboardName;

        if ($record->status !== $status) {
            $record->status = $status;

            if ($status === UserStatus::Approved) {
                $record->approved_by = auth()->id();
                $record->approved_at = now();
            }
        }

        $record->save();

        return $record;
    }
}
