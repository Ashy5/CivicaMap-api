<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Cliente mínimo de la API de Cloudinary (subida firmada y borrado).
 * Usa la API REST directamente, por lo que no requiere paquetes adicionales.
 */
class CloudinaryService
{
    public static function configured(): bool
    {
        return config('services.cloudinary.cloud_name')
            && config('services.cloudinary.api_key')
            && config('services.cloudinary.api_secret');
    }

    /**
     * Sube una imagen y devuelve ['url' => secure_url, 'public_id' => ...].
     */
    public function upload(UploadedFile $file, string $folder): array
    {
        if (! self::configured()) {
            throw new RuntimeException('Cloudinary no está configurado.');
        }

        $params = [
            'folder' => $folder,
            'timestamp' => time(),
        ];

        $response = Http::timeout(30)
            ->attach('file', fopen($file->getRealPath(), 'r'), $file->getClientOriginalName())
            ->post($this->endpoint('image/upload'), $params + [
                'api_key' => config('services.cloudinary.api_key'),
                'signature' => $this->sign($params),
            ]);

        if (! $response->successful() || ! $response->json('secure_url')) {
            throw new RuntimeException(
                'Cloudinary rechazó la subida: '.($response->json('error.message') ?? $response->status())
            );
        }

        return [
            'url' => $response->json('secure_url'),
            'public_id' => $response->json('public_id'),
        ];
    }

    public function delete(?string $publicId): void
    {
        if (! $publicId || ! self::configured()) {
            return;
        }

        $params = ['public_id' => $publicId, 'timestamp' => time()];

        Http::timeout(15)->asForm()->post($this->endpoint('image/destroy'), $params + [
            'api_key' => config('services.cloudinary.api_key'),
            'signature' => $this->sign($params),
        ]);
    }

    /**
     * Inserta una transformación dinámica en una URL de Cloudinary,
     * p. ej. "c_fill,g_face,w_160,h_160,q_auto,f_auto".
     * Si la URL no es de Cloudinary se devuelve sin cambios.
     */
    public static function transform(?string $url, string $transformation): ?string
    {
        if (! $url || ! Str::contains($url, 'res.cloudinary.com') || ! Str::contains($url, '/upload/')) {
            return $url;
        }

        return Str::replaceFirst('/upload/', '/upload/'.$transformation.'/', $url);
    }

    private function endpoint(string $path): string
    {
        return 'https://api.cloudinary.com/v1_1/'.config('services.cloudinary.cloud_name').'/'.$path;
    }

    private function sign(array $params): string
    {
        ksort($params);
        $toSign = collect($params)
            ->map(fn ($value, $key) => $key.'='.$value)
            ->implode('&');

        return sha1($toSign.config('services.cloudinary.api_secret'));
    }
}
