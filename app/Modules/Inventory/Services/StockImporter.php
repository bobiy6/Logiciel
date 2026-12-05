<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Sales\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Import du catalogue et du stock depuis un CSV (ancien logiciel, Excel).
 * Article reconnu par sa référence (ou son code-barres) : mis à jour ; sinon créé.
 * La quantité indiquée devient le stock du magasin courant (mouvement « stock initial » ou correction).
 */
class StockImporter
{
    public const COLUMNS = [
        'sku' => ['reference', 'référence', 'ref', 'réf', 'sku', 'code article', 'code'],
        'name' => ['nom', 'designation', 'désignation', 'libelle', 'libellé', 'article', 'name', 'produit'],
        'barcode' => ['code-barres', 'code barres', 'codebarre', 'ean', 'barcode', 'gtin'],
        'category' => ['categorie', 'catégorie', 'famille', 'category'],
        'brand' => ['marque', 'brand', 'fabricant'],
        'price' => ['prix', 'prix de vente', 'prix tvac', 'prix ttc', 'pv', 'price'],
        'cost_price' => ["prix d'achat", 'prix achat', 'pa', 'cout', 'coût', 'cost', 'prix d\'achat htva', 'prix d\'achat ht'],
        'quantity' => ['quantite', 'quantité', 'qte', 'qté', 'stock', 'quantity'],
        'min_quantity' => ['stock minimum', 'stock mini', 'seuil', 'minimum', 'min'],
        'location' => ['emplacement', 'location', 'rayon', 'etagere', 'étagère'],
        'supplier' => ['fournisseur', 'supplier'],
        'supplier_sku' => ['reference fournisseur', 'référence fournisseur', 'ref fournisseur', 'supplier_sku'],
    ];

    public function __construct(private readonly StockService $stock) {}

    /**
     * @return array{columns: array<int, string>, rows: list<array{line: int, data: array, status: string, message: ?string}>, counts: array{new: int, update: int, error: int}}
     */
    public function analyze(string $path): array
    {
        [$map, $records] = $this->read($path);
        $bySku = Product::query()->whereNotNull('sku')->pluck('id', 'sku')->mapWithKeys(fn ($id, $sku) => [mb_strtolower($sku) => $id])->all();
        $byBarcode = Product::query()->whereNotNull('barcode')->pluck('id', 'barcode')->all();

        $rows = [];
        $counts = ['new' => 0, 'update' => 0, 'error' => 0];
        $seen = [];
        foreach ($records as [$line, $data]) {
            $message = null;
            $existing = (isset($data['sku']) ? ($bySku[mb_strtolower($data['sku'])] ?? null) : null) ?? (isset($data['barcode']) ? ($byBarcode[$data['barcode']] ?? null) : null);
            foreach (['price', 'cost_price', 'quantity', 'min_quantity'] as $field) {
                if (isset($data[$field]) && ! is_numeric($data[$field])) {
                    $message = "Valeur numérique invalide pour « {$field} » : {$data[$field]}";
                }
            }
            if (! $existing && empty($data['name'])) {
                $message ??= 'Nom de l\'article manquant.';
            }
            $key = mb_strtolower($data['sku'] ?? $data['barcode'] ?? ('line'.$line));
            if (isset($seen[$key])) {
                $message ??= "Référence en double dans le fichier (ligne {$seen[$key]}).";
            }
            $seen[$key] = $line;

            $status = $message ? 'error' : ($existing ? 'update' : 'new');
            $counts[$status]++;
            $rows[] = ['line' => $line, 'data' => $data, 'status' => $status, 'message' => $message];
        }

        return ['columns' => $map, 'rows' => $rows, 'counts' => $counts];
    }

    /** @return array{new: int, update: int, error: int} */
    public function import(string $path, Store $store, User $user): array
    {
        $analysis = $this->analyze($path);
        $suppliers = Supplier::query()->pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtolower($name) => $id])->all();

        DB::transaction(function () use ($analysis, $store, $user, &$suppliers) {
            foreach ($analysis['rows'] as $row) {
                if ($row['status'] === 'error') {
                    continue;
                }
                $d = $row['data'];
                $supplierId = null;
                if (! empty($d['supplier'])) {
                    $supplierId = $suppliers[mb_strtolower($d['supplier'])] ??= Supplier::create(['name' => $d['supplier']])->id;
                }
                $attributes = array_filter([
                    'name' => $d['name'] ?? null, 'sku' => $d['sku'] ?? null, 'barcode' => $d['barcode'] ?? null,
                    'category' => $d['category'] ?? null, 'brand' => $d['brand'] ?? null,
                    'price' => isset($d['price']) ? (float) $d['price'] : null, 'cost_price' => isset($d['cost_price']) ? (float) $d['cost_price'] : null,
                    'supplier_id' => $supplierId, 'supplier_sku' => $d['supplier_sku'] ?? null,
                ], fn ($v) => $v !== null);

                $product = $row['status'] === 'update'
                    ? Product::query()->where(fn ($q) => $q->when($d['sku'] ?? null, fn ($q, $s) => $q->orWhereRaw('lower(sku) = ?', [mb_strtolower($s)]))->when($d['barcode'] ?? null, fn ($q, $b) => $q->orWhere('barcode', $b)))->first()
                    : null;
                if ($product) {
                    $product->update($attributes);
                } else {
                    $product = Product::create($attributes + ['type' => 'goods', 'track_stock' => true, 'price' => 0]);
                }

                $level = $this->stock->level($product, $store);
                $level->update(array_filter(['min_quantity' => $d['min_quantity'] ?? null, 'location' => $d['location'] ?? null], fn ($v) => $v !== null));
                if (isset($d['quantity']) && $product->track_stock) {
                    $delta = (float) $d['quantity'] - (float) $level->quantity;
                    $this->stock->move($product, $store, $row['status'] === 'new' ? 'initial' : 'adjustment', $delta, [
                        'unit_cost' => $row['status'] === 'new' && isset($d['cost_price']) ? (string) $d['cost_price'] : null,
                        'reference' => 'Import CSV', 'user' => $user,
                    ]);
                }
            }
        });

        return $analysis['counts'];
    }

    /** @return array{0: array<int, string>, 1: list<array{0: int, 1: array}>} */
    private function read(string $path): array
    {
        $content = file_get_contents($path);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $lines = preg_split("/\r\n|\n|\r/", trim($content));
        $first = $lines[0] ?? '';
        $delimiter = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';

        $map = [];
        foreach (array_map(fn ($h) => mb_strtolower(trim($h)), str_getcsv($first, $delimiter, '"', '')) as $index => $title) {
            foreach (self::COLUMNS as $field => $aliases) {
                if (in_array($title, $aliases, true) && ! in_array($field, $map, true)) {
                    $map[$index] = $field;
                }
            }
        }

        $records = [];
        foreach (array_slice($lines, 1) as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            $cells = str_getcsv($line, $delimiter, '"', '');
            $data = [];
            foreach ($map as $index => $field) {
                $value = trim((string) ($cells[$index] ?? ''));
                if (in_array($field, ['price', 'cost_price', 'quantity', 'min_quantity'], true)) {
                    $value = str_replace([' ', '€', ','], ['', '', '.'], $value);
                }
                $data[$field] = $value === '' ? null : $value;
            }
            if (array_filter($data, fn ($v) => $v !== null) === []) {
                continue; // ligne vide (séparateurs seuls)
            }
            $records[] = [$i + 2, $data];
        }

        return [$map, $records];
    }
}
