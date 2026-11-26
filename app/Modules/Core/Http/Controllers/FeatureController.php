<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Features\FeatureRegistry;
use App\Modules\Core\Services\FeatureManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FeatureController extends Controller
{
    public function edit(FeatureManager $features): Response
    {
        return Inertia::render('Core/Features/Edit', [
            'definitions' => FeatureRegistry::all(),
            'values' => $features->all(),
        ]);
    }

    public function update(Request $request, FeatureManager $features, AuditLogger $audit): RedirectResponse
    {
        $keys = array_keys(FeatureRegistry::all());
        $data = $request->validate(array_combine(
            array_map(fn ($k) => "features.{$k}", $keys),
            array_fill(0, count($keys), ['boolean'])
        ));

        $before = $features->all();
        foreach ($data['features'] ?? [] as $key => $enabled) {
            $features->set($key, (bool) $enabled);
        }
        $after = $features->all();

        $changed = array_keys(array_diff_assoc($after, $before));
        if ($changed !== []) {
            $audit->log('features.updated', null,
                array_intersect_key($before, array_flip($changed)),
                array_intersect_key($after, array_flip($changed)));
        }

        return back()->with('success', 'Options enregistrées.');
    }
}
