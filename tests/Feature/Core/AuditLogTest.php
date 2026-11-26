<?php

use App\Modules\Core\Audit\AuditChainVerifier;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\AuditLog;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->org = provisionOrganization('Alpha');
});

it('chaîne chaque entrée à la précédente', function () {
    $logs = DB::table('audit_logs')->where('organization_id', $this->org['organization']->id)->orderBy('id')->get();

    expect($logs->first()->prev_hash)->toBeNull();
    foreach ($logs->skip(1)->values() as $i => $log) {
        expect($log->prev_hash)->toBe($logs[$i]->hash);
    }
    expect(app(AuditChainVerifier::class)->verify($this->org['organization']->id)['ok'])->toBeTrue();
});

it('interdit la modification d\'une entrée au niveau de la base', function () {
    DB::table('audit_logs')->where('organization_id', $this->org['organization']->id)->update(['action' => 'falsifie']);
})->throws(QueryException::class, 'ajout seul');

it('interdit la suppression d\'une entrée au niveau de la base', function () {
    DB::table('audit_logs')->delete();
})->throws(QueryException::class, 'ajout seul');

it('interdit TRUNCATE sur le journal', function () {
    DB::statement('TRUNCATE audit_logs');
})->throws(QueryException::class, 'ajout seul');

it('interdit la modification via le modèle', function () {
    $log = AuditLog::withoutGlobalScopes()->first();
    $log->forceFill(['action' => 'x'])->save();
})->throws(LogicException::class);

it('détecte une falsification faite en contournant le trigger', function () {
    $orgId = $this->org['organization']->id;
    app(AuditLogger::class)->log('test.event', null, null, ['montant' => 100], organizationId: $orgId);

    // Simule un administrateur de base malveillant qui désactive le trigger.
    DB::statement('ALTER TABLE audit_logs DISABLE TRIGGER audit_logs_no_update_delete');
    DB::table('audit_logs')->where('action', 'test.event')->update(['new_values' => json_encode(['montant' => 1])]);
    DB::statement('ALTER TABLE audit_logs ENABLE TRIGGER audit_logs_no_update_delete');

    $result = app(AuditChainVerifier::class)->verify($orgId);
    expect($result['ok'])->toBeFalse()->and($result['reason'])->toContain('hash');
});

it('détecte la suppression d\'une entrée au milieu de la chaîne', function () {
    $orgId = $this->org['organization']->id;
    $second = DB::table('audit_logs')->where('organization_id', $orgId)->orderBy('id')->skip(1)->value('id');

    DB::statement('ALTER TABLE audit_logs DISABLE TRIGGER audit_logs_no_update_delete');
    DB::table('audit_logs')->where('id', $second)->delete();
    DB::statement('ALTER TABLE audit_logs ENABLE TRIGGER audit_logs_no_update_delete');

    expect(app(AuditChainVerifier::class)->verify($orgId)['ok'])->toBeFalse();
});

it('vérifie la chaîne via la commande audit:verify', function () {
    $this->artisan('audit:verify')->assertSuccessful();
});

it('trace les modifications avec les anciennes et nouvelles valeurs', function () {
    $this->actingAs($this->org['manager'])->put(route('organization.update'), [
        'name' => 'Alpha Renommée', 'timezone' => 'Europe/Brussels',
    ])->assertSessionHasNoErrors();

    $log = AuditLog::withoutGlobalScopes()->where('action', 'organizations.updated')->latest('id')->first();
    expect($log->old_values)->toBe(['name' => 'Alpha'])
        ->and($log->new_values)->toBe(['name' => 'Alpha Renommée'])
        ->and($log->user_id)->toBe($this->org['manager']->id)
        ->and($log->meta['ip'])->toBe('127.0.0.1');
});

it('trace la modification des options activables', function () {
    $this->actingAs($this->org['manager'])->put(route('features.update'), ['features' => ['points' => true]])->assertSessionHasNoErrors();

    $log = AuditLog::withoutGlobalScopes()->where('action', 'features.updated')->first();
    expect($log->old_values)->toBe(['points' => false])->and($log->new_values)->toBe(['points' => true]);
});

it('exporte le journal en CSV pour qui en a le droit', function () {
    $content = $this->actingAs($this->org['manager'])->get(route('audit.export'))->assertOk()->streamedContent();
    expect($content)->toContain('organization.provisioned');
});
