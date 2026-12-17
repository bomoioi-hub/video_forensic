<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Satu-satunya pintu Laravel ke mesin Python. Jalur yang dikirim selalu relatif terhadap storage privat. */
class EngineClient
{
    private function http(int $timeout): PendingRequest
    {
        return Http::baseUrl(config('vfa.engine.url'))->withHeaders(['X-VFA-Token' => config('vfa.engine.token')])
            ->withOptions(['proxy' => ''])->acceptJson()->connectTimeout(3)->timeout($timeout);
    }

    private function unwrap(Response $response): array
    {
        if ($response->failed()) {
            $detail = $response->json('detail');
            throw new EngineException(is_string($detail) ? $detail : "Mesin analisis menjawab dengan status {$response->status()}.", $response->status());
        }

        return $response->json() ?? [];
    }

    /** Status mesin, atau null bila tidak dapat dihubungi. */
    public function health(): ?array
    {
        try {
            $response = $this->http(8)->get('/health');

            return $response->successful() ? $response->json() : ['status' => 'error', 'message' => $response->status() === 401 ? 'Token internal tidak cocok.' : 'Status '.$response->status()];
        } catch (ConnectionException) {
            return null;
        }
    }

    public function models(): array
    {
        return $this->unwrap($this->http(60)->get('/models'));
    }

    public function intake(string $input, string $output): array
    {
        return $this->unwrap($this->http(4 * 3600)->post('/intake', compact('input', 'output')));
    }

    /** @return bool false bila mesin sedang sibuk dan pekerjaan perlu dicoba lagi nanti */
    public function start(array $payload): bool
    {
        $response = $this->http(60)->post('/jobs', $payload);
        if ($response->status() === 409) {
            return false;
        }
        $this->unwrap($response);

        return true;
    }

    public function status(string $id, string $output): array
    {
        return $this->unwrap($this->http(15)->post("/jobs/$id/status", compact('output')));
    }

    public function cancel(string $id, string $output): bool
    {
        return (bool) ($this->unwrap($this->http(30)->post("/jobs/$id/cancel", compact('output')))['cancelled'] ?? false);
    }

    public function frame(string $input, int $frame, float $time, string $output): array
    {
        return $this->unwrap($this->http(600)->post('/frame', compact('input', 'frame', 'time', 'output')));
    }

    public function compare(string $a, string $b, string $output): array
    {
        return $this->unwrap($this->http(120)->post('/compare', compact('a', 'b', 'output')));
    }
}
