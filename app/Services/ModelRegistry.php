<?php

namespace App\Services;

use App\Models\AiModel;

/** Menyamakan tabel ai_models dengan manifest yang ada di folder mesin. Model baru selalu nonaktif. */
class ModelRegistry
{
    public function __construct(private EngineClient $engine) {}

    public function sync(): int
    {
        $found = [];
        foreach ($this->engine->models() as $m) {
            $row = AiModel::firstOrNew(['model_id' => $m['id'], 'version' => (string) ($m['version'] ?? '-')]);
            $changedFile = $row->exists && $row->sha256 !== ($m['sha256'] ?? null);
            $row->fill(['name' => $m['name'] ?? $m['id'], 'license' => $m['license'] ?? 'Tidak dicantumkan', 'source' => $m['source'] ?? null, 'task' => $m['task'] ?? '-', 'sha256' => $m['sha256'] ?? null,
                'status' => $m['status'], 'message' => $m['message'], 'limitations' => $m['limitations'] ?? null, 'evaluation' => $m['evaluation'] ?? null, 'manifest' => $m]);
            if ($m['status'] !== 'READY' || $changedFile) { // bobot berubah: administrator harus mengaktifkannya kembali secara sadar
                $row->is_enabled = false;
            }
            $row->save();
            $found[] = $row->id;
        }
        AiModel::whereNotIn('id', $found)->update(['is_enabled' => false, 'status' => 'MODEL NOT CONFIGURED', 'message' => 'Folder model tidak ditemukan lagi.']);

        return count($found);
    }
}
