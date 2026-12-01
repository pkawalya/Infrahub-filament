<?php

namespace App\Filament\App\Pages;

use App\Jobs\CreateCompanyBackupJob;
use App\Jobs\RestoreCompanyBackupJob;
use App\Models\CompanyBackup;
use App\Services\CompanyBackup\CompanyRestoreService;
use App\Services\CompanyBackup\RestoreException;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Company → Backup & Restore.
 *
 * Company admins can snapshot everything their company owns (records +
 * files), download the archive to keep their own copy, upload a copy back,
 * and roll the company back to any snapshot.
 */
class CompanyBackups extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.app.pages.company-backups';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-archive-box-arrow-down';

    protected static ?string $navigationLabel = 'Backup & Restore';

    protected static string|\UnitEnum|null $navigationGroup = 'Company';

    protected static ?int $navigationSort = 98;

    protected static ?string $title = 'Backup & Restore';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user && $user->company_id && ($user->isCompanyAdmin() || $user->isSuperAdmin());
    }

    protected function companyId(): int
    {
        return (int) auth()->user()->company_id;
    }

    protected function hasRunningJob(): bool
    {
        return CompanyBackup::where('company_id', $this->companyId())
            ->whereIn('status', [CompanyBackup::STATUS_PENDING, CompanyBackup::STATUS_RUNNING, CompanyBackup::STATUS_RESTORING])
            ->where('updated_at', '>', now()->subHours(3))
            ->exists();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backupNow')
                ->label('Back up now')
                ->icon('heroicon-o-arrow-down-tray')
                ->requiresConfirmation()
                ->modalDescription('Creates a snapshot of all your company records and files. You will get a notification when it is ready to download.')
                ->disabled(fn () => $this->hasRunningJob())
                ->action(function () {
                    $backup = CompanyBackup::create([
                        'company_id' => $this->companyId(),
                        'type' => CompanyBackup::TYPE_MANUAL,
                        'status' => CompanyBackup::STATUS_PENDING,
                        'created_by' => auth()->id(),
                    ]);

                    CreateCompanyBackupJob::dispatch($backup->id);

                    Notification::make()->success()->title('Backup started')->body('This can take a few minutes for large companies.')->send();
                }),

            Action::make('upload')
                ->label('Upload a backup')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->modalDescription('Upload a backup file you previously downloaded from InfraHub. It is checked before it appears in the list; restoring is a separate step.')
                ->schema([
                    FileUpload::make('archive')
                        ->label('Backup file (.zip)')
                        ->disk(config('company_backups.disk'))
                        ->directory(fn () => config('company_backups.upload_dir').'/'.$this->companyId())
                        ->visibility('private')
                        ->acceptedFileTypes(['application/zip', 'application/x-zip-compressed'])
                        ->maxSize((int) config('company_backups.max_upload_mb') * 1024)
                        ->required(),
                ])
                ->action(fn (array $data) => $this->registerUpload($data['archive'])),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(CompanyBackup::query()->where('company_id', $this->companyId())->with('creator'))
            ->defaultSort('created_at', 'desc')
            ->poll(fn () => $this->hasRunningJob() ? '5s' : null)
            ->columns([
                TextColumn::make('created_at')->label('Created')->dateTime('d M Y, H:i')->sortable(),
                TextColumn::make('type')->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        CompanyBackup::TYPE_SCHEDULED => 'Automatic',
                        CompanyBackup::TYPE_PRE_RESTORE => 'Before restore',
                        CompanyBackup::TYPE_UPLOADED => 'Uploaded',
                        default => 'Manual',
                    })
                    ->color(fn (string $state) => $state === CompanyBackup::TYPE_PRE_RESTORE ? 'warning' : 'gray'),
                TextColumn::make('status')->badge()
                    ->color(fn (string $state) => match ($state) {
                        CompanyBackup::STATUS_COMPLETED, CompanyBackup::STATUS_RESTORED => 'success',
                        CompanyBackup::STATUS_FAILED => 'danger',
                        default => 'info',
                    })
                    ->formatStateUsing(fn (string $state) => Str::headline($state))
                    ->description(fn (CompanyBackup $r) => $r->error ? Str::limit($r->error, 80) : null),
                TextColumn::make('rows_count')->label('Records')->numeric(),
                TextColumn::make('files_count')->label('Files')->numeric(),
                TextColumn::make('size_bytes')->label('Size')->formatStateUsing(fn ($state) => Number::fileSize((int) $state)),
                TextColumn::make('creator.name')->label('By')->placeholder('System'),
                TextColumn::make('restored_at')->label('Last restored')->dateTime('d M Y, H:i')->placeholder('—'),
            ])
            ->recordActions([
                Action::make('download')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn (CompanyBackup $r) => $r->isUsable())
                    ->url(fn (CompanyBackup $r) => route('company-backups.download', $r->id)),

                Action::make('restore')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('danger')
                    ->visible(fn (CompanyBackup $r) => $r->isUsable())
                    ->disabled(fn () => $this->hasRunningJob())
                    ->modalHeading('Restore this backup?')
                    ->modalDescription(fn (CompanyBackup $r) => new \Illuminate\Support\HtmlString(
                        'All of your company\'s current records will be replaced with the snapshot from <strong>'.e($r->created_at->format('d M Y, H:i')).'</strong>. '
                        .'Anything created or changed after that time will be lost (a safety backup is taken first, so you can undo this). '
                        .'Everyone in your company is locked out until the restore finishes.<br><br>'
                        .'<em>Not affected:</em> user logins and passwords, your plan and enabled modules, billing, pending invitations and share links.'
                    ))
                    ->schema([
                        TextInput::make('confirm_name')
                            ->label('Type your company name to confirm')
                            ->required()
                            ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                                if (trim((string) $value) !== auth()->user()->company?->name) {
                                    $fail('The company name does not match.');
                                }
                            }),
                        TextInput::make('password')
                            ->label('Your password')
                            ->password()
                            ->required()
                            ->currentPassword(),
                    ])
                    ->action(function (CompanyBackup $record) {
                        RestoreCompanyBackupJob::dispatch($record->id, auth()->id());

                        Notification::make()->warning()->title('Restore started')
                            ->body('Your workspace will be unavailable for a few minutes. You will be notified when it is done.')
                            ->send();
                    }),

                Action::make('delete')
                    ->icon('heroicon-o-trash')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->visible(fn (CompanyBackup $r) => in_array($r->type, [CompanyBackup::TYPE_MANUAL, CompanyBackup::TYPE_UPLOADED], true)
                        && ! in_array($r->status, [CompanyBackup::STATUS_PENDING, CompanyBackup::STATUS_RUNNING, CompanyBackup::STATUS_RESTORING], true))
                    ->action(function (CompanyBackup $record) {
                        $record->deleteArchive();
                        $record->delete();
                    }),
            ])
            ->emptyStateHeading('No backups yet')
            ->emptyStateDescription('Automatic backups run every night. You can also back up now.');
    }

    protected function registerUpload(string $uploadedPath): void
    {
        $company = auth()->user()->company;
        $diskName = config('company_backups.disk');
        $disk = Storage::disk($diskName);

        // The path comes back from the client-side form state: only accept
        // a plain path inside this company's own upload folder.
        $expected = config('company_backups.upload_dir')."/{$company->id}/";
        if (\App\Services\CompanyBackup\PathGuard::normalize($uploadedPath) !== $uploadedPath
            || ! str_starts_with($uploadedPath, $expected)
            || ! $disk->exists($uploadedPath)) {
            Notification::make()->danger()->title('Upload not found')->send();

            return;
        }

        $tmp = null;
        try {
            if (config("filesystems.disks.{$diskName}.driver") === 'local') {
                $localPath = $disk->path($uploadedPath);
            } else {
                $tmp = tempnam(sys_get_temp_dir(), 'cbk');
                file_put_contents($tmp, $disk->readStream($uploadedPath));
                $localPath = $tmp;
            }

            [$zip] = app(CompanyRestoreService::class)->open($localPath, $company);
            $zip->close();
        } catch (RestoreException $e) {
            $disk->delete($uploadedPath);
            Notification::make()->danger()->title('Backup rejected')->body($e->getMessage())->send();

            return;
        } finally {
            if ($tmp) {
                @unlink($tmp);
            }
        }

        $path = config('company_backups.root')."/{$company->id}/".now()->format('Ymd-His').'-uploaded-'.Str::random(6).'.zip';
        $disk->move($uploadedPath, $path);
        $disk = $diskName;

        CompanyBackup::create([
            'company_id' => $company->id,
            'type' => CompanyBackup::TYPE_UPLOADED,
            'status' => CompanyBackup::STATUS_COMPLETED,
            'disk' => $disk,
            'path' => $path,
            'size_bytes' => Storage::disk($disk)->size($path),
            'created_by' => auth()->id(),
            'completed_at' => now(),
            'note' => 'Uploaded by '.auth()->user()->name,
        ]);

        Notification::make()->success()->title('Backup verified and added')->body('You can now restore it from the list.')->send();
    }
}
