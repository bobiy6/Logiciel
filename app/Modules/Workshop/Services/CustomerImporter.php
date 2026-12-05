<?php

namespace App\Modules\Workshop\Services;

use App\Modules\Workshop\Models\Customer;
use Illuminate\Support\Facades\DB;

/**
 * Import de clients depuis un fichier CSV (export d'un ancien logiciel ou d'Excel).
 * Colonnes reconnues par leur titre (français ou anglais), séparateur ; ou , détecté,
 * encodage UTF-8 ou Windows-1252. Les doublons (même e-mail ou même téléphone) sont ignorés.
 */
class CustomerImporter
{
    public const COLUMNS = [
        'first_name' => ['prenom', 'prénom', 'first_name', 'firstname', 'first name'],
        'last_name' => ['nom', 'last_name', 'lastname', 'last name', 'nom de famille'],
        'company_name' => ['societe', 'société', 'entreprise', 'company', 'company_name', 'raison sociale'],
        'vat_number' => ['tva', 'numero de tva', 'numéro de tva', 'vat', 'vat_number'],
        'email' => ['email', 'e-mail', 'mail', 'courriel', 'adresse e-mail'],
        'phone' => ['telephone', 'téléphone', 'tel', 'tél', 'phone', 'fixe'],
        'mobile' => ['gsm', 'mobile', 'portable', 'cellulaire'],
        'street' => ['adresse', 'rue', 'street', 'address'],
        'postal_code' => ['code postal', 'cp', 'postal_code', 'zip', 'code_postal'],
        'city' => ['ville', 'localite', 'localité', 'commune', 'city'],
        'country_code' => ['pays', 'country', 'country_code'],
        'notes' => ['notes', 'remarques', 'commentaire', 'commentaires'],
    ];

    /**
     * @return array{columns: array<string, string>, rows: list<array{line: int, data: array, status: string, message: ?string}>, counts: array{new: int, duplicate: int, error: int}}
     */
    public function analyze(string $path): array
    {
        $content = file_get_contents($path);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $lines = preg_split("/\r\n|\n|\r/", trim($content));
        $first = $lines[0] ?? '';
        $delimiter = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';

        $header = array_map(fn ($h) => mb_strtolower(trim($h)), str_getcsv($first, $delimiter, '"', ''));
        $map = [];
        foreach ($header as $index => $title) {
            foreach (self::COLUMNS as $field => $aliases) {
                if (in_array($title, $aliases, true) && ! in_array($field, $map, true)) {
                    $map[$index] = $field;
                }
            }
        }

        $existingEmails = Customer::query()->whereNotNull('email')->pluck('email')->flip()->all();
        $existingPhones = Customer::query()->whereNotNull('phone_normalized')->pluck('phone_normalized')->flip()->all();

        $rows = [];
        $counts = ['new' => 0, 'duplicate' => 0, 'error' => 0];
        foreach (array_slice($lines, 1) as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            $cells = str_getcsv($line, $delimiter, '"', '');
            $data = [];
            foreach ($map as $index => $field) {
                $value = trim((string) ($cells[$index] ?? ''));
                $data[$field] = $value === '' ? null : $value;
            }
            if (isset($data['country_code'])) {
                $data['country_code'] = $this->country($data['country_code']);
            }
            if (isset($data['email'])) {
                $data['email'] = mb_strtolower($data['email']);
            }

            [$status, $message] = $this->check($data, $existingEmails, $existingPhones);
            $counts[$status]++;
            if ($status === 'new') {
                if (! empty($data['email'])) {
                    $existingEmails[$data['email']] = true;
                }
                if ($phone = Customer::normalizePhone($data['phone'] ?? $data['mobile'] ?? null)) {
                    $existingPhones[$phone] = true;
                }
            }
            $rows[] = ['line' => $i + 2, 'data' => $data, 'status' => $status, 'message' => $message];
        }

        return ['columns' => array_combine(array_map(fn ($i) => $header[$i], array_keys($map)), array_values($map)) ?: [], 'rows' => $rows, 'counts' => $counts];
    }

    /** Importe les lignes « new ». */
    public function import(string $path): array
    {
        $result = $this->analyze($path);

        DB::transaction(function () use ($result) {
            foreach ($result['rows'] as $row) {
                if ($row['status'] !== 'new') {
                    continue;
                }
                $data = $row['data'];
                Customer::create($data + [
                    'type' => ! empty($data['company_name']) && empty($data['last_name']) ? 'company' : 'individual',
                    'source' => 'import',
                ]);
            }
        });

        return $result['counts'];
    }

    private function check(array $data, array $emails, array $phones): array
    {
        if (empty($data['last_name']) && empty($data['first_name']) && empty($data['company_name'])) {
            return ['error', 'Nom ou société manquant'];
        }
        if (! empty($data['email']) && ! filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            return ['error', 'E-mail invalide'];
        }
        if (! empty($data['email']) && isset($emails[$data['email']])) {
            return ['duplicate', 'Même e-mail qu\'un client existant'];
        }
        $phone = Customer::normalizePhone($data['phone'] ?? $data['mobile'] ?? null);
        if ($phone && isset($phones[$phone])) {
            return ['duplicate', 'Même téléphone qu\'un client existant'];
        }

        return ['new', null];
    }

    private function country(string $value): ?string
    {
        $v = mb_strtolower(trim($value));

        return match (true) {
            in_array($v, ['be', 'bel', 'belgique', 'belgium', 'belgië'], true) => 'BE',
            in_array($v, ['fr', 'fra', 'france'], true) => 'FR',
            in_array($v, ['lu', 'lux', 'luxembourg'], true) => 'LU',
            in_array($v, ['nl', 'pays-bas', 'nederland'], true) => 'NL',
            strlen($v) === 2 => strtoupper($v),
            default => null,
        };
    }
}
