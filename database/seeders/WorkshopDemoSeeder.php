<?php

namespace Database\Seeders;

use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Workshop\Models\Customer;
use App\Modules\Workshop\Models\TicketStatus;
use App\Modules\Workshop\Services\TicketService;
use App\Modules\Workshop\Support\ChecklistRegistry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Clients, appareils et tickets de démonstration (à appeler dans le contexte d'une organisation).
 */
class WorkshopDemoSeeder extends Seeder
{
    public function run(Store $store, TicketService $tickets): void
    {
        $manager = User::query()->where('email', 'manager@demo.test')->first();
        $tech = User::query()->where('email', 'tech@demo.test')->first() ?? $manager;
        $status = fn (string $name) => TicketStatus::query()->where('name', $name)->first();

        $data = [
            ['Sophie', 'Dubois', '0475 12 34 56', 'sophie.dubois@example.be', 'smartphone', 'Apple', 'iPhone 13', 'F2LXK0QJPLJM', '356938035643809', 'Écran fissuré suite à une chute, tactile ne répond plus en bas.', 'En réparation', 'pin', '1834', 129, 6, 2],
            ['Karim', 'Benali', '0486 98 76 54', 'k.benali@example.be', 'laptop', 'Lenovo', 'ThinkPad T14', 'PF3ABC12', null, 'Très lent au démarrage, bruit du ventilateur. Le client veut garder ses données.', 'En diagnostic', 'password', 'Karim2024!', null, 3, 0],
            ['Julie', 'Peeters', '0498 11 22 33', 'julie.peeters@example.be', 'smartphone', 'Samsung', 'Galaxy S22', 'R5CT20ABCDE', '352094091234567', 'Batterie se décharge en 3 heures.', 'Prêt à récupérer', 'pattern', '1-4-7-8-9', 79, 1, -1],
            ['Marc', 'Lambert', '02 512 34 56', null, 'desktop', 'HP', 'Pavilion TP01', 'CZC1234XYZ', null, 'Ne démarre plus, voyant orange clignote.', 'En attente de pièces', 'none', null, 189, 8, 6],
            ['Nadia', 'El Amrani', '0477 55 66 77', 'nadia.elamrani@example.be', 'tablet', 'Apple', 'iPad Air 4', 'DMPXK2ABCD', '353273110123456', 'Connecteur de charge défectueux.', "En attente d'accord du client", 'pin', '0000', 95, 4, 3],
            ['Thomas', 'Janssens', '0470 44 33 22', 'thomas.j@example.be', 'console', 'Sony', 'PlayStation 5', 'AJ123456789', null, 'Surchauffe et s\'éteint après 20 minutes de jeu.', 'Nouveau', 'none', null, 69, 0, 5],
            ['Claire', 'Martin', '0495 10 20 30', 'claire.martin@example.be', 'smartphone', 'Google', 'Pixel 7', '29031FDH200ABC', '358240051111110', 'Remplacement de la vitre arrière.', 'Restitué', 'none', null, 59, 20, -14],
        ];

        $company = Customer::create(['type' => 'company', 'company_name' => 'Cabinet Dewitte SRL', 'first_name' => 'Pierre', 'last_name' => 'Dewitte',
            'vat_number' => 'BE0477472701', 'email' => 'it@cabinet-dewitte.example.be', 'phone' => '02 640 11 22', 'street' => 'Avenue Louise 250',
            'postal_code' => '1050', 'city' => 'Bruxelles', 'country_code' => 'BE', 'notes' => 'Client professionnel : facturer au nom de la société, paiement à 30 jours.']);
        $company->devices()->create(['type' => 'laptop', 'brand' => 'Dell', 'model' => 'Latitude 5440', 'serial_number' => '7KQ9XY3']);

        foreach ($data as $i => [$first, $last, $phone, $email, $type, $brand, $model, $serial, $imei, $problem, $statusName, $unlockType, $code, $price, $ageDays, $dueIn]) {
            $customer = Customer::create(['first_name' => $first, 'last_name' => $last, 'phone' => $phone, 'email' => $email,
                'street' => 'Rue de la Station '.($i + 3), 'postal_code' => '1000', 'city' => 'Bruxelles', 'country_code' => 'BE',
                'accepts_email' => (bool) $email, 'source' => 'manual']);
            $device = $customer->devices()->create(compact('type', 'brand', 'model') + ['serial_number' => $serial, 'imei' => $imei]);

            Carbon::setTestNow(now()->subDays($ageDays)->setTime(9 + $i, 15));
            $checklist = ChecklistRegistry::blank($type);
            $checklist[0]['state'] = $i === 0 ? 'ko' : 'ok';
            if ($i === 0) {
                $checklist[0]['note'] = 'Fissure en diagonale, coin inférieur gauche';
            }
            $ticket = $tickets->create([
                'customer_id' => $customer->id, 'device_id' => $device->id, 'problem' => $problem, 'checklist' => $checklist,
                'unlock_type' => $unlockType, 'unlock_code' => $code, 'estimated_price' => $price, 'priority' => $i === 3 ? 'high' : 'normal',
                'due_at' => now()->addDays($ageDays + $dueIn)->toDateString(), 'assigned_to' => $i % 2 ? $manager?->id : $tech?->id,
                'accessories' => $type === 'laptop' ? 'Chargeur' : ($type === 'smartphone' ? 'Coque' : null),
                'deposit_amount' => $price > 100 ? 50 : null,
            ], $store, $manager);
            Carbon::setTestNow();

            if ($statusName === 'Restitué') {
                $tickets->changeStatus($ticket, $status('En réparation'), $tech);
                $tickets->changeStatus($ticket, $status('Prêt à récupérer'), $tech, false);
                $tickets->pickup($ticket->fresh(), null, $manager);
            } elseif ($statusName !== 'Nouveau') {
                $tickets->changeStatus($ticket, $status($statusName), $tech, false);
            }

            if ($i === 0) {
                $ticket->update(['diagnosis' => 'Dalle OLED et vitre à remplacer. Châssis intact, Face ID fonctionnel.']);
                $ticket->notes()->create(['type' => 'internal', 'body' => 'Pièce en stock (réf. écran OLED iP13). Prévoir 45 min.', 'user_id' => $tech?->id, 'author_name' => $tech?->name]);
                $ticket->notes()->create(['type' => 'to_customer', 'body' => 'Bonjour, la pièce est arrivée, la réparation est en cours. Votre téléphone sera prêt demain.', 'user_id' => $manager?->id, 'author_name' => $manager?->name, 'emailed_at' => now()]);
                $ticket->notes()->create(['type' => 'from_customer', 'body' => 'Merci beaucoup ! Je passerai demain après 17 h.', 'author_name' => $customer->display_name]);
                $ticket->timeEntries()->create(['user_id' => $tech->id, 'started_at' => now()->subMinutes(40), 'ended_at' => now()->subMinutes(5)]);
            }
            if ($i === 4) {
                $ticket->notes()->create(['type' => 'to_customer', 'body' => 'Diagnostic : connecteur de charge oxydé. Remplacement : 95 € TTC. Merci de nous confirmer votre accord.', 'user_id' => $manager?->id, 'author_name' => $manager?->name, 'emailed_at' => now()]);
            }
        }
    }
}
