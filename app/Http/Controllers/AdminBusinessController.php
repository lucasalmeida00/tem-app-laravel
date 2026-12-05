<?php

namespace App\Http\Controllers;

use App\Models\Business;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Edição, pela administração, do tipo e do resumo do empreendimento.
 * O empreendimento é sempre endereçado pelo url_hash, nunca pelo id numérico.
 */
class AdminBusinessController extends Controller
{
    // Mesmo limite do campo "summary" aceito pela API do relatório em PDF,
    // para que um resumo gravado aqui nunca impeça o download do relatório.
    public const RESUME_MAX_LENGTH = 5000;

    // GET /admin/empreendimentos/{url_hash}/editar
    public function edit(string $url_hash)
    {
        $this->authorizeAdmin();

        $business = Business::with('user')->where('url_hash', $url_hash)->firstOrFail();

        // Sugestões: tipos já usados na base (sem repetição)
        $types = Business::query()
            ->whereNotNull('type')
            ->where('type', '!=', '')
            ->distinct()
            ->orderBy('type')
            ->pluck('type');

        return view('admin.edit', [
            'business' => $business,
            'types' => $types,
            'resumeMaxLength' => self::RESUME_MAX_LENGTH,
        ]);
    }

    // PUT /admin/empreendimentos/{url_hash}
    public function update(string $url_hash, Request $request)
    {
        $this->authorizeAdmin();

        $business = Business::where('url_hash', $url_hash)->firstOrFail();

        // Trim antes de validar: o limite vale para o texto que será gravado
        $request->merge([
            'type' => $this->normalize($request->input('type')),
            'business_resume' => $this->normalize($request->input('business_resume')),
        ]);

        $validated = $request->validate([
            'type' => 'nullable|string|max:50',
            'business_resume' => 'nullable|string|max:' . self::RESUME_MAX_LENGTH,
        ], [
            'type.max' => 'O tipo pode ter no máximo :max caracteres.',
            'business_resume.max' => 'O resumo do empreendimento pode ter no máximo :max caracteres.',
        ]);

        // Um tipo igual a outro já usado, ignorando caixa, é gravado com a grafia que
        // já existe: "faperj" e "FAPERJ" não coexistem como tipos diferentes.
        $type = $validated['type'] ?? null;
        if ($type !== null) {
            $type = Business::ofType($type)
                ->whereKeyNot($business->id)
                ->orderBy('id')
                ->value('type') ?? $type;
            $type = trim($type);
        }

        // type e business_resume ficam fora do $fillable de propósito:
        // só a administração grava esses campos, e sempre por aqui.
        $business->forceFill([
            'type' => $type,
            'business_resume' => $validated['business_resume'] ?? null,
        ])->save();

        $name = $business->business_name ?: 'Empreendimento sem nome';

        return redirect()
            ->route('admin.index')
            ->with('status', "Tipo e resumo de \"{$name}\" foram salvos.");
    }

    // Área restrita a administradores (checagem direta, como nas demais do projeto)
    private function authorizeAdmin(): void
    {
        if (! Auth::user()->is_admin) {
            abort(403);
        }
    }

    // Texto sem espaços nas pontas; vazio vira null
    private function normalize(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        // Quebras de linha do navegador (CRLF) viram LF
        $value = trim(str_replace(["\r\n", "\r"], "\n", $value));

        return $value === '' ? null : $value;
    }
}
