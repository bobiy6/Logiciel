<?php

namespace App\Modules\Sales\Services;

use App\Modules\Core\Models\Store;
use App\Modules\Sales\Notifications\CustomerDocumentMessage;
use App\Modules\Workshop\Models\Customer;
use Illuminate\Support\Facades\Notification;

class CustomerMailer
{
    /** Envoie un e-mail lié à un document. Renvoie false si le client n'a pas d'adresse ou refuse les e-mails. */
    public static function send(Customer $customer, Store $store, array $data): bool
    {
        $email = $customer->billing_email ?: $customer->email;
        if (! $email || ! $customer->accepts_email) {
            return false;
        }

        Notification::route('mail', [$email => $customer->display_name])->notify(new CustomerDocumentMessage($data + [
            'greeting' => 'Bonjour '.($customer->type === 'company' ? '' : ($customer->first_name ?: $customer->display_name)).',',
            'action_label' => null, 'action_url' => null, 'attachment_path' => null, 'attachment_name' => null,
            'store_name' => $store->name, 'store_phone' => $store->phone, 'store_email' => $store->email,
        ]));

        return true;
    }
}
