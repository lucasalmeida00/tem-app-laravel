<?php

namespace App\Http\Controllers;

use App\Models\Business;
use Illuminate\Support\Facades\Auth;

class AdminController extends Controller
{
    // GET /admin
    public function index()
    {
        // Área restrita a administradores (checagem direta, como nas demais do projeto)
        if (! Auth::user()->is_admin) {
            abort(403);
        }

        // Todos os empreendimentos não excluídos (soft delete já filtra), com o dono
        $businesses = Business::with('user')
            ->orderBy('business_name', 'asc')
            ->get();

        return view('admin.index', [
            'businesses' => $businesses,
        ]);
    }
}
