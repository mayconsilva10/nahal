<?php

namespace App\Http\Controllers;

use App\Support\Admin\Audit;
use App\Support\Live\CurrentOrganization;
use App\Support\Privacy\OrganizationDataExport;
use Illuminate\Http\JsonResponse;

/**
 * Botão "Baixar meus dados" de Configurações: entrega o arquivo com os dados da organização de quem entrou
 * e registra o pedido no log de auditoria (o admin vê os pedidos).
 */
class DataExportController extends Controller
{
    public function __invoke(CurrentOrganization $currentOrganization, OrganizationDataExport $export): JsonResponse
    {
        $organization = $currentOrganization->ofSignedInUser();

        abort_if($organization === null, 404);

        $data = $export->build($organization);

        Audit::record('privacy.data_exported', $organization);

        return response()->json($data, 200, [
            'Content-Disposition' => 'attachment; filename="'.$export->fileName().'"',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
