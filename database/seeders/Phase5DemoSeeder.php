<?php

namespace Database\Seeders;

use App\Modules\Appointments\Services\AppointmentService;
use App\Modules\Appointments\Support\AppointmentSettings;
use App\Modules\Contracts\Services\ContractService;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Loyalty\Services\PointsService;
use App\Modules\Messaging\Services\MessagingService;
use App\Modules\Messaging\Support\MessagingSettings;
use App\Modules\Pos\Models\Register;
use App\Modules\Pos\Services\PosService;
use App\Modules\Sales\Models\Product;
use App\Modules\Workshop\Models\Customer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/** Données de démonstration de la phase 5 : points, contrats, caisse, SMS (mode journal), avis, rendez-vous. */
class Phase5DemoSeeder extends Seeder
{
    public function run(Store $store, PosService $pos, ContractService $contracts, PointsService $points, AppointmentService $appointments, MessagingService $messages): void
    {
        $manager = User::query()->where('email', 'manager@demo.test')->firstOrFail();
        $seller = User::query()->where('email', 'vente@demo.test')->first() ?? $manager;
        $features = app(FeatureManager::class);
        foreach (['points', 'contracts', 'pos', 'sms', 'reviews', 'appointments'] as $feature) {
            $features->set($feature, true);
        }

        // Points : deux packs (bons à usages multiples, taux zéro) et des services payables en points.
        $pack10 = Product::create(['type' => 'service', 'sku' => 'PTS-100', 'name' => 'Pack 100 points', 'category' => 'Points', 'price' => 100, 'vat_code' => 'zero', 'points_credit' => 100]);
        Product::create(['type' => 'service', 'sku' => 'PTS-250', 'name' => 'Pack 250 points (dont 30 offerts)', 'category' => 'Points', 'price' => 220, 'vat_code' => 'zero', 'points_credit' => 250]);
        Product::query()->whereIn('sku', ['MO-HEURE', 'MO-NETT', 'MO-DIAG'])->update(['payable_with_points' => true]);
        $nett = Product::query()->where('sku', 'MO-NETT')->firstOrFail();

        $customers = Customer::query()->orderBy('id')->limit(6)->get();
        [$c1, $c2, $c3] = [$customers[0], $customers[1], $customers[2]];
        $customers->each->update(['accepts_sms' => true, 'accepts_marketing' => true]);

        // Caisse : session d'hier clôturée (rapport Z), session du jour ouverte avec quelques ventes.
        $register = Register::firstOrCreate(['store_id' => $store->id, 'name' => 'Caisse principale']);
        Register::firstOrCreate(['store_id' => $store->id, 'name' => 'Caisse atelier']);
        $sku = fn (string $s) => Product::query()->where('sku', $s)->firstOrFail();

        $yesterday = now()->subDay();
        Carbon::setTestNow($yesterday->copy()->setTime(9, 5));
        $session = $pos->open($register, '150', $manager);
        Carbon::setTestNow($yesterday->copy()->setTime(10, 12));
        $pos->checkout($session, [['product_id' => $sku('VTR-UNIV')->id, 'quantity' => 2]], [['method' => 'cash', 'amount' => '39.80']], null, $seller, ['cash_given' => '50']);
        Carbon::setTestNow($yesterday->copy()->setTime(11, 40));
        $pos->checkout($session, [['product_id' => $pack10->id, 'quantity' => 1]], [['method' => 'card', 'amount' => '100.00']], $c1, $seller);
        Carbon::setTestNow($yesterday->copy()->setTime(14, 20));
        $pos->checkout($session, [['product_id' => $sku('CHG-USBC65')->id, 'quantity' => 1], ['product_id' => $sku('CBL-LGT1')->id, 'quantity' => 1]], [['method' => 'card', 'amount' => '59.80']], null, $seller);
        Carbon::setTestNow($yesterday->copy()->setTime(16, 0));
        $pos->cashMovement($session, 'out', '12.50', 'Achat de fournitures (piles)', $manager);
        Carbon::setTestNow($yesterday->copy()->setTime(18, 35));
        $pos->close($session, '177.30', 'RAS', $manager);

        // Session du jour : heures relatives à maintenant, pour garder un ordre chronologique avec les autres documents.
        Carbon::setTestNow();
        $now = now();
        Carbon::setTestNow($now->copy()->subMinutes(150));
        $today = $pos->open($register, '150', $manager);
        Carbon::setTestNow($now->copy()->subMinutes(110));
        $pos->checkout($today, [['product_id' => $sku('VTR-UNIV')->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => '19.90']], null, $seller, ['cash_given' => '20']);
        Carbon::setTestNow($now->copy()->subMinutes(70));
        $pos->checkout($today, [['product_id' => $nett->id, 'quantity' => 1]], [['method' => 'points', 'amount' => '45.00']], $c1, $seller); // payé en points
        Carbon::setTestNow($now->copy()->subMinutes(25));
        $pos->checkout($today, [['product_id' => $sku('CHG-USBC65')->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => '20'], ['method' => 'card', 'amount' => '19.90']], $c2, $seller, ['document' => 'invoice']);
        Carbon::setTestNow();

        $points->adjust($c3, 20, 'Geste commercial (retard de pièce)', $manager, $store->id);

        // Contrats.
        $year = now()->year;
        $ct = $contracts->create(['customer_id' => $c2->id, 'type' => 'maintenance', 'title' => 'Maintenance informatique — cabinet', 'description' => "Entretien préventif de 4 postes, mises à jour, sauvegardes.\nIntervention sur site sous 48 h.",
            'starts_on' => now()->subMonths(10)->toDateString(), 'duration_months' => 12, 'price' => '590', 'vat_code' => 'standard', 'included_minutes' => 600, 'auto_renew' => true, 'notice_days' => 30], $store, $manager);
        $contracts->invoice($ct, $manager);
        $contracts->addUsage($ct, 90, 'Visite trimestrielle et mises à jour', $manager, null, now()->subMonths(7)->toDateString());
        $contracts->addUsage($ct, 120, 'Remplacement du NAS de sauvegarde', $manager, null, now()->subMonths(3)->toDateString());
        $contracts->create(['customer_id' => $c3->id, 'type' => 'support', 'title' => 'Assistance à distance — 5 heures', 'starts_on' => now()->subMonths(11)->subDays(20)->toDateString(),
            'duration_months' => 12, 'price' => '249', 'vat_code' => 'standard', 'included_minutes' => 300, 'auto_renew' => false, 'notice_days' => 30], $store, $manager);
        $contracts->create(['customer_id' => $c1->id, 'type' => 'maintenance', 'title' => 'Entretien annuel PC et smartphone', 'starts_on' => "{$year}-01-01",
            'duration_months' => 12, 'price' => '89', 'vat_code' => 'standard', 'included_minutes' => 120, 'auto_renew' => true, 'notice_days' => 15], $store, $manager);

        // SMS (mode journal : aucun envoi réel) et avis Google.
        MessagingSettings::save(['provider' => 'log', 'sms_from' => 'Atelier', 'review_urls' => [$store->id => 'https://g.page/r/demo-atelier-bruxelles/review']]);
        $sent = $messages->send($c1, $store, "Bonjour {$c1->first_name}, votre appareil est prêt ! Atelier Bruxelles, Rue de la Loi 16.", 'manual', ['user' => $manager]);
        $sent2 = $messages->send($c2, $store, 'Bonjour, la pièce pour votre réparation est arrivée, intervention prévue demain.', 'manual', ['user' => $manager]);
        foreach ([$sent, $sent2] as $sms) {
            $messages->deliver($sms->fresh()); // mode journal : écrit dans le log, aucun envoi réel
        }

        // Rendez-vous : semaine en cours.
        $tz = $store->timezone ?: 'Europe/Brussels';
        // Jours d'ouverture à venir (aujourd'hui compris), d'après les plages configurées.
        $hours = AppointmentSettings::for($store)['hours'];
        $openDays = collect(range(0, 14))->map(fn ($i) => now($tz)->addDays($i))->filter(fn ($d) => ! empty($hours[$d->dayOfWeekIso]))->values();
        $at = fn (int $n, string $time) => Carbon::parse($openDays[$n]->toDateString().' '.$time, $tz)->utc()->toIso8601String();
        foreach ([
            [0, '14:00', 'Sophie Lambert', 'Diagnostic / devis', 'iPhone 14 — écran fissuré', 'online'],
            [0, '15:30', $c1->display_name, "Retrait d'un appareil", null, 'staff'],
            [1, '10:00', 'Marc Peeters', "Dépôt d'un appareil", 'PC portable Lenovo — ne démarre plus', 'online'],
            [2, '11:30', 'Nadia Benali', 'Récupération de données', 'Disque dur externe 2 To', 'online'],
            [3, '15:00', $c2->display_name, 'Conseil ou achat', 'Nouveau poste pour le cabinet', 'staff'],
        ] as $i => [$day, $time, $name, $reason, $device, $source]) {
            $appointments->book($store, ['starts_at' => $at($day, $time), 'name' => $name, 'email' => 'rdv'.$i.'@example.test', 'phone' => '0470 00 00 '.(10 + $i),
                'reason' => $reason, 'device' => $device, 'accepts_sms' => true], 'staff', $source === 'staff' ? $manager : null)
                ->forceFill(['source' => $source])->saveQuietly();
        }
    }
}
