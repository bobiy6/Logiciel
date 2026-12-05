<?php

namespace Database\Seeders;

use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\Product;
use App\Modules\Sales\Models\RepairPrice;
use App\Modules\Sales\Services\InvoiceService;
use App\Modules\Sales\Services\QuoteService;
use App\Modules\Workshop\Models\Customer;
use App\Modules\Workshop\Models\Ticket;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/** Données de démonstration des ventes : catalogue, grille de tarifs, devis, factures et paiements. */
class SalesDemoSeeder extends Seeder
{
    public function run(Store $store, QuoteService $quotes, InvoiceService $invoices, StockService $stock): void
    {
        $manager = User::query()->where('email', 'manager@demo.test')->firstOrFail();

        $catalogue = [
            ['goods', 'ECR-IP13', 'Écran OLED iPhone 13', 'Pièces détachées', 'Apple', 189, 72.5],
            ['goods', 'BAT-SGS22', 'Batterie Samsung Galaxy S22', 'Pièces détachées', 'Samsung', 59, 18.9],
            ['goods', 'SSD-1TB', 'SSD NVMe 1 To', 'Stockage', 'Samsung', 109, 64],
            ['goods', 'CHG-USBC65', 'Chargeur USB-C 65 W', 'Accessoires', 'Anker', 39.9, 17],
            ['goods', 'VTR-UNIV', 'Verre trempé (pose comprise)', 'Accessoires', null, 19.9, 2.4],
            ['service', 'MO-DIAG', 'Diagnostic', "Main-d'œuvre", null, 35, null],
            ['service', 'MO-HEURE', "Main-d'œuvre (heure)", "Main-d'œuvre", null, 60, null],
            ['service', 'MO-DATA', 'Récupération et transfert de données', "Main-d'œuvre", null, 49, null],
            ['service', 'MO-NETT', 'Nettoyage interne et pâte thermique', "Main-d'œuvre", null, 45, null],
        ];
        $products = [];
        foreach ($catalogue as [$type, $sku, $name, $category, $brand, $price, $cost]) {
            $products[$sku] = Product::create(['type' => $type, 'sku' => $sku, 'name' => $name, 'category' => $category, 'brand' => $brand,
                'price' => $price, 'vat_code' => 'standard', 'cost_price' => $cost, 'track_stock' => $type === 'goods']);
        }

        // Stock de départ (il y a deux mois), avant les ventes ci-dessous.
        Carbon::setTestNow(now()->subDays(60)->setTime(9, 0));
        foreach (['ECR-IP13' => 3, 'BAT-SGS22' => 2, 'SSD-1TB' => 5, 'CHG-USBC65' => 6, 'VTR-UNIV' => 25] as $sku => $qty) {
            $stock->move($products[$sku], $store, 'initial', $qty, ['unit_cost' => (string) $products[$sku]->cost_price, 'reference' => 'Stock initial', 'user' => $manager]);
        }
        Carbon::setTestNow();

        $grid = [
            ['smartphone', 'Apple', 'iPhone 13', 'Remplacement écran', 189, 45, 'ECR-IP13'],
            ['smartphone', 'Apple', 'iPhone 13', 'Remplacement batterie', 89, 30, null],
            ['smartphone', 'Apple', null, 'Remplacement connecteur de charge', 79, 40, null],
            ['smartphone', 'Samsung', 'Galaxy S22', 'Remplacement batterie', 79, 40, 'BAT-SGS22'],
            ['smartphone', 'Google', 'Pixel 7', 'Remplacement vitre arrière', 59, 30, null],
            ['tablet', 'Apple', 'iPad Air 4', 'Remplacement connecteur de charge', 95, 60, null],
            ['tablet', 'Apple', null, 'Remplacement batterie', 119, 60, null],
            ['laptop', 'Lenovo', null, 'Remplacement SSD + clonage', 169, 90, 'SSD-1TB'],
            ['console', 'Sony', 'PlayStation 5', 'Nettoyage + pâte thermique', 69, 60, 'MO-NETT'],
        ];
        $prices = [];
        foreach ($grid as [$type, $brand, $model, $label, $price, $minutes, $sku]) {
            $prices[] = RepairPrice::create(['device_type' => $type, 'brand' => $brand, 'model' => $model, 'label' => $label, 'price' => $price,
                'duration_minutes' => $minutes, 'product_id' => $sku ? $products[$sku]->id : null]);
        }

        $customer = fn (string $lastName) => Customer::query()->where('last_name', $lastName)->firstOrFail();
        $ticketOf = fn (Customer $c) => Ticket::query()->where('customer_id', $c->id)->latest('id')->firstOrFail();

        // Facture professionnelle émise il y a 40 jours (paiement à 30 jours) : en retard.
        $company = Customer::query()->where('company_name', 'Cabinet Dewitte SRL')->firstOrFail();
        $company->update(['legal_form' => 'SRL', 'company_number' => '0477.472.701', 'billing_email' => 'compta@cabinet-dewitte.example.be']);
        Carbon::setTestNow(now()->subDays(40)->setTime(10, 0));
        $b2b = $invoices->createDraft(['customer_id' => $company->id, 'title' => 'Maintenance parc informatique'], [
            ['product_id' => $products['MO-HEURE']->id, 'description' => "Main-d'œuvre sur site (mise à jour et sauvegardes)", 'quantity' => 3, 'unit_price' => '49.59', 'vat_code' => 'standard'],
            ['product_id' => $products['SSD-1TB']->id, 'description' => 'SSD NVMe 1 To', 'quantity' => 2, 'unit_price' => '90.08', 'vat_code' => 'standard'],
        ], $store, $manager);
        $invoices->issue($b2b, $manager);
        Carbon::setTestNow();

        // Pixel 7 restitué : facturé et payé en espèces.
        $claire = $customer('Martin');
        Carbon::setTestNow(now()->subDays(14)->setTime(16, 30));
        $inv = $invoices->issue($invoices->fromTicket($ticketOf($claire), $manager), $manager);
        $invoices->addPayment($inv, ['amount' => $inv->total_gross, 'method' => 'cash'], $manager);
        Carbon::setTestNow();

        // iPhone 13 : devis accepté au comptoir, acompte de 50 % facturé et payé par carte.
        $sophie = $customer('Dubois');
        Carbon::setTestNow(now()->subDays(5)->setTime(11, 0));
        $q = $quotes->fromRepairPrices($ticketOf($sophie), [$prices[0]->id], $manager);
        $q->forceFill(['status' => 'sent', 'sent_at' => now()])->save();
        $quotes->accept($q, 'Sophie Dubois', null, null, $manager);
        $deposit = $invoices->issue($invoices->fromQuote($q->fresh(), $manager, 50), $manager);
        $invoices->addPayment($deposit, ['amount' => $deposit->total_gross, 'method' => 'card'], $manager);
        Carbon::setTestNow();

        // Galaxy S22 prêt : facture émise, paiement partiel par virement.
        $julie = $customer('Peeters');
        $inv = $invoices->issue($invoices->fromTicket($ticketOf($julie), $manager), $manager);
        $invoices->addPayment($inv, ['amount' => '40.00', 'method' => 'transfer', 'reference' => 'Virement partiel'], $manager);

        // iPad Air : devis envoyé, en attente d'accord.
        $nadia = $customer('El Amrani');
        $q = $quotes->fromRepairPrices($ticketOf($nadia), [$prices[5]->id], $manager);
        $q->forceFill(['status' => 'sent', 'sent_at' => now()])->save();

        // PS5 : devis brouillon avec accessoire.
        $thomas = $customer('Janssens');
        $quotes->create(['customer_id' => $thomas->id, 'ticket_id' => $ticketOf($thomas)->id, 'title' => 'Entretien PlayStation 5'], [
            ['product_id' => $products['MO-NETT']->id, 'description' => 'Nettoyage interne et pâte thermique', 'quantity' => 1, 'unit_price' => '69', 'vat_code' => 'standard'],
            ['description' => 'Remplacement ventilateur (si nécessaire)', 'quantity' => 1, 'unit_price' => '35', 'vat_code' => 'standard', 'discount_percent' => 10],
        ], $store, $manager);

        // Facture comptoir brouillon (vente d'accessoires).
        $invoices->createDraft(['customer_id' => $customer('Benali')->id, 'title' => 'Vente comptoir'], [
            ['product_id' => $products['CHG-USBC65']->id, 'description' => 'Chargeur USB-C 65 W', 'quantity' => 1, 'unit_price' => '39.90', 'vat_code' => 'standard'],
        ], $store, $manager);
    }
}
