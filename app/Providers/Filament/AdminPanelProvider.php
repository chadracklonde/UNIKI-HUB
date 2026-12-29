<?php

namespace App\Providers\Filament;

use App\Filament\Pages\TableauDeBordPage;
use App\Support\AvatarLocal;
use Filament\Actions\Action;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName('Uniki Hub')
            // Identité visuelle de l'Université de Kindu (univ-kindu.ac.cd) : bleu #0D1C9E, jaune #FFE600.
            ->brandLogo(asset('images/logo-universite-de-kindu-192x192.webp'))
            ->brandLogoHeight('4rem')
            ->favicon(asset('images/logo-universite-de-kindu-192x192.webp'))
            // Police hébergée dans l'application (public/fonts/plus-jakarta-sans) : aucune requête vers un service externe.
            // Si les fichiers ne se chargent pas, Filament retombe sur la police système (system-ui).
            ->font('Plus Jakarta Sans', url: asset('fonts/plus-jakarta-sans/plus-jakarta-sans.css'), provider: LocalFontProvider::class)
            ->defaultAvatarProvider(AvatarLocal::class)
            // Retour à l'accueil de la plateforme et au site principal de l'Université (menu du compte et page de connexion).
            ->userMenuItems([
                Action::make('accueil_plateforme')->label('Accueil de la plateforme')->url(fn (): string => route('accueil')),
                Action::make('site_universite')->label("Site de l'Université")->url(fn (): string => config('uniki.site_universite'), shouldOpenInNewTab: true),
            ])
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn (): string => Blade::render(<<<'BLADE'
                <p class="fi-liens-retour" style="text-align:center;font-size:.875rem;margin-top:1rem">
                    <a href="{{ route('accueil') }}" style="color:#0D1C9E;text-decoration:underline">Accueil de la plateforme</a>
                    ·
                    <a href="{{ config('uniki.site_universite') }}" rel="noopener noreferrer" style="color:#0D1C9E;text-decoration:underline">Site de l'Université</a>
                </p>
                BLADE))
            ->colors([
                'primary' => [
                    50 => '#eef0ff', 100 => '#dfe3ff', 200 => '#c4caff', 300 => '#9ea6ff', 400 => '#7078f5',
                    500 => '#3d46d6', 600 => '#0D1C9E', 700 => '#0b1888', 800 => '#091370', 900 => '#080f58', 950 => '#050a3a',
                ],
                'warning' => Color::hex('#FFE600'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                TableauDeBordPage::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
