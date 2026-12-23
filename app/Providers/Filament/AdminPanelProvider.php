<?php

namespace App\Providers\Filament;

use App\Filament\LocalAvatarProvider;
use App\Http\Middleware\UsePortuguese;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Filament\Tables\View\TablesRenderHook;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Livewire\Livewire;

class AdminPanelProvider extends PanelProvider
{
    public function boot(): void
    {
        // Every table of the panel: a first and last page button, and a box to jump to any page.
        Table::configureUsing(fn (Table $table) => $table->extremePaginationLinks()
            // What was typed and chosen stays when you leave a list and return. The page: RemembersTablePage.
            ->persistSearchInSession()
            ->persistFiltersInSession()
            ->persistSortInSession());

        FilamentView::registerRenderHook(
            TablesRenderHook::CONTENT_AFTER,
            // The list pages only: the hook gets no component, so ask for the one being rendered.
            fn (): string => ($table = Livewire::current()) instanceof HasTable ? view('filament.jump-to-page', ['table' => $table])->render() : '',
        );
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->profile()
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable()->brandName('FeelsTheSong'),
            ], isRequired: true)
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => view('filament.audio-time')->render())
            ->brandName('FeelsTheSong')
            ->brandLogo(fn (): string => asset('brand/logo.svg'))
            ->darkModeBrandLogo(fn (): string => asset('brand/logo-dark.svg'))
            ->brandLogoHeight('1.75rem')
            ->favicon(fn (): string => asset('favicon.svg'))
            ->defaultAvatarProvider(LocalAvatarProvider::class)
            ->navigationGroups(['Animes', 'Games', 'Geral'])
            ->colors([
                'primary' => Color::hex('#2F5BEA'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            // Livewire requests lose the locale unless the middleware is persistent.
            ->middleware([UsePortuguese::class], isPersistent: true)
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
