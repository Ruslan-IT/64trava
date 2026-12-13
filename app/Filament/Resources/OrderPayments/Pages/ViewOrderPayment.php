<?php

namespace App\Filament\Resources\OrderPayments\Pages;

use App\Filament\Resources\OrderPayments\OrderPaymentResource;
use App\Models\OrderPayment;
use App\Services\OrderPaymentActionService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ViewOrderPayment extends ViewRecord
{
    protected static string $resource = OrderPaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadReceipt')
                ->label('Скачать чек')
                ->visible(fn (OrderPayment $record): bool => filled($record->receipt_path))
                ->action(function (OrderPayment $record): StreamedResponse {
                    abort_unless(
                        filled($record->receipt_path) && Storage::disk('local')->exists($record->receipt_path),
                        404
                    );

                    return Storage::disk('local')->download($record->receipt_path);
                }),

            Action::make('confirmPayment')
                ->label('Подтвердить оплату')
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (OrderPayment $record): bool => $record->canBeConfirmed())
                ->action(function (OrderPayment $record, OrderPaymentActionService $service): void {
                    $admin = auth()->user();

                    abort_unless($admin !== null, 403);

                    $service->confirm($record, $admin);
                    $record->refresh();

                    Notification::make()
                        ->success()
                        ->title('Оплата подтверждена')
                        ->send();
                }),

            Action::make('rejectPayment')
                ->label('Отклонить оплату')
                ->color('danger')
                ->visible(fn (OrderPayment $record): bool => $record->canBeRejected())
                ->form([
                    Textarea::make('rejection_reason')
                        ->label('Причина отклонения')
                        ->required()
                        ->rows(3),
                ])
                ->action(function (OrderPayment $record, array $data, OrderPaymentActionService $service): void {
                    $service->reject($record, (string) $data['rejection_reason']);
                    $record->refresh();

                    Notification::make()
                        ->success()
                        ->title('Оплата отклонена')
                        ->send();
                }),
        ];
    }
}
