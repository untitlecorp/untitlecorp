<?php

namespace App\Filament\Resources\Stores\Tables;

use App\Enums\StoreStatus;
use App\Models\Store;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StoresTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('store_name')
                    ->label('매장명')
                    ->searchable()
                    ->description(fn (Store $record) => $record->uuid),

                TextColumn::make('country')
                    ->label('국가')
                    ->state(fn (Store $record) => $record->countryName() ?? '-')
                    ->description(fn (Store $record) => $record->effectiveTimezone()),

                TextColumn::make('state')
                    ->label('상태')
                    ->badge()
                    ->state(fn (Store $record) => $record->displayState())
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'pending' => '결제 대기',
                        'active' => '이용 중',
                        'expired' => '이용 만료',
                        'suspended' => '이용 중지',
                        'cancelled' => '해지',
                    })
                    ->color(fn (string $state) => match ($state) {
                        'pending' => 'warning',
                        'active' => 'success',
                        'expired', 'suspended' => 'danger',
                        'cancelled' => 'gray',
                    }),

                // 날짜 컬럼은 타임존 변환 없이 그대로 표시
                TextColumn::make('starts_on')
                    ->label('시작일')
                    ->date('Y-m-d', timezone: 'UTC')
                    ->placeholder('-')
                    ->sortable(),

                TextColumn::make('ends_on')
                    ->label('만료일')
                    ->date('Y-m-d', timezone: 'UTC')
                    ->placeholder('-')
                    ->sortable(),

                TextColumn::make('external_owner_id')
                    ->label('대표 ID')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('external_store_id')
                    ->label('출결 매장 ID')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('uuid')
                    ->label('UUID')
                    ->searchable()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label('등록일')
                    ->dateTime('Y-m-d')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('상태')
                    ->options(StoreStatus::class),

                SelectFilter::make('timezone')
                    ->label('타임존')
                    ->options(fn () => Store::query()
                        ->whereNotNull('timezone')
                        ->distinct()
                        ->orderBy('timezone')
                        ->pluck('timezone', 'timezone')
                        ->all()),

                Filter::make('expired')
                    ->label('이용 만료만')
                    ->query(fn (Builder $query) => $query
                        ->where('status', StoreStatus::Active)
                        ->where('ends_on', '<', Store::today())),
            ])
            ->recordActions([
                self::paymentAction(),

                ActionGroup::make([
                    Action::make('suspend')
                        ->label('이용 중지')
                        ->icon(Heroicon::OutlinedPauseCircle)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('출결 서비스에서 이 매장에 접근할 수 없게 됩니다. 기간은 유지됩니다.')
                        ->visible(fn (Store $record) => $record->status === StoreStatus::Active)
                        ->action(function (Store $record) {
                            $record->update(['status' => StoreStatus::Suspended]);
                            Notification::make()->success()->title('이용 중지되었습니다.')->send();
                        }),

                    Action::make('resume')
                        ->label('재활성화')
                        ->icon(Heroicon::OutlinedPlayCircle)
                        ->color('success')
                        ->requiresConfirmation()
                        ->visible(fn (Store $record) => $record->status === StoreStatus::Suspended)
                        ->action(function (Store $record) {
                            $record->update(['status' => StoreStatus::Active]);
                            Notification::make()->success()->title('재활성화되었습니다.')->send();
                        }),

                    Action::make('cancel')
                        ->label('해지')
                        ->icon(Heroicon::OutlinedXCircle)
                        ->color('gray')
                        ->requiresConfirmation()
                        ->modalDescription('해지하면 출결 서비스에서 이 매장에 접근할 수 없습니다.')
                        ->visible(fn (Store $record) => $record->status !== StoreStatus::Cancelled)
                        ->action(function (Store $record) {
                            $record->update(['status' => StoreStatus::Cancelled]);
                            Notification::make()->success()->title('해지되었습니다.')->send();
                        }),
                ]),
            ]);
    }

    /**
     * 결제 처리
     * - 이용 중이고 만료 전: 만료일 다음 날부터 연장
     * - 그 외: 시작일부터 새로 계산
     * - 1개월: 12/10 시작 → 1/9 만료 (만료일 당일까지 사용)
     */
    private static function paymentAction(): Action
    {
        return Action::make('payment')
            ->label('결제 처리')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('success')
            ->visible(fn (Store $record) => $record->status !== StoreStatus::Cancelled)
            ->modalHeading(fn (Store $record) => "{$record->store_name} 결제 처리")
            ->modalDescription(fn (Store $record) => $record->isInPeriod()
                ? "현재 만료일({$record->ends_on->toDateString()}) 다음 날부터 연장됩니다."
                : '시작일부터 선택한 기간만큼 이용 기간이 설정됩니다.')
            ->fillForm(fn (Store $record) => [
                'months' => 1,
                'starts_on' => $record->localToday(),
            ])
            ->schema([
                Select::make('months')
                    ->label('기간')
                    ->options([
                        1 => '1개월',
                        3 => '3개월',
                        6 => '6개월',
                        12 => '12개월',
                    ])
                    ->required()
                    ->native(false),

                DatePicker::make('starts_on')
                    ->label('시작일')
                    ->timezone('UTC')
                    ->required()
                    ->hidden(fn (Store $record) => $record->isInPeriod()),
            ])
            ->action(function (Store $record, array $data) {
                $months = (int) $data['months'];

                if ($record->isInPeriod()) {
                    $startsOn = $record->starts_on;
                    $endsOn = $record->ends_on->copy()->addMonthsNoOverflow($months);
                } else {
                    $startsOn = Carbon::parse($data['starts_on']);
                    $endsOn = $startsOn->copy()->addMonthsNoOverflow($months)->subDay();
                }

                $record->update([
                    'status' => StoreStatus::Active,
                    'starts_on' => $startsOn->toDateString(),
                    'ends_on' => $endsOn->toDateString(),
                ]);

                Notification::make()
                    ->success()
                    ->title("결제 처리되었습니다. ({$months}개월)")
                    ->body("이용 기간: {$startsOn->toDateString()} ~ {$endsOn->toDateString()}")
                    ->send();
            });
    }
}