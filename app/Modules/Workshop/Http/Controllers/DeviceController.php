<?php

namespace App\Modules\Workshop\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Workshop\Models\Customer;
use App\Modules\Workshop\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DeviceController extends Controller
{
    /** Recherche d'un appareil par numéro de série, IMEI, marque ou modèle. */
    public function index(Request $request): Response
    {
        $term = trim($request->string('search')->toString());
        $devices = $term === '' ? null : Device::query()
            ->where(function ($q) use ($term) {
                $like = '%'.mb_strtolower($term).'%';
                $q->identifier($term)->orWhereRaw("lower(coalesce(brand,'') || ' ' || coalesce(model,'')) like ?", [$like]);
            })
            ->with('customer:id,type,first_name,last_name,company_name')
            ->withCount('tickets')->latest()->limit(50)->get()
            ->map(fn (Device $d) => CustomerController::deviceSummary($d) + ['customer' => ['id' => $d->customer->id, 'display_name' => $d->customer->display_name], 'tickets_count' => $d->tickets_count]);

        return Inertia::render('Workshop/Devices/Index', ['devices' => $devices, 'filters' => ['search' => $term]]);
    }

    public function show(Device $device): Response
    {
        return Inertia::render('Workshop/Devices/Show', [
            'device' => CustomerController::deviceSummary($device) + ['customer' => ['id' => $device->customer->id, 'display_name' => $device->customer->display_name]],
            'tickets' => $device->tickets()->with(['status:id,name,color', 'assignee:id,name'])->latest()
                ->get(['id', 'number', 'status_id', 'assigned_to', 'problem', 'diagnosis', 'created_at', 'closed_at', 'warranty_until', 'is_warranty']),
            'deviceTypes' => Device::TYPES,
        ]);
    }

    public function store(Request $request, Customer $customer): RedirectResponse|JsonResponse
    {
        $device = $customer->devices()->create($this->validated($request));

        if ($request->wantsJson()) {
            return response()->json(CustomerController::deviceSummary($device));
        }

        return back()->with('success', 'Appareil ajouté.');
    }

    public function update(Request $request, Device $device): RedirectResponse
    {
        $device->update($this->validated($request));

        return back()->with('success', 'Appareil mis à jour.');
    }

    public function destroy(Device $device): RedirectResponse
    {
        if ($device->tickets()->exists()) {
            throw ValidationException::withMessages(['device' => 'Cet appareil a un historique de réparations : il ne peut pas être supprimé.']);
        }
        $customer = $device->customer_id;
        $device->delete();

        return redirect()->route('customers.show', $customer)->with('success', 'Appareil supprimé.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Device::TYPES))],
            'brand' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:150'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'imei' => ['nullable', 'string', 'max:20', 'regex:/^[\d\s-]{14,20}$/'],
            'color' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['imei.regex' => "L'IMEI doit contenir 15 chiffres."]);

        if (! empty($data['imei']) && ! self::validImei(preg_replace('/\D+/', '', $data['imei']))) {
            throw ValidationException::withMessages(['imei' => "Cet IMEI n'est pas valide (clé de contrôle)."]);
        }

        return $data;
    }

    /** Contrôle de Luhn sur 15 chiffres. */
    public static function validImei(string $imei): bool
    {
        if (strlen($imei) !== 15) {
            return strlen($imei) === 16; // IMEISV : pas de clé de contrôle
        }
        $sum = 0;
        for ($i = 0; $i < 15; $i++) {
            $d = (int) $imei[$i];
            if ($i % 2 === 1) {
                $d *= 2;
                $d = $d > 9 ? $d - 9 : $d;
            }
            $sum += $d;
        }

        return $sum % 10 === 0;
    }
}
