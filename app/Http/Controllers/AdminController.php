<?php

namespace App\Http\Controllers;

use App\Models\Business;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminController extends Controller
{
    /** Filtro de situação da lista (?status=). O primeiro é o padrão. */
    public const STATUS_FILTERS = [
        'ativos' => 'Ativos',
        'inativos' => 'Inativos',
        'todos' => 'Todos',
    ];

    // GET /admin
    public function index(Request $request)
    {
        // Área restrita a administradores (checagem direta, como nas demais do projeto)
        if (! Auth::user()->is_admin) {
            abort(403);
        }

        // Inativo = excluído pelo dono (soft delete). Valor desconhecido cai no padrão.
        $status = $request->query('status');
        if (! is_string($status) || ! array_key_exists($status, self::STATUS_FILTERS)) {
            $status = 'ativos';
        }

        $query = match ($status) {
            'inativos' => Business::onlyTrashed(),
            'todos' => Business::withTrashed(),
            default => Business::query(),
        };

        $businesses = $query->with('user')
            ->orderBy('business_name', 'asc')
            ->get();

        $active = Business::count();
        $inactive = Business::onlyTrashed()->count();

        return view('admin.index', [
            'businesses' => $businesses,
            'status' => $status,
            'statusFilters' => self::STATUS_FILTERS,
            'statusCounts' => [
                'ativos' => $active,
                'inativos' => $inactive,
                'todos' => $active + $inactive,
            ],
        ]);
    }
}
