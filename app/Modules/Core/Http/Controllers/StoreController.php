<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Countries\CountryRegistry;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Inertia\Inertia;
use Inertia\Response;

class StoreController extends Controller
{
    public function __construct(private readonly CountryRegistry $countries) {}

    public function index(): Response
    {
        return Inertia::render('Core/Stores/Index', [
            'stores' => Store::query()->withTrashed()->orderBy('name')
                ->get(['id', 'code', 'name', 'country_code', 'street', 'postal_code', 'city', 'email', 'phone', 'vat_number', 'is_active', 'deleted_at']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Core/Stores/Form', ['store' => null, 'countries' => $this->countries->options()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $pack = $this->countries->get($data['country_code']);

        Store::create($data + [
            'locale' => $pack->defaultLocale(),
            'timezone' => $pack->defaultTimezone(),
            'currency' => $pack->currency(),
        ]);

        return redirect()->route('stores.index')->with('success', 'Magasin créé.');
    }

    public function edit(Store $store): Response
    {
        return Inertia::render('Core/Stores/Form', [
            'store' => $store->only([
                'id', 'code', 'name', 'country_code', 'legal_name', 'legal_form', 'company_number', 'vat_number',
                'vat_subject', 'email', 'phone', 'website', 'street', 'postal_code', 'city', 'legal', 'is_active',
            ]),
            'countries' => $this->countries->options(),
        ]);
    }

    public function update(Request $request, Store $store): RedirectResponse
    {
        $data = $this->validated($request, $store);
        unset($data['country_code']);

        $store->update($data);

        return redirect()->route('stores.index')->with('success', 'Magasin mis à jour.');
    }

    /** Archivage (suppression logique) : les documents émis doivent rester rattachés au magasin. */
    public function destroy(Store $store): RedirectResponse
    {
        if (Store::where('is_active', true)->whereKeyNot($store->id)->doesntExist()) {
            return back()->with('error', 'Impossible d\'archiver le dernier magasin actif.');
        }

        $store->update(['is_active' => false]);
        $store->delete();

        return redirect()->route('stores.index')->with('success', 'Magasin archivé.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Store $store): array
    {
        $country = $store?->country_code ?? strtoupper((string) $request->input('country_code'));
        $pack = $this->countries->has($country) ? $this->countries->get($country) : null;

        $rules = [
            'code' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9-]+$/',
                Rule::unique('stores', 'code')->where('organization_id', app(TenantContext::class)->organizationId())->ignore($store?->id)],
            'name' => ['required', 'string', 'max:255'],
            'country_code' => $store ? ['nullable'] : ['required', Rule::in($this->countries->codes())],
            'legal_name' => ['required', 'string', 'max:255'],
            'legal_form' => ['nullable', 'string', 'max:60'],
            'company_number' => ['required', 'string', 'max:30'],
            'vat_number' => ['nullable', 'string', 'max:20'],
            'vat_subject' => ['boolean'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'url', 'max:255'],
            'street' => ['required', 'string', 'max:255'],
            'postal_code' => ['required', 'string', 'max:20'],
            'city' => ['required', 'string', 'max:255'],
            'is_active' => ['boolean'],
            'legal' => ['array'],
        ];

        foreach ($pack?->storeLegalFields() ?? [] as $field) {
            $rules['legal.'.$field['key']] = $field['rules'];
        }

        $request->merge(['code' => strtoupper((string) $request->input('code'))]);

        $validator = validator($request->all(), $rules, [], [
            'company_number' => $pack?->companyNumberLabel() ?? 'numéro d\'entreprise',
        ]);

        $validator->after(function (Validator $v) use ($request, $pack) {
            if (! $pack) {
                return;
            }
            if ($request->filled('company_number') && ! $pack->isValidCompanyNumber($request->input('company_number'))) {
                $v->errors()->add('company_number', $pack->companyNumberLabel().' invalide.');
            }
            if ($request->filled('vat_number') && ! $pack->isValidVatNumber($request->input('vat_number'))) {
                $v->errors()->add('vat_number', 'Numéro de TVA invalide pour ce pays.');
            }
        });

        $data = $validator->validate();

        if ($pack) {
            $data['company_number'] = $pack->normalizeCompanyNumber($data['company_number']);
            $data['vat_number'] = ! empty($data['vat_number'])
                ? $pack->normalizeVatNumber($data['vat_number'])
                : (($data['vat_subject'] ?? true) ? $pack->vatNumberFromCompanyNumber($data['company_number']) : null);
            $allowed = array_column($pack->storeLegalFields(), 'key');
            $data['legal'] = array_intersect_key($data['legal'] ?? [], array_flip($allowed));
        }

        return $data;
    }
}
