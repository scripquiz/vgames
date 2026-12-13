<?php

namespace App\Filament\Pages;

use App\Jobs\SendAdminEmailToRecipient;
use App\Mail\AdminBroadcastMail;
use App\Models\SentEmail;
use App\Models\SentEmailRecipient;
use App\Models\User;
use App\Support\Countries;
use App\Support\EmailAudience;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Throwable;
use UnitEnum;

/** Super-admin tool: write a service email and send it, queued, to a chosen group of players. */
class EmailUsers extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaperAirplane;

    protected static string|UnitEnum|null $navigationGroup = 'Community';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Email users';

    protected string $view = 'filament.pages.email-users';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    public function mount(): void
    {
        $this->form->fill(['audience' => EmailAudience::INDIVIDUAL]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(2)
            ->components([
                Select::make('audience')
                    ->label('Who gets it?')
                    ->options(EmailAudience::OPTIONS)
                    ->required()
                    ->live()
                    ->columnSpanFull(),
                Select::make('user_id')
                    ->label('Player')
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => $this->searchUsers($search))
                    ->getOptionLabelUsing(fn ($value): ?string => $this->userLabel(User::find($value)))
                    ->visible(fn ($get): bool => $get('audience') === EmailAudience::INDIVIDUAL)
                    ->required(fn ($get): bool => $get('audience') === EmailAudience::INDIVIDUAL)
                    ->live()
                    ->columnSpanFull(),
                Select::make('user_ids')
                    ->label('Players')
                    ->multiple()
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => $this->searchUsers($search))
                    ->getOptionLabelsUsing(fn (array $values): array => User::whereIn('id', $values)->get()
                        ->mapWithKeys(fn (User $user): array => [$user->id => $this->userLabel($user)])->all())
                    ->visible(fn ($get): bool => $get('audience') === EmailAudience::SPECIFIC)
                    ->required(fn ($get): bool => $get('audience') === EmailAudience::SPECIFIC)
                    ->live()
                    ->columnSpanFull(),
                Select::make('country_code')
                    ->label('Country')
                    ->options(fn (): array => Countries::options())
                    ->searchable()
                    ->visible(fn ($get): bool => $get('audience') === EmailAudience::COUNTRY)
                    ->required(fn ($get): bool => $get('audience') === EmailAudience::COUNTRY)
                    ->live()
                    ->columnSpanFull(),
                TextInput::make('subject')
                    ->required()
                    ->maxLength(150)
                    ->live(debounce: 400)
                    ->columnSpanFull(),
                Textarea::make('body')
                    ->label('Message')
                    ->required()
                    ->rows(8)
                    ->maxLength(5000)
                    ->helperText('Plain text. Use {name} for the player\'s first name.')
                    ->live(debounce: 400)
                    ->columnSpanFull(),
                TextInput::make('button_label')
                    ->label('Button label (optional)')
                    ->maxLength(60)
                    ->requiredWith('button_url')
                    ->live(debounce: 400),
                TextInput::make('button_url')
                    ->label('Button link (optional)')
                    ->url()
                    ->maxLength(2048)
                    ->requiredWith('button_label')
                    ->live(debounce: 400),
            ]);
    }

    /** @return array<int, string> */
    protected function searchUsers(string $search): array
    {
        return User::query()
            ->where(fn ($query) => $query->where('full_name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
            ->limit(30)
            ->get()
            ->mapWithKeys(fn (User $user): array => [$user->id => $this->userLabel($user)])
            ->all();
    }

    protected function userLabel(?User $user): ?string
    {
        return $user ? "{$user->full_name} ({$user->email})" : null;
    }

    /** @return list<int|string> */
    protected function selectedUserIds(): array
    {
        $audience = $this->data['audience'] ?? EmailAudience::INDIVIDUAL;

        return match ($audience) {
            EmailAudience::INDIVIDUAL => array_filter([$this->data['user_id'] ?? null]),
            EmailAudience::SPECIFIC => array_values($this->data['user_ids'] ?? []),
            default => [],
        };
    }

    public function recipientCount(): int
    {
        return $this->deliverableQuery()->count();
    }

    public function skippedCount(): int
    {
        return EmailAudience::skippedCount($this->data['audience'] ?? EmailAudience::INDIVIDUAL, $this->selectedUserIds(), $this->data['country_code'] ?? null);
    }

    protected function deliverableQuery(): Builder
    {
        return EmailAudience::deliverable($this->data['audience'] ?? EmailAudience::INDIVIDUAL, $this->selectedUserIds(), $this->data['country_code'] ?? null);
    }

    protected function audienceLabel(): string
    {
        $audience = $this->data['audience'] ?? EmailAudience::INDIVIDUAL;
        $label = EmailAudience::OPTIONS[$audience] ?? $audience;

        return $audience === EmailAudience::COUNTRY
            ? $label.': '.(Countries::options()[$this->data['country_code'] ?? ''] ?? '')
            : $label;
    }

    /** First-name sample used by the live preview. */
    public function previewFirstName(): string
    {
        return AdminBroadcastMail::firstNameOf(auth()->user());
    }

    /** @return Collection<int, SentEmail> */
    public function history(): Collection
    {
        return SentEmail::with('creator')->withCount([
            'recipients as sent_total' => fn ($query) => $query->whereNotNull('sent_at'),
            'recipients as failed_total' => fn ($query) => $query->whereNotNull('failed_at'),
        ])->latest()->limit(15)->get();
    }

    public function sendTest(): void
    {
        $data = $this->form->getState();
        $me = auth()->user();

        $mail = new AdminBroadcastMail($data['subject'], $data['body'], $data['button_label'] ?? null, $data['button_url'] ?? null, AdminBroadcastMail::firstNameOf($me));

        try {
            Mail::to($me->email)->send($mail);
            Notification::make()->title("Test email sent to {$me->email}")->success()->send();
        } catch (Throwable $exception) {
            Notification::make()->title('Test email failed')->body($exception->getMessage())->danger()->send();
        }
    }

    public function send(): void
    {
        $data = $this->form->getState();
        $users = $this->deliverableQuery()->get(['id']);

        if ($users->isEmpty()) {
            Notification::make()->title('No one to send to')->body('None of the matching players has a verified email address.')->warning()->send();

            return;
        }

        $email = SentEmail::create([
            'subject' => $data['subject'],
            'body' => $data['body'],
            'button_label' => $data['button_label'] ?? null,
            'button_url' => $data['button_url'] ?? null,
            'audience' => $data['audience'],
            'audience_label' => $this->audienceLabel(),
            'recipient_count' => $users->count(),
            'created_by' => auth()->id(),
        ]);

        foreach ($users as $user) {
            $recipient = SentEmailRecipient::create(['sent_email_id' => $email->id, 'user_id' => $user->id]);
            SendAdminEmailToRecipient::dispatch($recipient);
        }

        Notification::make()->title("Queued for {$users->count()} ".str('player')->plural($users->count()))->success()->send();

        $this->form->fill(['audience' => EmailAudience::INDIVIDUAL]);
    }
}
