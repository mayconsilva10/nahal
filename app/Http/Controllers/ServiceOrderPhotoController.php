<?php

namespace App\Http\Controllers;

use App\Support\Demo\ServiceOrderRepository;
use App\Support\ServiceOrderPhotos;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Mostra a foto de evidência de uma ordem de serviço. Só entrega fotos das ordens que quem está vendo pode abrir
 * (organização atual ou, na demonstração, a sessão).
 */
class ServiceOrderPhotoController extends Controller
{
    public function __invoke(int $serviceOrder, int $photo, ServiceOrderRepository $serviceOrders, ServiceOrderPhotos $photos): BinaryFileResponse
    {
        $path = $serviceOrders->photo($serviceOrder, $photo)['path'] ?? null;

        abort_if($path === null || ! $photos->exists($path), 404);

        $mimeType = $photos->mimeType($path);

        abort_unless(str_starts_with($mimeType, 'image/') && $mimeType !== 'image/svg+xml', 404);

        return response()->file($photos->absolutePath($path), [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
