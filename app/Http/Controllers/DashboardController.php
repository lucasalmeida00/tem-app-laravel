<?php

namespace App\Http\Controllers;

use App\Http\Requests\DashboardRequest;
use App\Models\Business;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use App\Services\BusinessCompletionService;
use App\Models\BusinessDataBackup;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        if ($user->is_reviewer) {
            // Avaliador enxerga só os empreendimentos do seu tipo (regra em Business::scopeVisibleToReviewer)
            $businesses = Business::visibleToReviewer($user)
                ->orderBy('business_name', 'asc')
                ->get();

            return view('dashboard.reviewer', [
                'businesses' => $businesses,
                // O card "Análise Conjunta" é o relatório do programa FAPERJ
                // (mesma regra de comparação de tipo da lista: Business::sameType)
                'showJointAnalysis' => Business::sameType($user->reviewer_type, 'FAPERJ'),
            ]);
        }

        // 👉 Carrega o dashboard normal
        $businesses = Business::where('id_user', Auth::id())
            ->orderBy('business_name', 'asc')
            ->get();

        return view('dashboard.dashboard', compact('businesses'));
    }

    public function store(DashboardRequest $request)
    {
        $userId = Auth::id();

        // Gera UUID e confia na uniqueness + índice unique
        $urlHash = (string) Str::uuid();

        $business = Business::create([
            'id_user'            => $userId,
            'url_hash'           => $urlHash,
            'business_name'      => $request->business_name,
            'business_cnpj'      => null,  // vazio por enquanto
            'is_complete'        => false,
            'business_data_json' => '{}',  // vazio/objeto inicial
        ]);

        return response()->json([
            'message'  => 'Empreendimento criado com sucesso.',
            'business' => $business,
        ], 201);
    }

    // /dashboard/{url_hash}
    public function show(string $url_hash)
    {
        $business = Business::where('url_hash', $url_hash)
            ->where('id_user', Auth::id())
            ->first();

        if (! $business) {
            return redirect()->route('dashboard');
        }

        $businessData = json_decode($business->business_data_json ?: '{}', true) ?? [];

        $backups = BusinessDataBackup::where('business_id', $business->id)
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get(['id', 'created_at']);

        return view('dashboard.business', [
            'business' => $business,
            'businessData' => $businessData,
            'backups' => $backups,
        ]);
    }

    // GET /dashboard/{url_hash}/backups/{backup}
    public function backupShow(string $url_hash, BusinessDataBackup $backup)
    {
        $business = Business::where('url_hash', $url_hash)
            ->where('id_user', Auth::id())
            ->firstOrFail();

        if ($backup->business_id !== $business->id) {
            abort(403);
        }

        return response()->json([
            'id' => $backup->id,
            'created_at' => $backup->created_at,
            'data' => json_decode($backup->business_data_json ?: '{}', true) ?? [],
        ]);
    }

    // POST /dashboard/{url_hash}/backups/{backup}/restore
    public function backupRestore(string $url_hash, BusinessDataBackup $backup)
    {
        $business = Business::where('url_hash', $url_hash)
            ->where('id_user', Auth::id())
            ->firstOrFail();

        if ($backup->business_id !== $business->id) {
            abort(403);
        }

        // Guarda o estado atual antes de sobrescrever, como rede de segurança extra.
        BusinessDataBackup::create([
            'business_id' => $business->id,
            'business_data_json' => $business->business_data_json ?: '{}',
            'created_at' => Carbon::now(),
        ]);

        $business->business_data_json = $backup->business_data_json;

        try {
            $decoded = json_decode($backup->business_data_json, true);
            $business->is_complete = BusinessCompletionService::isBusinessComplete($decoded);
        } catch (\Throwable $e) {
            $business->is_complete = false;
        }

        $business->save();

        BusinessDataBackup::create([
            'business_id' => $business->id,
            'business_data_json' => $business->business_data_json,
            'created_at' => Carbon::now(),
        ]);

        return response()->json(['ok' => true]);
    }

    // DELETE /dashboard/business/{business}
    public function destroy(Business $business, Request $request)
    {
        // Garante que o cara só apague o que é dele
        if ($business->id_user !== Auth::id()) {
            return response()->json([
                'message' => 'Você não tem permissão para excluir este empreendimento.',
            ], 403);
        }

        $business->delete(); // soft delete

        return response()->json([
            'message' => 'Empreendimento excluído com sucesso.',
        ]);
    }

    public function autosave(string $url_hash, Request $request)
    {
        $business = Business::where('url_hash', $url_hash)
            ->where('id_user', Auth::id())
            ->firstOrFail();

        // ignorando validação de estrutura, como você pediu 😉
        $data = $request->input('data');

        // Pode vir array ou string. Se for array, encoda.
        if (! is_string($data)) {
            $data = json_encode($data ?? [], JSON_UNESCAPED_UNICODE);
        }

        // --- LÓGICA PARA ATUALIZAÇÃO DE business_name E business_cnpj --- //
        try {
            $decoded = json_decode($data, true);

            if (is_array($decoded) && isset($decoded['1'])) {
                $section1 = $decoded['1'];

                // Atualizar business_name, se vier preenchido
                if (!empty($section1['companyNameOrTradeName'])) {
                    $business->business_name = substr($section1['companyNameOrTradeName'], 0, 255);
                }

                // Atualizar business_cnpj, se vier preenchido
                if (!empty($section1['cnpj'])) {
                    // remove tudo que não é número, e corta no limite
                    $cleanCnpj = preg_replace('/\D/', '', $section1['cnpj']);
                    $business->business_cnpj = substr($cleanCnpj, 0, 14);
                }
            }
        } catch (\Throwable $e) {
            // ignora qualquer erro...
        }

        // Salvar o JSON integral independente das alterações acima
        $business->business_data_json = $data;

        // 🔎 Verificar se está completo com base no JSON
        try {
            $decoded = json_decode($data, true);
            $business->is_complete = BusinessCompletionService::isBusinessComplete($decoded);
        } catch (\Throwable $e) {
            $business->is_complete = false; // fallback seguro
        }

        $business->save();

        // Salvar Backup de Versão (snapshot do JSON recebido)
        BusinessDataBackup::create([
            'business_id'         => $business->id,
            'business_data_json'  => $data, // JSON puro sem cortes
            'created_at'          => Carbon::now(),
        ]);

        return response()->json([
            'ok'      => true,
            'message' => 'Dados salvos com sucesso.',
        ]);
    }

    // /dashboard/{url_hash}/resume
    public function resume(string $url_hash)
    {
        $user = Auth::user();

        // 👉 Administrador abre qualquer empreendimento; dono abre o que é dele;
        // avaliador só abre empreendimentos do seu tipo
        // (mesma regra da lista: Business::scopeVisibleToReviewer)
        if ($user->is_admin) {
            $business = Business::where('url_hash', $url_hash)->first();
        } else {
            $business = Business::where('url_hash', $url_hash)
                ->where(function ($query) use ($user) {
                    $query->where('id_user', $user->id)
                        ->orWhere(function ($query) use ($user) {
                            $query->visibleToReviewer($user);
                        });
                })
                ->first();
        }

        if (! $business) {
            return redirect()->route('dashboard');
        }

        $businessData = json_decode($business->business_data_json ?: '{}', true) ?? [];

        return view('dashboard.resume', [
            'business'       => $business,
            'businessData'   => $businessData,
            'isReviewer'     => (bool) $user->is_reviewer,
            'businessResume' => $business->business_resume,
            // Resumo do empreendimento: só administrador ou avaliador com acesso.
            // O dono que não é administrador nunca vê, mesmo sendo avaliador do mesmo tipo.
            'canSeeBusinessResume' => $user->is_admin
                || ((int) $business->id_user !== (int) $user->id
                    && Business::whereKey($business->id)->visibleToReviewer($user)->exists()),
        ]);
    }

}
