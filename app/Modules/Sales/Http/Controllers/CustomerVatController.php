<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Services\ViesClient;
use App\Modules\Workshop\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Vérification d'un numéro de TVA via VIES (Commission européenne). */
class CustomerVatController extends Controller
{
    public function check(Request $request, ViesClient $vies): JsonResponse
    {
        $data = $request->validate(['vat_number' => ['required', 'string', 'max:20'], 'customer_id' => ['nullable', 'integer']]);
        $result = $vies->check($data['vat_number']);

        if ($result === null) {
            return response()->json(['message' => 'Le service VIES de la Commission européenne ne répond pas. Réessayez plus tard.'], 503);
        }

        if ($result['valid'] && ! empty($data['customer_id']) && $request->user()->can('customers.update')) {
            $customer = Customer::find($data['customer_id']);
            $customer?->forceFill(['vat_checked_at' => now(), 'vat_check_name' => $result['name']])->save();
        }

        return response()->json($result);
    }
}
