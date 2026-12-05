<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Business extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'business';

    protected $fillable = [
        'id_user',
        'url_hash',
        'business_name',
        'business_cnpj',
        'is_complete',
        'business_data_json',
    ];

    protected $casts = [
        'is_complete' => 'boolean',
    ];

    /** Respostas do questionário decodificadas (card => campos); vazio se o JSON for inválido. */
    public function questionnaireData(): array
    {
        $data = json_decode($this->business_data_json ?: '', true);

        return is_array($data) ? $data : [];
    }

    /**
     * Motivo do "incompleto" (campos obrigatórios faltando) ou, se completo, as pendências
     * cadastrais. Texto único para tooltip e Excel; vazio quando não há nada a apontar.
     */
    public function completionNote(int $maxItems = 4): string
    {
        $data = $this->questionnaireData();
        $missing = \App\Services\BusinessCompletionService::missingRequired($data);

        if ($missing !== []) {
            if ($data === []) {
                return 'Questionário não iniciado';
            }
            $shown = array_slice($missing, 0, $maxItems);
            $rest = count($missing) - count($shown);

            return 'Falta: ' . implode('; ', $shown) . ($rest > 0 ? "; e mais {$rest}" : '');
        }

        $pending = \App\Services\BusinessCompletionService::pendingItems($data);

        return $pending === [] ? '' : 'Pendência: ' . implode('; ', $pending);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'id_user');
    }

    /**
     * Chave de comparação de tipo (de empreendimento ou de avaliador): sem espaços nas
     * pontas e em minúsculas. Tipo vazio ou só com espaços vira null (não casa com nada).
     * "Faperj", " FAPERJ " e "faperj" são o mesmo tipo em todos os lugares do sistema.
     */
    public static function typeKey(?string $type): ?string
    {
        $key = mb_strtolower(trim((string) $type));

        return $key === '' ? null : $key;
    }

    /** Dois tipos são o mesmo, ignorando caixa e espaços nas pontas (ambos preenchidos). */
    public static function sameType(?string $a, ?string $b): bool
    {
        return static::typeKey($a) !== null && static::typeKey($a) === static::typeKey($b);
    }

    /**
     * Empreendimentos cujo tipo é o informado, ignorando caixa e espaços nas pontas.
     * A comparação é feita com LOWER(TRIM(...)) no banco para dar o mesmo resultado em
     * MySQL (collation insensível a caixa) e SQLite (sensível), sem depender da collation.
     */
    public function scopeOfType($query, ?string $type)
    {
        $key = static::typeKey($type);

        if ($key === null) {
            return $query->whereRaw('1 = 0');
        }

        $column = $query->getQuery()->getGrammar()->wrap($this->qualifyColumn('type'));

        return $query->whereRaw("LOWER(TRIM({$column})) = ?", [$key]);
    }

    /**
     * Regra única de visibilidade do avaliador: ele só enxerga empreendimentos cujo
     * tipo é igual ao seu tipo de avaliador (ignorando caixa e espaços nas pontas),
     * ambos preenchidos. Quem não é avaliador, ou é avaliador sem tipo, não enxerga
     * nada por esta regra.
     * Usada na lista do avaliador e na abertura do resumo por link.
     */
    public function scopeVisibleToReviewer($query, User $user)
    {
        if (! $user->is_reviewer) {
            return $query->whereRaw('1 = 0');
        }

        return $query->ofType($user->reviewer_type);
    }

    // Helper para formatar o CNPJ no padrão 00.000.000/0000-00
    public function getFormattedCnpjAttribute(): ?string
    {
        if (empty($this->business_cnpj)) {
            return null;
        }

        $cnpj = preg_replace('/\D/', '', $this->business_cnpj);

        if (strlen($cnpj) !== 14) {
            return $this->business_cnpj; // devolve como está se tamanho for inválido
        }

        return substr($cnpj, 0, 2) . '.' .
               substr($cnpj, 2, 3) . '.' .
               substr($cnpj, 5, 3) . '/' .
               substr($cnpj, 8, 4) . '-' .
               substr($cnpj, 12, 2);
    }
}