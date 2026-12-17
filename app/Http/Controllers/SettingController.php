<?php

namespace App\Http\Controllers;

use App\Models\AiModel;
use App\Services\EngineClient;
use App\Services\Ledger;
use App\Services\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class SettingController extends Controller
{
    public function index(Settings $settings, EngineClient $engine)
    {
        return view('settings.index', ['s' => $settings->all(), 'models' => AiModel::orderBy('name')->get(), 'engine' => $engine->health()]);
    }

    public function update(Request $request, Settings $settings, Ledger $ledger)
    {
        $data = $request->validate([
            'app_name' => 'sometimes|required|string|max:80', 'institution_name' => 'nullable|string|max:200', 'institution_address' => 'nullable|string|max:500', 'institution_contact' => 'nullable|string|max:300',
            'lab_name' => 'sometimes|required|string|max:200', 'report_header' => 'nullable|string|max:200', 'report_footer' => 'nullable|string|max:200', 'report_watermark' => 'nullable|string|max:40',
            'report_prefix' => ['sometimes', 'required', 'max:30', 'regex:/^[A-Za-z0-9.\-]+$/'], 'verification_url' => 'nullable|url:http,https|max:255',
            'analysis_width' => 'sometimes|integer|between:160,1920', 'frame_step' => 'sometimes|integer|between:1,1000', 'max_frames' => 'sometimes|integer|between:100,2000000',
            'extract_interval' => 'sometimes|numeric|between:0,3600', 'scene_threshold' => 'sometimes|numeric|between:1,100', 'silence_db' => 'sometimes|numeric|between:-100,-10',
            'deepfake_interval' => 'sometimes|numeric|between:0.05,600', 'deepfake_max_frames' => 'sometimes|integer|between:1,1500', 'max_upload_mb' => 'sometimes|integer|between:1,1048576',
            'assistant_mode' => ['sometimes', Rule::in(['rules', 'local', 'external'])], 'local_ai_url' => 'nullable|url:http,https|max:255', 'local_ai_model' => 'nullable|required_if:assistant_mode,local|string|max:120',
            'external_ai_url' => 'nullable|required_if:assistant_mode,external|url:https|max:255', 'external_ai_model' => 'nullable|required_if:assistant_mode,external|string|max:120', 'external_ai_consent' => 'nullable|in:1|required_if:assistant_mode,external',
            'logo' => 'nullable|image|mimes:png,jpg,jpeg|max:2048|dimensions:max_width=4000,max_height=4000', 'remove_logo' => 'nullable|boolean',
        ]);
        if ($request->has('assistant_mode')) {
            $data['external_ai_consent'] = $request->boolean('external_ai_consent') ? '1' : '0';
        }
        if ($file = $request->file('logo')) {
            // Ditulis ulang lewat GD: metadata dan muatan tersembunyi pada gambar unggahan tidak ikut tersimpan.
            $image = imagecreatefromstring($file->getContent());
            abort_unless($image, 422, 'Logo tidak dapat dibaca.');
            imagesavealpha($image, true);
            ob_start();
            imagepng($image);
            $path = 'branding/logo-'.now()->format('YmdHis').'.png'; // logo lama dipertahankan untuk laporan terdahulu
            Storage::put($path, ob_get_clean());
            $data['logo_path'] = $path;
        } elseif ($request->boolean('remove_logo')) {
            $data['logo_path'] = '';
        }
        unset($data['logo'], $data['remove_logo']);
        $before = $settings->all();
        $settings->put($data, $request->user());
        $changed = array_filter($data, fn ($v, $k) => (string) $v !== (string) ($before[$k] ?? ''), ARRAY_FILTER_USE_BOTH);
        if ($changed) {
            $ledger->audit('settings.updated', 'Pengaturan diubah: '.implode(', ', array_keys($changed)), null, $changed);
        }

        return back()->with('ok', 'Pengaturan disimpan.')->withFragment($request->input('section', ''));
    }

    public function logo()
    {
        return $this->privateFile(setting('logo_path') ?: null, 'logo.png', 'image/png');
    }
}
