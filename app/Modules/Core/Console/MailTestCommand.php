<?php

namespace App\Modules\Core\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

class MailTestCommand extends Command
{
    protected $signature = 'atelier:mail-test {email : Destinataire}';

    protected $description = 'Envoie un e-mail de test pour vérifier la configuration SMTP.';

    public function handle(): int
    {
        try {
            Mail::raw(
                "Bonjour,\n\nCet e-mail confirme que l'envoi d'e-mails de ".config('app.name')." fonctionne.\n\nAdresse du logiciel : ".config('app.url'),
                fn ($m) => $m->to($this->argument('email'))->subject(config('app.name').' — e-mail de test')
            );
        } catch (Throwable $e) {
            $this->error('Échec de l\'envoi : '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('E-mail de test envoyé à '.$this->argument('email').'.');

        return self::SUCCESS;
    }
}
