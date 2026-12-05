<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\BusinessDataBackup;
use App\Services\BusinessCompletionService;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Edição, pela administração, do tipo e do resumo do empreendimento, e correção das
 * pendências cadastrais do questionário (CPF do empreendedor e CNPJ).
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

        $data = $business->questionnaireData();

        return view('admin.edit', [
            'business' => $business,
            'entrepreneurCpf' => $this->answer($data, '2', 'entrepreneurCPF'),
            'cnpj' => $this->answer($data, '1', 'cnpj'),
            'completionNote' => $business->completionNote(),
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
            'entrepreneur_cpf' => ['nullable', 'string', $this->digitsRule(11, 'O CPF precisa ter 11 dígitos.')],
            'cnpj' => ['nullable', 'string', $this->digitsRule(14, 'O CNPJ precisa ter 14 dígitos.')],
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
        ]);

        $answersChanged = $this->applyAnswers($business, $request);

        $business->save();

        if ($answersChanged) {
            // Versão nova no histórico, como o autosave do questionário faz
            BusinessDataBackup::create([
                'business_id' => $business->id,
                'business_data_json' => $business->business_data_json,
                'created_at' => Carbon::now(),
            ]);
        }

        $name = $business->business_name ?: 'Empreendimento sem nome';
        $status = "Tipo e resumo de \"{$name}\" foram salvos.";

        return redirect()
            ->route('admin.index')
            ->with('status', $answersChanged ? $status . ' CPF/CNPJ atualizados no questionário.' : $status);
    }

    /**
     * Grava CPF do empreendedor (2.5) e CNPJ (1.2) nas respostas do questionário, só quando o
     * campo veio no formulário e o valor mudou. Guarda a versão anterior no histórico e
     * recalcula o "completo". Devolve se alguma resposta foi alterada.
     */
    private function applyAnswers(Business $business, Request $request): bool
    {
        $fields = [
            'entrepreneur_cpf' => ['2', 'entrepreneurCPF', fn (string $d) => $this->maskCpf($d)],
            'cnpj' => ['1', 'cnpj', fn (string $d) => $this->maskCnpj($d)],
        ];

        // Decodifica como objetos para regravar o JSON sem trocar "{}" por "[]"
        $data = json_decode($business->business_data_json ?: '');
        if (! $data instanceof \stdClass) {
            $data = new \stdClass();
        }

        $changed = false;

        foreach ($fields as $input => [$card, $field, $mask]) {
            if (! $request->has($input)) {
                continue;
            }

            $digits = preg_replace('/\D/', '', (string) $request->input($input));
            $new = $digits === '' ? '' : $mask($digits);

            $current = isset($data->{$card}) && $data->{$card} instanceof \stdClass
                ? ($data->{$card}->{$field} ?? '')
                : '';
            $currentDigits = is_string($current) ? preg_replace('/\D/', '', $current) : '';

            if ($digits === $currentDigits) {
                continue;
            }

            if (! isset($data->{$card}) || ! $data->{$card} instanceof \stdClass) {
                $data->{$card} = new \stdClass();
            }
            $data->{$card}->{$field} = $new;
            $changed = true;

            // Mesmo espelho que o autosave mantém na coluna business_cnpj
            if ($field === 'cnpj' && $digits !== '') {
                $business->business_cnpj = $digits;
            }
        }

        if (! $changed) {
            return false;
        }

        // Rede de segurança: a versão que está sendo substituída vai para o histórico
        BusinessDataBackup::create([
            'business_id' => $business->id,
            'business_data_json' => $business->business_data_json ?: '{}',
            'created_at' => Carbon::now(),
        ]);

        $business->business_data_json = json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        );
        $business->is_complete = BusinessCompletionService::isBusinessComplete($business->questionnaireData());

        return true;
    }

    // Em branco é aceito (apaga a resposta); preenchido, precisa ter a quantidade certa de dígitos
    private function digitsRule(int $length, string $message): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($length, $message) {
            $digits = preg_replace('/\D/', '', (string) $value);

            if ($digits !== '' && strlen($digits) !== $length) {
                $fail($message);
            }
        };
    }

    // Mesmos formatos que as máscaras do questionário gravam
    private function maskCpf(string $d): string
    {
        return substr($d, 0, 3) . '.' . substr($d, 3, 3) . '.' . substr($d, 6, 3) . '-' . substr($d, 9, 2);
    }

    private function maskCnpj(string $d): string
    {
        return substr($d, 0, 2) . '.' . substr($d, 2, 3) . '.' . substr($d, 5, 3) . '/' . substr($d, 8, 4) . '-' . substr($d, 12, 2);
    }

    private function answer(array $data, string $card, string $field): string
    {
        $value = is_array($data[$card] ?? null) ? ($data[$card][$field] ?? '') : '';

        return is_string($value) ? $value : '';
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
