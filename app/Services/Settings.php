<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class Settings
{
    private ?array $values = null;

    public function all(): array
    {
        if ($this->values === null) {
            try {
                $stored = Cache::rememberForever('vfa.settings', fn () => DB::table('system_settings')->pluck('value', 'key')->all());
            } catch (Throwable) {
                return config('vfa.settings'); // basis data belum dimigrasi
            }
            $this->values = array_merge(config('vfa.settings'), array_filter($stored, fn ($v) => $v !== null));
        }

        return $this->values;
    }

    public function get(string $key): string
    {
        return (string) ($this->all()[$key] ?? '');
    }

    /** @param array<string, string|null> $values */
    public function put(array $values, ?User $user = null): void
    {
        foreach (array_intersect_key($values, config('vfa.settings')) as $key => $value) {
            DB::table('system_settings')->updateOrInsert(['key' => $key], ['value' => (string) $value, 'updated_by' => $user?->id, 'updated_at' => now(), 'created_at' => now()]);
        }
        Cache::forget('vfa.settings');
        $this->values = null;
    }

    /** Parameter analisis bawaan laboratorium. */
    public function analysisDefaults(): array
    {
        return [
            'analysis_width' => (int) $this->get('analysis_width'), 'frame_step' => (int) $this->get('frame_step'), 'max_frames' => (int) $this->get('max_frames'),
            'extract_interval' => (float) $this->get('extract_interval'), 'scene_threshold' => (float) $this->get('scene_threshold'),
            'silence_db' => (float) $this->get('silence_db'), 'deepfake_interval' => (float) $this->get('deepfake_interval'),
            'deepfake_max_frames' => (int) $this->get('deepfake_max_frames'), 'run_audio' => true, 'run_deepfake' => true,
        ];
    }
}
