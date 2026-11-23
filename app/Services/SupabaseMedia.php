<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class SupabaseMedia
{
    private const BUCKET = 'portfolio-media';

    public function upload(UploadedFile $file, string $directory): string
    {
        if (! $this->isConfigured()) {
            if (! empty(env('VERCEL'))) {
                throw ValidationException::withMessages([
                    'image' => 'Penyimpanan gambar Supabase (SUPABASE_URL / SUPABASE_SERVICE_ROLE_KEY) belum dikonfigurasi di Vercel.',
                ]);
            }

            return $file->store(trim($directory, '/'), 'public');
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        $path = trim($directory, '/').'/'.Str::uuid().'.'.$extension;
        $response = Http::withToken($this->serviceRoleKey())
            ->withHeaders([
                'apikey' => $this->serviceRoleKey(),
                'Content-Type' => $file->getMimeType() ?: 'application/octet-stream',
                'x-upsert' => 'false',
            ])
            ->withBody(file_get_contents($file->getRealPath()), $file->getMimeType() ?: 'application/octet-stream')
            ->post($this->apiUrl('/storage/v1/object/'.self::BUCKET.'/'.$path));

        if (! $response->successful()) {
            report(new RuntimeException('Supabase Storage upload failed: '.$response->body()));

            throw ValidationException::withMessages([
                'image' => 'Gambar tidak dapat diunggah ke Supabase Storage. Silakan coba lagi.',
            ]);
        }

        return $this->publicUrl($path);
    }

    public function delete(?string $url): void
    {
        if (! $url) {
            return;
        }

        if ($this->isManagedUrl($url)) {
            if (! $this->isConfigured()) {
                return;
            }

            $path = Str::after($url, '/storage/v1/object/public/'.self::BUCKET.'/');
            Http::withToken($this->serviceRoleKey())
                ->withHeaders(['apikey' => $this->serviceRoleKey()])
                ->delete($this->apiUrl('/storage/v1/object/'.self::BUCKET.'/'.$path));

            return;
        }

        if (empty(env('VERCEL')) && ! str_starts_with($url, 'http://') && ! str_starts_with($url, 'https://')) {
            if (Storage::disk('public')->exists($url)) {
                Storage::disk('public')->delete($url);
            }
        }
    }

    public function isManagedUrl(?string $url): bool
    {
        $baseUrl = rtrim((string) config('services.supabase.url'), '/');

        return is_string($url)
            && $baseUrl !== ''
            && str_starts_with($url, $baseUrl.'/storage/v1/object/public/'.self::BUCKET.'/');
    }

    private function publicUrl(string $path): string
    {
        return rtrim((string) config('services.supabase.url'), '/')
            .'/storage/v1/object/public/'.self::BUCKET.'/'.$path;
    }

    private function apiUrl(string $path): string
    {
        return rtrim((string) config('services.supabase.url'), '/').$path;
    }

    private function isConfigured(): bool
    {
        return filled(config('services.supabase.url')) && filled(config('services.supabase.service_role_key'));
    }

    private function serviceRoleKey(): string
    {
        return (string) config('services.supabase.service_role_key');
    }
}
