<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Services\BusinessExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminExportController extends Controller
{
    // POST /admin/export — planilha .xlsx dos empreendimentos selecionados na área de administração
    public function store(Request $request, BusinessExportService $exporter)
    {
        // A planilha traz dados pessoais (CPF, telefone): só administradores
        if (! Auth::user()->is_admin) {
            abort(403);
        }

        // Identificadores públicos (url_hash) marcados na tabela
        $hashes = array_values(array_filter(
            (array) $request->input('businesses', []),
            fn ($hash) => is_string($hash) && $hash !== ''
        ));

        // Hashes inexistentes ou de empreendimentos excluídos (soft delete) são ignorados
        $businesses = $hashes === []
            ? collect()
            : Business::with('user')
                ->whereIn('url_hash', $hashes)
                ->orderBy('business_name', 'asc')
                ->get();

        if ($businesses->isEmpty()) {
            return redirect()
                ->route('admin.index')
                ->with('admin_export_warning', 'Selecione ao menos um empreendimento para baixar o Excel.');
        }

        $path = tempnam(sys_get_temp_dir(), 'tem-export-');
        $exporter->writeTo($path, $businesses);

        return response()
            ->download($path, 'empreendimentos-' . now()->format('Y-m-d') . '.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }
}
