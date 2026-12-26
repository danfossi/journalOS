<?php

declare(strict_types=1);

namespace App\Services\Ml;

use App\Models\MlModelVersion;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Stores and loads ML model artifacts exclusively as HMAC-SHA256 signed JSON files.
 * Never uses PHP unserialize() or untrusted binary formats.
 */
final class MlArtifactStore
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{artifact_path: string, artifact_sha256: string, artifact_hmac: string, artifact_bytes: int}
     */
    public function save(int $journalId, string $modelKey, int $version, array $payload): array
    {
        $diskName = (string) config('ml.artifact_disk', 'local');
        $baseDir = mb_trim((string) config('ml.artifact_dir', 'private/ml_artifacts'), '/');
        $safeKey = (string) preg_replace('/[^a-zA-Z0-9_\-]/', '_', $modelKey);
        $path = sprintf('%s/%d/%s_v%d.json', $baseDir, $journalId, $safeKey, $version);

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        if (!is_string($json)) {
            throw new RuntimeException('Failed to encode ML model artifact to JSON.');
        }

        $sha256 = hash('sha256', $json);
        $hmac = hash_hmac('sha256', $json, $this->signingKey());

        Storage::disk($diskName)->put($path, $json);

        return [
            'artifact_path' => $path,
            'artifact_sha256' => $sha256,
            'artifact_hmac' => $hmac,
            'artifact_bytes' => mb_strlen($json, '8bit'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function load(MlModelVersion $version): array
    {
        if ($version->artifact_path === null || $version->artifact_sha256 === null || $version->artifact_hmac === null) {
            throw new RuntimeException('Model version artifact metadata is incomplete.');
        }

        $diskName = (string) config('ml.artifact_disk', 'local');
        $disk = Storage::disk($diskName);
        if (!$disk->exists($version->artifact_path)) {
            throw new RuntimeException('Model artifact file does not exist.');
        }

        $raw = $disk->get($version->artifact_path);
        if (!is_string($raw) || $raw === '') {
            throw new RuntimeException('Model artifact file is empty or unreadable.');
        }

        $actualSha = hash('sha256', $raw);
        if (!hash_equals($version->artifact_sha256, $actualSha)) {
            throw new RuntimeException('Model artifact SHA-256 integrity check failed.');
        }

        $actualHmac = hash_hmac('sha256', $raw, $this->signingKey());
        if (!hash_equals($version->artifact_hmac, $actualHmac)) {
            throw new RuntimeException('Model artifact HMAC signature verification failed.');
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Model artifact JSON payload is invalid.');
        }

        return $decoded;
    }

    public function delete(MlModelVersion $version): void
    {
        if ($version->artifact_path === null) {
            return;
        }
        $diskName = (string) config('ml.artifact_disk', 'local');
        Storage::disk($diskName)->delete($version->artifact_path);
    }

    private function signingKey(): string
    {
        $key = (string) config('app.key', '');
        if ($key === '') {
            throw new RuntimeException('Application key is missing; cannot sign or verify ML artifacts.');
        }

        return $key;
    }
}
