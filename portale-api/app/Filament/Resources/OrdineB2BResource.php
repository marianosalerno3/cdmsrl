<?php

namespace App\Filament\Resources;

use App\Enums\Impegno;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Filament\Resources\OrdineB2BResource\Pages;
use App\Filament\Resources\OrdineB2BResource\RelationManagers\RigheRelationManager;
use App\Mail\OrdineConfermaMail;
use App\Models\OrdineB2B;
use App\Services\ConfermaOrdineCliente;
use App\Services\ImpegniPronto;
use App\Services\OrderDocumentService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Mail;

class OrdineB2BResource extends Resource
{
    protected static ?string $model = OrdineB2B::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationGroup = 'Ordini';

    protected static ?string $navigationLabel = 'Ordini B2B';

    protected static ?string $modelLabel = 'Ordine B2B';

    protected static ?string $pluralModelLabel = 'Ordini B2B';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false; // gli ordini nascono dalla SPA agenti
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Informazioni Ordine')->columns(4)->schema([
                Forms\Components\TextInput::make('numero')->disabled(),
                Forms\Components\Select::make('stato')->options(OrderStatus::class)->required()
                    ->disableOptionWhen(fn ($value, OrdineB2B $record) => self::spedizioneBloccata($record, $value))
                    ->in(fn (Forms\Components\Select $component) => array_keys($component->getEnabledOptions()))
                    ->disabled(fn (OrdineB2B $record) => $record->attendeCarta() || ($record->stato === OrderStatus::Annullato && $record->righe()->where('impegno', Impegno::Liberato)->exists())),
                Forms\Components\DatePicker::make('data_ordine')->required()->displayFormat('d/m/Y'),
                Forms\Components\TextInput::make('totale')->numeric()->prefix('€')->disabled(),
            ]),

            Forms\Components\Section::make('Cliente')->columns(2)->schema([
                Forms\Components\Select::make('cliente_id')
                    ->relationship('cliente', 'ragione_sociale')->searchable()->preload()->disabled(),
                Forms\Components\TextInput::make('cliente_nome')->required(),
                Forms\Components\TextInput::make('cliente_email')->email(),
                Forms\Components\TextInput::make('cliente_telefono')->tel(),
                Forms\Components\Textarea::make('indirizzo_spedizione')->required()->rows(2)->columnSpanFull(),
            ]),

            Forms\Components\Section::make('Dettagli')->columns(2)->schema([
                Forms\Components\Select::make('metodo_pagamento')->options(PaymentMethod::class)
                    ->disabled(fn (OrdineB2B $record) => $record->metodo_pagamento === PaymentMethod::Stripe)
                    ->disableOptionWhen(fn ($value) => $value === PaymentMethod::Stripe->value),
                Forms\Components\TextInput::make('listino_applicato')->disabled(),
                Forms\Components\Textarea::make('note_agente')->rows(3)->columnSpanFull(),
            ]),

            Forms\Components\Section::make('Dati e-commerce')
                ->collapsed()
                ->visible(fn (?OrdineB2B $record) => filled($record?->shopify_order_id))
                ->schema([
                    Forms\Components\TextInput::make('shopify_order_id')->label('ID Ordine Shopify')->disabled(),
                    Forms\Components\Textarea::make('ecommerce_payload')
                        ->label('Payload JSON')
                        ->formatStateUsing(fn ($state) => filled($state) ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : null)
                        ->disabled()->rows(6)->columnSpanFull(),
                ]),
        ]);
    }

    /** Solo gli ordini B2B: gli ordini e-commerce importati in passato da Shopify non si mostrano. */
    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getEloquentQuery()->b2b()->withExists([
            'righe as impegno_locale' => fn ($q) => $q->where('impegno', Impegno::Locale),
            'righe as attesa_import' => fn ($q) => $q->where('impegno', Impegno::InAttesa),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('numero')->label('Numero Ordine')->searchable()->sortable()->weight('bold'),
                Tables\Columns\TextColumn::make('cliente_nome')->label('Cliente')->searchable()->wrap()->limit(35),
                Tables\Columns\TextColumn::make('agente.nome')->label('Agente')->toggleable()->sortable(),
                Tables\Columns\IconColumn::make('email_conferma_inviata_at')->label('Email Inviata')
                    ->boolean()->state(fn (OrdineB2B $r) => $r->email_conferma_inviata_at !== null),
                Tables\Columns\TextColumn::make('stato')->badge(),
                Tables\Columns\TextColumn::make('impegno_magazzino')->label('Impegno / pagamento')
                    ->state(fn (OrdineB2B $record) => match (true) {
                        $record->puoRichiederePagamento() => 'Programmato · carta alla disponibilità',
                        $record->programmato && $record->attendeCarta() => 'Pagamento richiesto',
                        $record->attendeCarta() => 'In attesa di pagamento',
                        (bool) $record->impegno_locale => Impegno::Locale->getLabel(),
                        (bool) $record->attesa_import => Impegno::InAttesa->getLabel(),
                        filled($record->documento_impegno) => Impegno::WinMino->getLabel(),
                        default => null,
                    })->badge()->placeholder('—')
                    ->color(fn (OrdineB2B $record) => $record->impegno_locale ? 'warning' : 'info')
                    ->description(fn (OrdineB2B $record) => $record->attendeCarta() && $record->pagamento_scade_at
                        ? 'Scade il '.$record->pagamento_scade_at->timezone('Europe/Rome')->format('d/m H:i')
                        : $record->documento_impegno),
                Tables\Columns\TextColumn::make('totale')->money('EUR')->sortable(),
                Tables\Columns\TextColumn::make('metodo_pagamento')->label('Pagamento')->badge()->toggleable(),
                Tables\Columns\IconColumn::make('pagato_at')->label('Pagato')->boolean()
                    ->state(fn (OrdineB2B $r) => $r->pagato_at !== null && ! $r->isRimborsatoTotalmente())->toggleable(),
                Tables\Columns\TextColumn::make('rimborsato_importo')->label('Rimborsato')->money('EUR')
                    ->placeholder('—')->color('danger')->toggleable(),
                Tables\Columns\TextColumn::make('data_ordine')->label('Data Ordine')->date('d/m/Y H:i')->sortable(),
            ])
            ->defaultSort('data_ordine', 'desc')
            ->filters([
                Tables\Filters\Filter::make('programmati_da_incassare')->label('Programmati con carta da incassare')
                    ->query(fn ($query) => $query->where('programmato', true)->where('metodo_pagamento', PaymentMethod::Stripe)
                        ->whereNull('pagato_at')->where('stato', '!=', OrderStatus::Annullato)),
                Tables\Filters\Filter::make('da_registrare')->label('Da registrare su WinMino')
                    ->query(fn ($query) => $query->whereHas('righe', fn ($q) => $q->where('impegno', Impegno::Locale))
                        ->where(fn ($q) => $q->where('metodo_pagamento', '!=', PaymentMethod::Stripe)->orWhereNotNull('pagato_at'))),
                Tables\Filters\Filter::make('attesa_import')->label('In attesa di import')
                    ->query(fn ($query) => $query->whereHas('righe', fn ($q) => $q->where('impegno', Impegno::InAttesa))),
                Tables\Filters\SelectFilter::make('stato')->options(OrderStatus::class),
                Tables\Filters\SelectFilter::make('metodo_pagamento')->options(PaymentMethod::class),
                Tables\Filters\SelectFilter::make('agente')->relationship('agente', 'nome')->searchable(),
                Tables\Filters\Filter::make('data_ordine')
                    ->form([
                        Forms\Components\DatePicker::make('da'),
                        Forms\Components\DatePicker::make('a'),
                    ])
                    ->query(fn (\Illuminate\Database\Eloquent\Builder $query, array $data) => $query
                        ->when($data['da'] ?? null, fn ($q, $d) => $q->whereDate('data_ordine', '>=', $d))
                        ->when($data['a'] ?? null, fn ($q, $d) => $q->whereDate('data_ordine', '<=', $d))),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('Visualizza'),
                Tables\Actions\EditAction::make()->label('Modifica'),

                Tables\Actions\Action::make('richiedi_pagamento')
                    ->label('Richiedi pagamento')->icon('heroicon-o-credit-card')
                    ->visible(fn (OrdineB2B $record) => $record->puoRichiederePagamento())
                    ->requiresConfirmation()
                    ->modalDescription(fn (OrdineB2B $record) => 'Conferma che la merce è disponibile. Il cliente riceverà il link al portale per pagare € '
                        .number_format((float) $record->totale, 2, ',', '.').' all’indirizzo '.$record->cliente_email.'.')
                    ->action(function (OrdineB2B $record) {
                        app(ConfermaOrdineCliente::class)->richiediPagamento($record);
                        Notification::make()->success()->title('Pagamento abilitato ed email in coda')->send();
                    }),

                Tables\Actions\Action::make('registra_impegno')
                    ->label('Già registrato su WinMino')->icon('heroicon-o-clipboard-document-check')
                    ->visible(fn (OrdineB2B $record) => $record->impegno_locale && ! $record->attendeCarta())
                    ->modalHeading('Conferma documento già registrato su WinMino')
                    ->modalDescription('Conferma solo dopo aver impegnato tutte le taglie, i colori e le quantità nel deposito corretto. Il portale non invia dati a WinMino. Le prenotazioni passeranno al gestionale al prossimo import delle rispettive varianti.')
                    ->form([
                        Forms\Components\TextInput::make('documento')->label('Numero documento WinMino')->required()->maxLength(80),
                    ])
                    ->modalSubmitActionLabel('Conferma registrazione')
                    ->action(function (OrdineB2B $record, array $data) {
                        app(ImpegniPronto::class)->registra($record, $data['documento']);
                        Notification::make()->success()->title('Documento confermato, in attesa di import')->send();
                    }),

                Tables\Actions\Action::make('cambia_stato')
                    ->databaseTransaction()
                    ->hidden(fn (OrdineB2B $record) => $record->attendeCarta() || ($record->stato === OrderStatus::Annullato && $record->righe()->where('impegno', Impegno::Liberato)->exists()))
                    ->label('Cambia Stato')->icon('heroicon-o-arrow-path')
                    ->form([
                        Forms\Components\Select::make('stato')->options(OrderStatus::class)->required()
                            ->disableOptionWhen(fn ($value, OrdineB2B $record) => self::spedizioneBloccata($record, $value))
                            ->in(fn (Forms\Components\Select $component) => array_keys($component->getEnabledOptions())),
                    ])
                    ->fillForm(fn (OrdineB2B $r) => ['stato' => $r->stato?->value])
                    ->action(function (OrdineB2B $r, array $data) {
                        $r->update(['stato' => $data['stato']]);
                        Notification::make()->success()->title('Stato aggiornato')->send();
                    }),

                Tables\Actions\Action::make('pdf')
                    ->label('Scarica PDF')->icon('heroicon-o-document-arrow-down')
                    ->action(function (OrdineB2B $r) {
                        $doc = app(OrderDocumentService::class);

                        return response()->streamDownload(
                            fn () => print ($doc->pdf($r)->output()),
                            $doc->filename($r),
                        );
                    }),

                Tables\Actions\Action::make('invia_mail')
                    ->label('Invia Mail Conferma')->icon('heroicon-o-envelope')
                    ->requiresConfirmation()
                    ->disabled(fn (OrdineB2B $r) => blank($r->cliente_email) || $r->attendeCarta() || $r->stato === OrderStatus::Annullato)
                    ->action(function (OrdineB2B $r) {
                        Mail::to($r->cliente_email)->queue(new OrdineConfermaMail($r));
                        $r->update(['email_conferma_inviata_at' => now()]);
                        Notification::make()->success()->title('Email di conferma in coda')->send();
                    }),

            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('segna_lavorazione')
                        ->label('Segna "In lavorazione"')->icon('heroicon-o-cog-6-tooth')
                        ->action(fn ($records) => $records->reject(fn ($r) => $r->stato === OrderStatus::Annullato || $r->attendeCarta())
                            ->each->update(['stato' => OrderStatus::InLavorazione])),
                ]),
            ]);
    }

    private static function spedizioneBloccata(OrdineB2B $record, string $value): bool
    {
        return $record->cartaAllaDisponibilita() && ! $record->isPagato()
            && in_array($value, [OrderStatus::Spedito->value, OrderStatus::Consegnato->value], true);
    }

    public static function getRelations(): array
    {
        return [RigheRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrdiniB2B::route('/'),
            'view' => Pages\ViewOrdineB2B::route('/{record}'),
            'edit' => Pages\EditOrdineB2B::route('/{record}/edit'),
        ];
    }
}
