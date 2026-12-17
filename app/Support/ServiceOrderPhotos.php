<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Arquivos das fotos de evidência das ordens de serviço, no disco local (privado).
 * As fotos são entregues só pela rota da ordem, que confere se a ordem é de quem está vendo.
 */
class ServiceOrderPhotos
{
    /**
     * Tamanho máximo de cada foto, em kilobytes.
     */
    public const MAX_KILOBYTES = 12288;

    /**
     * Grava a foto enviada e devolve o caminho no disco.
     */
    public function store(int $orderId, UploadedFile $file): string
    {
        return $file->store('service-orders/'.$orderId, 'local');
    }

    public function delete(string $path): void
    {
        $this->disk()->delete($path);
    }

    public function exists(string $path): bool
    {
        return $this->disk()->exists($path);
    }

    public function absolutePath(string $path): string
    {
        return $this->disk()->path($path);
    }

    public function mimeType(string $path): string
    {
        return (string) $this->disk()->mimeType($path);
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
