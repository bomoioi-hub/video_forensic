<?php

namespace App\Http\Controllers;

use App\Models\AiModel;
use App\Services\Ledger;
use App\Services\ModelRegistry;

class ModelController extends Controller
{
    public function sync(ModelRegistry $registry, Ledger $ledger)
    {
        $count = $registry->sync();
        $ledger->audit('model.synced', "$count manifest model dibaca");

        return back()->with('ok', $count ? "$count model ditemukan." : 'Tidak ada manifest model di python-engine/models.')->withFragment('models');
    }

    public function toggle(AiModel $model, Ledger $ledger)
    {
        if (! $model->is_enabled && $model->status !== 'READY') {
            return back()->withErrors(['model' => "Model belum dapat diaktifkan: {$model->message}"]);
        }
        $model->update(['is_enabled' => ! $model->is_enabled]);
        $ledger->audit('model.toggled', "Model {$model->name} {$model->version} ".($model->is_enabled ? 'diaktifkan' : 'dinonaktifkan'), $model);

        return back()->with('ok', 'Status model diperbarui.')->withFragment('models');
    }
}
