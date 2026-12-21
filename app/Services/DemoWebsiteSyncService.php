<?php

namespace App\Services;

use App\Models\Tenant;
use Demo\Support\DemoRandom;
use Illuminate\Support\Facades\Storage;

/**
 * Synchronise les médias locaux (demo/assets/*.jpg) et le contenu éditorial du
 * site public (wetchah_site) à partir de la capacité et des modules actifs.
 *
 * Les chambres, tarifs et carte restaurant ne sont jamais dupliqués dans
 * site_content : ils proviennent directement de wetchah_app via API.
 */
class DemoWebsiteSyncService
{
    /** Images embarquées dans demo/assets/ à déployer vers storage/app/public/demo/... */
    public const ASSET_FILES = [
        'hero.jpg',
        'room_std.jpg',
        'room_conf.jpg',
        'room_suite.jpg',
        'resto_ambiance.jpg',
        'resto_plat.jpg',
        'resto_bar.jpg',
        'banquet_hall.jpg',
    ];

    /**
     * Pousse les visuels démo vers l'application du tenant (room_images & restaurant_menu_items).
     */
    public function uploadAssetsToTenantApp(Tenant $tenant, EtablissementApi $api): int
    {
        if (! $api->disponible($tenant)) {
            return 0;
        }

        $uploaded = 0;
        foreach (self::ASSET_FILES as $filename) {
            $path = base_path('demo/assets/'.$filename);
            if (! is_file($path)) {
                continue;
            }
            $bytes = file_get_contents($path);
            if ($bytes === false || $bytes === '') {
                continue;
            }
            try {
                $resp = $api->requete($tenant, 'POST', '/api/demo/assets', [
                    'filename' => $filename,
                    'content_base64' => base64_encode($bytes),
                ], 20);
                if ($resp?->successful()) {
                    $uploaded++;
                }
            } catch (\Throwable) {
                // Non bloquant : l'image peut aussi être ajoutée ultérieurement.
            }
        }

        return $uploaded;
    }

    /**
     * Alimente tenants.site_content & les images locales de l'ERP lorsque le module website est actif.
     *
     * @param  array<string, mixed>  $config
     * @param  list<string>  $activeModules
     */
    public function syncSiteContent(Tenant $tenant, array $config, array $activeModules, array $hotelJson): void
    {
        if (! in_array('website', $activeModules, true)) {
            return;
        }

        // 1. Copie des visuels dans storage/app/public/demo/{slug}/ côté ERP pour l'API /public/site-content
        $baseDir = 'demo/'.$tenant->slug;
        foreach (self::ASSET_FILES as $filename) {
            $src = base_path('demo/assets/'.$filename);
            if (is_file($src)) {
                Storage::disk('public')->put($baseDir.'/'.$filename, (string) file_get_contents($src));
            }
        }

        $totalRooms = (int) ($config['rooms_standard'] ?? 0)
            + (int) ($config['rooms_comfort'] ?? 0)
            + (int) ($config['rooms_junior_suite'] ?? 0)
            + (int) ($config['rooms_presidential_suite'] ?? 0);
        $hasResto = in_array('restaurant', $activeModules, true) && (int) ($config['restaurants_count'] ?? 0) > 0;
        $eventHalls = (int) ($config['event_halls_count'] ?? 0);
        $banquetHalls = $hasResto ? (int) ($config['banquet_halls_count'] ?? 0) : 0;
        $standingLabel = match ($config['standing'] ?? 'standard') {
            'economic' => 'confort et accessibilité',
            'premium' => 'luxe et art de recevoir',
            default => 'élégance et hospitalité camerounaise',
        };
        $priceFactor = DemoRandom::priceMultiplier((string) ($config['standing'] ?? 'standard'));

        $facilities = [
            ['title' => 'Wi-Fi haut débit', 'description' => 'Connexion fibre optique dans toutes les chambres et espaces communs'],
            ['title' => 'Accueil & Conciergerie 24h/24', 'description' => 'Équipe dédiée, check-in sécurisé et transferts aéroport'],
        ];
        if ($hasResto) {
            $facilities[] = ['title' => 'Restauration & Lounge Bar', 'description' => 'Cuisine du terroir camerounais et carte internationale'];
        }
        if ($eventHalls + $banquetHalls > 0) {
            $facilities[] = ['title' => 'Salles de réception & séminaires', 'description' => ($eventHalls + $banquetHalls).' espace(s) modulable(s) pour banquets, mariages et conférences'];
        }

        $offers = [];
        foreach ($hotelJson['room_packages'] ?? [] as $pkg) {
            $price = (int) round(((int) ($pkg['price'] ?? 0)) * $priceFactor);
            $offers[] = [
                'title' => $pkg['name'],
                'description' => $pkg['description'] ?? '',
                'price' => $price > 0 ? number_format($price, 0, ',', ' ').' FCFA / pers.' : 'Sur demande',
            ];
        }

        $pages = [
            'home' => [
                'hero' => [
                    'enabled' => true,
                    'title' => $tenant->name,
                    'subtitle' => "Établissement de {$totalRooms} chambres alliant {$standingLabel}. Réservez votre séjour directement sans intermédiaire.",
                    'cta_label' => 'Réserver une chambre',
                    'background_image' => "{$baseDir}/hero.jpg",
                ],
                'philosophy' => [
                    'enabled' => true,
                    'title' => 'Notre art de recevoir',
                    'body' => "{$tenant->name} propose une expérience hôtelière authentique portée par des équipes passionnées, des chambres Standard, Confort et Suites équipées, et un service attentif.",
                    'image' => "{$baseDir}/room_conf.jpg",
                    'values' => [
                        ['title' => 'Hospitalité authentique', 'description' => 'Accueil chaleureux et sens du détail à chaque étape du séjour.'],
                        ['title' => 'Standards de qualité', 'description' => 'Contrôle quotidien des chambres, hygiène irréprochable et confort moderne.'],
                    ],
                ],
                'services' => [
                    'enabled' => true,
                    'title' => 'Nos équipements & services',
                    'subtitle' => 'Des prestations pensées pour les voyageurs d’affaires et les séjours en famille.',
                    'items' => $facilities,
                ],
                'rooms' => [
                    'enabled' => true,
                    'title' => 'Nos chambres & suites',
                    'subtitle' => "{$totalRooms} chambres réparties en Standard, Confort, Suite Junior et Suite Présidentielle — tarifs temps réel depuis notre PMS.",
                ],
                'testimonials' => [
                    'enabled' => true,
                    'items' => [
                        ['author' => 'Nadège K.', 'text' => 'Séjour impeccable en chambre Confort, accueil rapide et petit-déjeuner généreux.'],
                        ['author' => 'Marc-Antoine D.', 'text' => 'Cadre calme et professionnel pour notre séminaire d’entreprise, équipe très réactive.'],
                    ],
                ],
                'video' => ['enabled' => false, 'url' => null],
                'offers' => [
                    'enabled' => $offers !== [],
                    'title' => 'Nos formules & séjours',
                    'subtitle' => 'Profitez de nos forfaits demi-pension et tarifs préférentiels.',
                    'items' => $offers,
                ],
                'restaurant' => [
                    'enabled' => $hasResto,
                    'title' => 'Table & Lounge Bar',
                    'body' => 'Découvrez notre carte mettant à l’honneur les saveurs locales camerounaises et les grands classiques bistronomiques.',
                    'image' => "{$baseDir}/resto_plat.jpg",
                ],
                'discovery' => [
                    'enabled' => true,
                    'title' => 'Découvrir la région',
                    'subtitle' => 'Excursions, culture et artisanat local organisés depuis la réception.',
                    'items' => [
                        ['title' => 'Circuit artisanal & chefferies', 'description' => 'Découverte culturelle avec guide privé au départ de l’hôtel.'],
                        ['title' => 'Espace bien-être & détente', 'description' => 'Massages relaxants au beurre de karité et accès piscine.'],
                    ],
                ],
                'instagram' => [
                    'enabled' => true,
                    'handle' => '@'.str_replace('-', '', $tenant->slug),
                    'images' => ["{$baseDir}/hero.jpg", "{$baseDir}/room_conf.jpg", "{$baseDir}/room_suite.jpg", "{$baseDir}/banquet_hall.jpg"],
                ],
                'newsletter' => [
                    'enabled' => true,
                    'title' => 'Restez informé',
                    'subtitle' => 'Recevez nos offres saisonnières et actualités en avant-première.',
                ],
                'contact_form' => [
                    'enabled' => true,
                    'title' => 'Nous écrire',
                    'intro' => 'Notre équipe vous répond sous quelques heures pour toute demande de séjour ou d’événement.',
                ],
            ],
            'heb' => [
                'banner' => [
                    'enabled' => true,
                    'title' => 'Hébergements',
                    'subtitle' => 'Chambres Standard, Confort et Suites climatisées avec disponibilité immédiate.',
                    'background_image' => "{$baseDir}/room_suite.jpg",
                ],
            ],
            'resto' => [
                'banner' => [
                    'enabled' => $hasResto,
                    'title' => 'Restauration & Bar',
                    'subtitle' => 'Cuisine fraîche du marché, grillades au feu de bois et cocktails maison.',
                    'background_image' => "{$baseDir}/resto_ambiance.jpg",
                ],
                'experience' => [
                    'enabled' => $hasResto,
                    'title' => 'L’expérience culinaire',
                    'body' => 'Une carte vivante synchronisée en temps réel avec nos cuisines et notre bar.',
                    'image' => "{$baseDir}/resto_bar.jpg",
                ],
                'gallery' => [
                    'enabled' => $hasResto,
                    'images' => ["{$baseDir}/resto_ambiance.jpg", "{$baseDir}/resto_plat.jpg", "{$baseDir}/resto_bar.jpg"],
                ],
            ],
            'about' => [
                'banner' => [
                    'enabled' => true,
                    'title' => "À propos de {$tenant->name}",
                    'subtitle' => 'Une adresse de référence conçue pour votre confort et vos événements.',
                    'background_image' => "{$baseDir}/hero.jpg",
                ],
                'welcome' => [
                    'enabled' => true,
                    'title' => 'Bienvenue chez nous',
                    'body' => "Doté de {$totalRooms} chambres et d’une organisation hôtelière moderne, {$tenant->name} accueille voyageurs individuels, délégations et séminaires.",
                    'image' => "{$baseDir}/room_std.jpg",
                ],
                'facilities' => [
                    'enabled' => true,
                    'title' => 'Nos installations',
                    'items' => $facilities,
                ],
            ],
            'contact' => [
                'banner' => [
                    'enabled' => true,
                    'title' => 'Contact & Accès',
                    'subtitle' => 'Réception ouverte 24h/24 et 7j/7 pour préparer votre venue.',
                    'background_image' => "{$baseDir}/banquet_hall.jpg",
                ],
                'info' => [
                    'enabled' => true,
                    'intro' => 'Contactez la réception ou le service banquets & séminaires à tout moment.',
                    'hours' => 'Réception 24h/24 — Restaurant 06h30 à 23h00',
                ],
                'map' => ['enabled' => false, 'embed_url' => null],
            ],
        ];

        $existingContent = is_array($tenant->site_content) ? $tenant->site_content : [];
        $updatedContent = array_merge($existingContent, [
            'hero' => $pages['home']['hero'],
            'about' => $pages['about']['welcome'],
            'contact' => $pages['contact']['info'],
            'pages' => $pages,
        ]);

        $settings = is_array($tenant->settings) ? $tenant->settings : [];
        $settings['demo_site_seeded'] = true;

        $tenant->update([
            'site_content' => $updatedContent,
            'settings' => $settings,
        ]);
    }

    /**
     * Nettoie le contenu site web démo et supprime les images copiées pour cet établissement.
     */
    public function clearDemoSiteContent(Tenant $tenant): void
    {
        $baseDir = 'demo/'.$tenant->slug;
        if (Storage::disk('public')->exists($baseDir)) {
            Storage::disk('public')->deleteDirectory($baseDir);
        }

        $settings = is_array($tenant->settings) ? $tenant->settings : [];
        if (! empty($settings['demo_site_seeded'])) {
            unset($settings['demo_site_seeded']);
            $tenant->update([
                'site_content' => null,
                'settings' => $settings,
            ]);
        }
    }
}
