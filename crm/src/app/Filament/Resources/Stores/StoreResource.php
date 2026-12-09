<?php

namespace App\Filament\Resources\Stores;

use App\Filament\Resources\Stores\Pages\ListStores;
use App\Filament\Resources\Stores\Tables\StoresTable;
use App\Models\Store;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class StoreResource extends Resource
{
    protected static ?string $model = Store::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?string $recordTitleAttribute = 'store_name';
    protected static ?string $modelLabel = '매장';
    protected static ?string $pluralModelLabel = '매장';
    protected static ?string $navigationLabel = '매장 관리';
    protected static ?int $navigationSort = 20;

    public static function table(Table $table): Table
    {
        return StoresTable::configure($table);
    }

    // 매장은 출결 서비스가 API로 생성
    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStores::route('/'),
        ];
    }
}