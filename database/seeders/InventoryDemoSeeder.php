<?php

namespace Database\Seeders;

use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Inventory\Models\TicketPart;
use App\Modules\Inventory\Services\BuybackService;
use App\Modules\Inventory\Services\PurchaseService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\Product;
use App\Modules\Sales\Services\InvoiceService;
use App\Modules\Workshop\Models\Customer;
use App\Modules\Workshop\Models\Ticket;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/** Données de démonstration du stock : fournisseurs, seuils, commandes, pièces réservées, rachats d'occasion. */
class InventoryDemoSeeder extends Seeder
{
    public function run(Store $store, StockService $stock, PurchaseService $purchases, BuybackService $buybacks, InvoiceService $invoices): void
    {
        $manager = User::query()->where('email', 'manager@demo.test')->firstOrFail();
        $tech = User::query()->where('email', 'tech@demo.test')->first() ?? $manager;

        $mpe = Supplier::create(['name' => 'Mobile Parts Europe', 'contact_name' => 'Service commercial', 'email' => 'orders@mobileparts.example.eu',
            'phone' => '+32 3 123 45 67', 'website' => 'https://mobileparts.example.eu', 'city' => 'Anvers', 'postal_code' => '2000', 'street' => 'Noorderlaan 120',
            'country_code' => 'BE', 'customer_account' => 'C-10442', 'lead_time_days' => 2, 'payment_terms_days' => 30]);
        $distri = Supplier::create(['name' => 'Distri-Info Benelux', 'contact_name' => 'Kevin Maes', 'email' => 'kevin@distri-info.example.be',
            'phone' => '+32 2 555 12 12', 'city' => 'Zaventem', 'postal_code' => '1930', 'country_code' => 'BE', 'customer_account' => 'ATL-0087', 'lead_time_days' => 3]);
        $acc = Supplier::create(['name' => 'Accessoires Pro', 'email' => 'pro@accessoires.example.fr', 'city' => 'Lille', 'postal_code' => '59000',
            'country_code' => 'FR', 'lead_time_days' => 5]);

        $sku = fn (string $s) => Product::query()->where('sku', $s)->firstOrFail();
        foreach (['ECR-IP13' => [$mpe, 'MPE-OLED-IP13', 2, 'Tiroir A1'], 'BAT-SGS22' => [$mpe, 'MPE-BAT-S22', 2, 'Tiroir A2'],
            'SSD-1TB' => [$distri, 'DI-990PRO-1T', 2, 'Armoire B'], 'CHG-USBC65' => [$acc, 'AP-GAN65', 3, 'Vitrine'], 'VTR-UNIV' => [$acc, 'AP-VT-UNI', 10, 'Comptoir']] as $code => [$supplier, $ref, $min, $location]) {
            $p = $sku($code);
            $p->update(['supplier_id' => $supplier->id, 'supplier_sku' => $ref]);
            $stock->level($p, $store, false)->update(['min_quantity' => $min, 'location' => $location]);
        }

        // Nouvelles références de pièces.
        Carbon::setTestNow(now()->subDays(45)->setTime(9, 0));
        $parts = [];
        foreach ([
            ['ECR-IP11', 'Écran LCD iPhone 11', 'Apple', 99, 31.5, $mpe, 'MPE-LCD-IP11', 1, 2, 'Tiroir A1'],
            ['BAT-IP12', 'Batterie iPhone 12', 'Apple', 69, 16.8, $mpe, 'MPE-BAT-IP12', 1, 3, 'Tiroir A2'],
            ['CON-IPADA4', 'Connecteur de charge iPad Air 4', 'Apple', 45, 12.2, $mpe, 'MPE-DOCK-IPA4', 0, 1, 'Tiroir A3'],
            ['ALIM-HP180', 'Alimentation HP 180 W (Pavilion)', 'HP', 79, 38, $distri, 'DI-HP-L05757', 0, null, 'Armoire B'],
            ['PATE-MX4', 'Pâte thermique Arctic MX-4', 'Arctic', 9.9, 3.1, $distri, 'DI-MX4-4G', 8, 3, 'Établi'],
            ['CBL-LGT1', 'Câble USB-C vers Lightning 1 m', 'Anker', 19.9, 6.5, $acc, 'AP-LGT-1M', 12, 4, 'Vitrine'],
        ] as [$code, $name, $brand, $price, $cost, $supplier, $ref, $qty, $min, $location]) {
            $p = Product::create(['type' => 'goods', 'sku' => $code, 'name' => $name, 'brand' => $brand, 'category' => $price > 20 ? 'Pièces détachées' : 'Accessoires',
                'price' => $price, 'cost_price' => $cost, 'vat_code' => 'standard', 'track_stock' => true, 'supplier_id' => $supplier->id, 'supplier_sku' => $ref]);
            $stock->level($p, $store, false)->update(['min_quantity' => $min, 'location' => $location]);
            $stock->move($p, $store, 'initial', $qty, ['unit_cost' => (string) $cost, 'reference' => 'Stock initial', 'user' => $manager]);
            $parts[$code] = $p;
        }
        Carbon::setTestNow();

        // Commande reçue entièrement il y a trois semaines.
        Carbon::setTestNow(now()->subDays(23)->setTime(10, 30));
        $o1 = $purchases->create(['supplier_id' => $acc->id, 'supplier_reference' => 'AP-2026-3381'], [
            ['product_id' => $sku('CHG-USBC65')->id, 'quantity' => 4, 'unit_cost' => '17.00'],
            ['product_id' => $parts['CBL-LGT1']->id, 'quantity' => 10, 'unit_cost' => '6.50'],
        ], $store, $manager);
        $purchases->markOrdered($o1, $manager);
        Carbon::setTestNow(now()->addDays(5)->setTime(14, 0));
        $purchases->receive($o1, $o1->lines->mapWithKeys(fn ($l) => [$l->id => $l->quantity])->all(), 'BL-77812', $manager);
        Carbon::setTestNow();

        // Commande en retard, reçue en partie (batteries arrivées, écrans toujours attendus).
        Carbon::setTestNow(now()->subDays(6)->setTime(11, 0));
        $o2 = $purchases->create(['supplier_id' => $mpe->id, 'supplier_reference' => 'WEB-558120'], [
            ['product_id' => $parts['BAT-IP12']->id, 'quantity' => 5, 'unit_cost' => '16.20'],
            ['product_id' => $parts['ECR-IP11']->id, 'quantity' => 3, 'unit_cost' => '30.90'],
        ], $store, $manager);
        $purchases->markOrdered($o2, $manager);
        Carbon::setTestNow(now()->addDays(2)->setTime(15, 20));
        $o2->load('lines');
        $purchases->receive($o2, [$o2->lines[0]->id => 5], 'BL-44190', $tech);
        Carbon::setTestNow();

        // Pièces des tickets : écran réservé pour l'iPhone 13, alimentation à commander pour le PC HP.
        $ticketOf = fn (string $lastName) => Ticket::query()->whereHas('customer', fn ($q) => $q->where('last_name', $lastName))->latest('id')->firstOrFail();
        $stock->addPart($ticketOf('Dubois'), $sku('ECR-IP13'), 1, $tech);
        $marc = $ticketOf('Lambert');
        Carbon::setTestNow(now()->subDays(1)->setTime(16, 0));
        $part = $stock->addPart($marc, $parts['ALIM-HP180'], 1, $tech);
        $order = $purchases->orderParts(TicketPart::whereKey($part->id)->get(), $store, $tech)->first();
        $purchases->markOrdered($order, $manager);
        Carbon::setTestNow();
        $stock->addPart($ticketOf('El Amrani'), $parts['CON-IPADA4'], 1, $tech);

        // Rachats d'occasion : un MacBook déjà revendu (facture sous le régime de la marge), un iPhone en vitrine.
        Carbon::setTestNow(now()->subDays(12)->setTime(15, 10));
        $mac = $buybacks->create([
            'seller_name' => 'Laurent Michel', 'seller_address' => 'Avenue Louise 210, 1050 Ixelles', 'seller_birth_date' => '1987-03-14',
            'id_type' => 'id_card', 'id_number' => '592-1234567-89', 'id_expires_at' => now()->addYears(4)->toDateString(),
            'device_type' => 'laptop', 'brand' => 'Apple', 'model' => 'MacBook Air M1', 'serial_number' => 'FVFDK1Q2Q6L4',
            'description' => '13 pouces, 8 Go, 256 Go, gris sidéral, 212 cycles de batterie', 'condition' => 'good', 'accessories' => 'Chargeur d\'origine',
            'purchase_price' => 380, 'resale_price' => 549, 'payment_method' => 'transfer',
        ], $store, $manager, $this->signature());
        Carbon::setTestNow(); // facture émise aujourd'hui : la numérotation suit l'ordre chronologique
        $buyer = Customer::query()->where('last_name', 'Benali')->firstOrFail();
        $invoice = $invoices->createDraft(['customer_id' => $buyer->id, 'title' => 'Vente MacBook Air reconditionné'], [
            ['product_id' => $mac->product_id, 'description' => $mac->product->name, 'quantity' => 1, 'unit_price' => '549', 'vat_code' => 'standard'],
            ['product_id' => $parts['CBL-LGT1']->id, 'description' => 'Câble USB-C vers Lightning 1 m', 'quantity' => 1, 'unit_price' => '19.90', 'vat_code' => 'standard'],
        ], $store, $manager);
        $invoice = $invoices->issue($invoice, $manager);
        $invoices->addPayment($invoice, ['amount' => $invoice->total_gross, 'method' => 'card'], $manager);
        Carbon::setTestNow();

        Carbon::setTestNow(now()->subDays(3)->setTime(11, 25));
        $buybacks->create([
            'seller_name' => 'Emma Vandenberghe', 'seller_address' => 'Chaussée de Wavre 45, 1040 Etterbeek', 'seller_birth_date' => '1999-11-02',
            'id_type' => 'id_card', 'id_number' => '600-7654321-12', 'id_expires_at' => now()->addYears(7)->toDateString(),
            'device_type' => 'smartphone', 'brand' => 'Apple', 'model' => 'iPhone 12', 'imei' => '353048112233445', 'serial_number' => 'G0NDQ1ABCD12',
            'description' => '128 Go, bleu, batterie 86 %, micro-rayures sur l\'écran', 'condition' => 'fair', 'accessories' => 'Boîte',
            'purchase_price' => 190, 'resale_price' => 329, 'payment_method' => 'transfer',
        ], $store, $manager, $this->signature());
        Carbon::setTestNow();

    }

    /** Signature manuscrite factice (PNG) pour la démonstration. */
    private function signature(): string
    {
        $img = imagecreatetruecolor(360, 120);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 255, 255, 255, 127));
        $ink = imagecolorallocate($img, 15, 23, 42);
        imagesetthickness($img, 3);
        $prev = null;
        for ($x = 20; $x <= 330; $x += 6) {
            $y = (int) (60 + 28 * sin($x / 18) * cos($x / 47));
            if ($prev) {
                imageline($img, $prev[0], $prev[1], $x, $y, $ink);
            }
            $prev = [$x, $y];
        }
        ob_start();
        imagepng($img);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }
}
