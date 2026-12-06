<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a CSV of users. Kept tiny and synchronous: the user table is small
 * enough that queued Filament exports would be overkill.
 */
class UserExport
{
    public const COLUMNS = [
        'id', 'full_name', 'email', 'mobile_e164', 'country_code', 'leaderboard_name',
        'status', 'whatsapp_opt_in', 'whatsapp_opt_in_at', 'email_verified_at', 'created_at',
    ];

    /**
     * @param  Builder<User>  $query
     */
    public static function download(Builder $query, string $name): StreamedResponse
    {
        $filename = $name.'-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, self::COLUMNS);

            $query->orderBy('id')->chunk(500, function ($users) use ($out): void {
                foreach ($users as $user) {
                    fputcsv($out, self::row($user));
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * @return list<string>
     */
    public static function row(User $user): array
    {
        return array_map(fn (string $column): string => self::cell($user->{$column}), self::COLUMNS);
    }

    private static function cell(mixed $value): string
    {
        $value = match (true) {
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
            is_bool($value) => $value ? '1' : '0',
            default => (string) $value,
        };

        // Guard against CSV formula injection when opened in Excel/Sheets,
        // but leave plain E.164 phone numbers (+919876543210) untouched.
        if (preg_match('/^\+\d+$/', $value)) {
            return $value;
        }

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
