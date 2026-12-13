<?php

namespace App\Filament\Pages;

use App\Services\ReoonEmailVerifier;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use RuntimeException;
use UnitEnum;

/** Super-admin tool: check whether an email address is deliverable through Reoon, and see the remaining credits. */
class EmailChecker extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelopeOpen;

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 4;

    protected static ?string $title = 'Email checker';

    protected string $view = 'filament.pages.email-checker';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** @var array<string, mixed>|null */
    public ?array $result = null;

    /** @var array<string, mixed>|null */
    public ?array $balance = null;

    public ?string $errorMessage = null;

    public ?string $balanceError = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    public function mount(): void
    {
        $this->form->fill(['mode' => ReoonEmailVerifier::MODE_POWER]);

        if (app(ReoonEmailVerifier::class)->isConfigured()) {
            $this->refreshBalance();
        }
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                TextInput::make('email')
                    ->label('Email address')
                    ->email()
                    ->required()
                    ->maxLength(254),
                Select::make('mode')
                    ->label('Mode')
                    ->options([
                        ReoonEmailVerifier::MODE_QUICK => 'Quick (under a second, checks the domain only)',
                        ReoonEmailVerifier::MODE_POWER => 'Power (checks the inbox itself, can take up to a minute)',
                    ])
                    ->required()
                    ->native(false),
            ]);
    }

    /**
     * Plain-language meaning of a Reoon status, shown above the detail list.
     */
    public static function statusDescription(string $status): string
    {
        return match ($status) {
            'safe' => 'This email address exists, is active and can safely receive emails. Low bounce risk.',
            'valid' => 'This email address is valid and can receive emails.',
            'invalid' => 'This email address is not valid or does not exist. Sending to it will bounce.',
            'disabled' => 'This mailbox has been disabled or suspended and will not accept emails.',
            'disposable' => 'This is a temporary, throw-away address. Avoid sending to it.',
            'inbox_full' => 'The mailbox is full right now. Emails may bounce until space is freed.',
            'catch_all' => 'The domain accepts mail for any address, so this one cannot be confirmed to exist.',
            'role_account' => 'This is a shared role address (info@, admin@...) rather than a person.',
            'spamtrap' => 'This address is a known spam trap. Do not send to it.',
            default => 'Reoon could not determine the status of this address.',
        };
    }

    public function isConfigured(): bool
    {
        return app(ReoonEmailVerifier::class)->isConfigured();
    }

    public function check(): void
    {
        $data = $this->form->getState();

        $this->result = null;
        $this->errorMessage = null;

        try {
            $this->result = app(ReoonEmailVerifier::class)->verify(trim($data['email']), $data['mode']);
        } catch (RuntimeException $exception) {
            $this->errorMessage = $exception->getMessage();
        }

        $this->refreshBalance();
    }

    public function refreshBalance(): void
    {
        $this->balance = null;
        $this->balanceError = null;

        try {
            $this->balance = app(ReoonEmailVerifier::class)->balance();
        } catch (RuntimeException $exception) {
            $this->balanceError = $exception->getMessage();
        }
    }
}
