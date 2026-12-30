<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\OrderResource\Pages;
use App\Models\Order;
use App\Support\ExchangeRateService;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shopping-bag';

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?string $navigationLabel = 'Orders';

    protected static ?string $modelLabel = 'Portrait Order';

    protected static ?string $pluralModelLabel = 'Portrait Orders';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount('events');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Customer')
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('phone')
                            ->tel()
                            ->required()
                            ->maxLength(255),

                        TextInput::make('customer_email')->email()->maxLength(255),

                        TextInput::make('location')
                            ->required()
                            ->maxLength(255),
                    ])
                    ->columns(3),

                Section::make('Order')
                    ->schema([
                        KeyValue::make('items')
                            ->keyLabel('Item ID')
                            ->valueLabel('Quantity')
                            ->required()
                            ->columnSpanFull(),

                        Textarea::make('item_snapshot')
                            ->label('Recorded item and price snapshot')
                            ->formatStateUsing(fn ($state): string => is_array($state) ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : (string) $state)
                            ->disabled()
                            ->dehydrated(false)
                            ->rows(10)
                            ->columnSpanFull(),

                        TextInput::make('order_number')->disabled()->dehydrated(false),
                        TextInput::make('checkout_reference')->disabled()->dehydrated(false),

                        TextInput::make('total_price')
                            ->numeric()
                            ->prefix(fn ($get) => static::currencySymbol($get('currency') ?: 'UGX'))
                            ->required(),

                        TextInput::make('subtotal')->numeric()->required(),
                        TextInput::make('delivery_fee')->numeric()->default(0)->required(),

                        Select::make('currency')
                            ->options(static::currencyOptions())
                            ->default('KES')
                            ->required(),

                        Select::make('payment_status')
                            ->label('Payment Status')
                            ->options([
                                'pending' => 'Pending',
                                'paid' => 'Paid',
                                'failed' => 'Failed',
                                'refunded' => 'Refunded',
                                'cancelled' => 'Cancelled',
                            ])
                            ->default('pending')
                            ->required(),

                        Select::make('payment_method')->options([
                            'whatsapp_manual' => 'WhatsApp / manual',
                            'mpesa_stk' => 'M-Pesa STK',
                            'airtel_money' => 'Airtel Money',
                            'manual' => 'Other manual payment',
                        ])->default('manual')->required(),
                        TextInput::make('payment_amount')->numeric()->disabled()->dehydrated(false),
                        TextInput::make('payment_currency')->disabled()->dehydrated(false),
                        TextInput::make('exchange_rate')->numeric()->disabled()->dehydrated(false),
                        TextInput::make('rate_date')->disabled()->dehydrated(false),
                        TextInput::make('rate_source')->disabled()->dehydrated(false),
                        TextInput::make('payment_reference')->maxLength(255),
                        Select::make('fulfillment_status')->options([
                            'pending' => 'Pending', 'processing' => 'Processing', 'ready' => 'Ready',
                            'shipped' => 'Shipped', 'completed' => 'Completed', 'cancelled' => 'Cancelled',
                        ])->default('pending')->required(),
                        Textarea::make('admin_notes')->rows(3)->columnSpanFull(),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('#')
                    ->sortable(),

                TextColumn::make('order_number')->searchable()->copyable(),

                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('phone')
                    ->searchable(),

                TextColumn::make('customer_email')->searchable()->toggleable(),

                TextColumn::make('location')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('total_price')
                    ->label('Total')
                    ->formatStateUsing(fn ($state, Model $record): string => static::formatMoney($state, $record->currency))
                    ->sortable(),

                TextColumn::make('currency')
                    ->badge()
                    ->sortable(),

                TextColumn::make('payment_status')
                    ->label('Payment')
                    ->badge()
                    ->colors([
                        'warning' => 'pending',
                        'success' => 'paid',
                        'danger' => ['failed', 'refunded', 'cancelled'],
                    ]),

                TextColumn::make('fulfillment_status')->badge()->toggleable(),
                TextColumn::make('payment_method')->badge()->toggleable(),
                TextColumn::make('payment_amount')->label('Settled amount')->formatStateUsing(fn ($state, Model $record): string => $state === null ? '—' : static::formatMoney($state, $record->payment_currency))->toggleable(),
                TextColumn::make('exchange_rate')->label('KES rate')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('payment_reference')->copyable()->toggleable(),
                TextColumn::make('events_count')->label('Audit events')->badge()->toggleable(),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->since()
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('payment_status')
                    ->options([
                        'pending' => 'Pending',
                        'paid' => 'Paid',
                        'failed' => 'Failed',
                        'refunded' => 'Refunded',
                        'cancelled' => 'Cancelled',
                    ]),

                SelectFilter::make('fulfillment_status')->options([
                    'pending' => 'Pending', 'processing' => 'Processing', 'ready' => 'Ready',
                    'shipped' => 'Shipped', 'completed' => 'Completed', 'cancelled' => 'Cancelled',
                ]),

                SelectFilter::make('is_paid')
                    ->label('Payment')
                    ->options([
                        0 => 'Unpaid',
                        1 => 'Paid',
                    ]),

                SelectFilter::make('currency')
                    ->options(static::currencyOptions()),
            ])
            ->actions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrders::route('/'),
            'create' => Pages\CreateOrder::route('/create'),
            'view' => Pages\ViewOrder::route('/{record}'),
            'edit' => Pages\EditOrder::route('/{record}/edit'),
        ];
    }

    public static function normalizePaymentData(array $data, ?Order $record = null): array
    {
        $data['currency'] = $data['currency'] ?? 'KES';
        $data['payment_status'] = $data['payment_status'] ?? 'pending';
        $data['status'] = match ($data['payment_status']) {
            'paid' => 'paid', 'cancelled' => 'cancelled', default => 'unpaid',
        };
        $data['is_paid'] = $data['payment_status'] === 'paid';
        $data['paid_at'] = $data['is_paid'] ? ($data['paid_at'] ?? $record?->paid_at ?? now()) : ($record?->paid_at);
        $data['total_price'] = (float) ($data['subtotal'] ?? $data['total_price'] ?? 0) + (float) ($data['delivery_fee'] ?? 0);

        return $data;
    }

    protected static function currencyOptions(): array
    {
        return app(ExchangeRateService::class)->options();
    }

    protected static function currencySymbol(?string $currency): string
    {
        return app(ExchangeRateService::class)->symbol($currency ?: 'KES');
    }

    protected static function formatMoney(mixed $amount, ?string $currency): string
    {
        return static::currencySymbol($currency).' '.number_format((float) $amount, 2);
    }
}
