<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\UserStatus;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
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
            UsersTable::permanentDeleteAction(),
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

        $record->fill($data);
        $record->leaderboard_name = $leaderboardName;
        $record->admin_note = filled($data['admin_note'] ?? null) ? trim($data['admin_note']) : null;
        $record->note_reason = filled($data['note_reason'] ?? null) ? $data['note_reason'] : null;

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
