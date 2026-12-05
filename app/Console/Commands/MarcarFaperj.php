<?php

namespace App\Console\Commands;

use App\Models\Business;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Classificação inicial do edital FAPERJ: marca o tipo dos empreendimentos, o tipo do
 * avaliador e as contas administradoras. Os identificadores entram só por opção (o
 * repositório é público); a lista de nomes do edital é pública e serve de conferência
 * para que um id trocado não classifique o empreendimento errado.
 *
 * Tudo é validado antes de gravar; qualquer divergência encerra o comando sem alterações.
 */
class MarcarFaperj extends Command
{
    private const TIPO = 'FAPERJ';

    /** Nomes dos 12 empreendimentos do edital. */
    private const NOMES_ESPERADOS = [
        'Beco Incubadora Criativa | Rocinha',
        'Carteiro Amigo',
        'Favela INC',
        'FazGame',
        'Flori Tech',
        'Horta na Favela',
        'Mawon',
        'MentorApp',
        'Nós do Crochê',
        'Óleo no Ponto',
        'Rocinha Solar',
        'Torre Verde - Rocinha',
    ];

    protected $signature = 'tem:marcar-faperj
        {--empreendimentos= : Ids dos empreendimentos do edital, separados por vírgula ou em faixa "a-b"}
        {--avaliador= : Id do usuário avaliador da FAPERJ (precisa já ser avaliador)}
        {--admins= : Ids dos usuários administradores, separados por vírgula ou em faixa "a-b"}
        {--dry-run : Simulação: mostra o que seria feito e não grava nada}';

    protected $description = 'Marca como FAPERJ os empreendimentos do edital, o avaliador e as contas administradoras';

    /** @var list<string> */
    private array $erros = [];

    public function handle(): int
    {
        $this->erros = [];

        $optEmpreendimentos = $this->option('empreendimentos');
        $optAvaliador = $this->option('avaliador');
        $optAdmins = $this->option('admins');

        if ($this->vazio($optEmpreendimentos) && $this->vazio($optAvaliador) && $this->vazio($optAdmins)) {
            $this->error('Nenhuma opção informada. Informe ao menos uma das opções abaixo.');
            $this->line('Uso: php artisan tem:marcar-faperj [--empreendimentos=1,2,5-8] [--avaliador=ID] [--admins=1,2] [--dry-run]');
            $this->line('  --empreendimentos  ids dos empreendimentos a marcar com o tipo ' . self::TIPO);
            $this->line('  --avaliador        id do usuário avaliador que recebe o tipo ' . self::TIPO);
            $this->line('  --admins           ids dos usuários que passam a ser administradores');
            $this->line('  --dry-run          apenas mostra o que seria feito');

            return self::FAILURE;
        }

        $idsEmpreendimentos = $this->lerIds('empreendimentos', $optEmpreendimentos);
        $idsAvaliador = $this->lerIds('avaliador', $optAvaliador, unico: true);
        $idsAdmins = $this->lerIds('admins', $optAdmins);

        $empreendimentos = $this->conferirEmpreendimentos($idsEmpreendimentos);
        $avaliador = $this->conferirAvaliador($idsAvaliador[0] ?? null);
        $admins = $this->conferirAdmins($idsAdmins);

        if ($this->erros !== []) {
            $this->error('Divergências encontradas. Nada foi alterado.');
            foreach ($this->erros as $erro) {
                $this->line('  - ' . $erro);
            }

            return self::FAILURE;
        }

        $this->mostrarPlano($empreendimentos, $avaliador, $admins);

        if (! $this->vazio($optEmpreendimentos)) {
            $casados = array_column($empreendimentos, 'esperado');
            $semEmpreendimento = array_values(array_diff(self::NOMES_ESPERADOS, $casados));
            if ($semEmpreendimento !== []) {
                $this->warn('Aviso: nomes do edital sem empreendimento informado: ' . implode('; ', $semEmpreendimento) . '.');
            }
        }

        if ($this->option('dry-run')) {
            $this->info('Simulação (--dry-run): nada foi gravado.');

            return self::SUCCESS;
        }

        $alterados = DB::transaction(function () use ($empreendimentos, $avaliador, $admins) {
            $total = 0;

            // Consultas diretas: só as três colunas mudam, sem tocar em updated_at.
            $ids = array_column(array_filter($empreendimentos, fn ($e) => $e['mudar']), 'id');
            if ($ids !== []) {
                $total += DB::table('business')->whereIn('id', $ids)->update(['type' => self::TIPO]);
            }

            if ($avaliador !== null && $avaliador['mudar']) {
                $total += DB::table('users')->where('id', $avaliador['id'])->update(['reviewer_type' => self::TIPO]);
            }

            $ids = array_column(array_filter($admins, fn ($a) => $a['mudar']), 'id');
            if ($ids !== []) {
                $total += DB::table('users')->whereIn('id', $ids)->update(['is_admin' => true]);
            }

            return $total;
        });

        $totalItens = count($empreendimentos) + ($avaliador === null ? 0 : 1) + count($admins);
        $jaMarcados = $totalItens - $alterados;

        $this->info("Concluído: {$alterados} registro(s) alterado(s).");
        if ($jaMarcados > 0) {
            $this->line("{$jaMarcados} registro(s) já estava(m) marcado(s) e não precisou(aram) de alteração.");
        }

        return self::SUCCESS;
    }

    private function vazio(mixed $valor): bool
    {
        return $valor === null || trim((string) $valor) === '';
    }

    /**
     * Lê uma lista de ids ("1,2,5-8"). Erros de formato entram na lista de divergências.
     *
     * @return list<int>
     */
    private function lerIds(string $opcao, mixed $valor, bool $unico = false): array
    {
        if ($this->vazio($valor)) {
            return [];
        }

        $valor = trim((string) $valor);

        if ($unico) {
            if (! preg_match('/^\d+$/', $valor) || (int) $valor < 1) {
                $this->erros[] = "--{$opcao}: \"{$valor}\" não é um id válido (informe um único número).";

                return [];
            }

            return [(int) $valor];
        }

        $ids = [];
        foreach (explode(',', $valor) as $parte) {
            $parte = trim($parte);
            if (preg_match('/^\d+$/', $parte) && (int) $parte >= 1) {
                $ids[] = (int) $parte;
            } elseif (preg_match('/^(\d+)\s*-\s*(\d+)$/', $parte, $m) && (int) $m[1] >= 1 && (int) $m[1] <= (int) $m[2] && (int) $m[2] - (int) $m[1] < 1000) {
                array_push($ids, ...range((int) $m[1], (int) $m[2]));
            } else {
                $this->erros[] = "--{$opcao}: \"{$parte}\" não é um id nem uma faixa \"a-b\" válida.";
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  list<int>  $ids
     * @return list<array{id:int, nome:string, esperado:string, atual:?string, mudar:bool}>
     */
    private function conferirEmpreendimentos(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $encontrados = Business::withTrashed()->whereIn('id', $ids)->get()->keyBy('id');
        $linhas = [];
        $porEsperado = [];

        foreach ($ids as $id) {
            $business = $encontrados->get($id);

            if ($business === null) {
                $this->erros[] = "Empreendimento {$id}: não existe.";

                continue;
            }

            $nome = (string) $business->business_name;

            if ($business->trashed()) {
                $this->erros[] = "Empreendimento {$id} (\"{$nome}\"): está excluído.";

                continue;
            }

            $esperado = self::nomeEsperadoPara($nome);

            if ($esperado === null) {
                $this->erros[] = "Empreendimento {$id}: o nome \"{$nome}\" não corresponde a nenhum nome do edital.";

                continue;
            }

            $porEsperado[$esperado][] = $id;
            $linhas[] = [
                'id' => $id,
                'nome' => $nome,
                'esperado' => $esperado,
                'atual' => $business->type,
                'mudar' => $business->type !== self::TIPO,
            ];
        }

        foreach ($porEsperado as $esperado => $idsDoNome) {
            if (count($idsDoNome) > 1) {
                $this->erros[] = 'Os empreendimentos ' . implode(', ', $idsDoNome) . " correspondem ao mesmo nome esperado \"{$esperado}\".";
            }
        }

        return $linhas;
    }

    /** @return array{id:int, nome:string, atual:?string, mudar:bool}|null */
    private function conferirAvaliador(?int $id): ?array
    {
        if ($id === null) {
            return null;
        }

        $user = User::find($id);

        if ($user === null) {
            $this->erros[] = "Avaliador {$id}: usuário não existe.";

            return null;
        }

        if (! $user->is_reviewer) {
            $this->erros[] = "Avaliador {$id} (\"{$user->name}\"): o usuário não é avaliador (is_reviewer).";

            return null;
        }

        return [
            'id' => $id,
            'nome' => (string) $user->name,
            'atual' => $user->reviewer_type,
            'mudar' => $user->reviewer_type !== self::TIPO,
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return list<array{id:int, nome:string, mudar:bool}>
     */
    private function conferirAdmins(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $encontrados = User::whereIn('id', $ids)->get()->keyBy('id');
        $linhas = [];

        foreach ($ids as $id) {
            $user = $encontrados->get($id);

            if ($user === null) {
                $this->erros[] = "Administrador {$id}: usuário não existe.";

                continue;
            }

            $linhas[] = ['id' => $id, 'nome' => (string) $user->name, 'mudar' => ! $user->is_admin];
        }

        return $linhas;
    }

    private function mostrarPlano(array $empreendimentos, ?array $avaliador, array $admins): void
    {
        if ($empreendimentos !== []) {
            $this->line('Empreendimentos:');
            $this->table(
                ['Id', 'Nome encontrado', 'Nome esperado', 'Situação'],
                array_map(fn ($e) => [
                    $e['id'],
                    $e['nome'],
                    $e['esperado'],
                    $e['mudar'] ? ($e['atual'] ?: 'sem tipo') . ' → ' . self::TIPO : self::TIPO . ' (já estava marcado)',
                ], $empreendimentos)
            );
        }

        $usuarios = [];
        if ($avaliador !== null) {
            $usuarios[] = [
                $avaliador['id'],
                $avaliador['nome'],
                'avaliador',
                $avaliador['mudar']
                    ? 'tipo ' . ($avaliador['atual'] ?: 'vazio') . ' → ' . self::TIPO
                    : 'tipo ' . self::TIPO . ' (já estava marcado)',
            ];
        }
        foreach ($admins as $admin) {
            $usuarios[] = [
                $admin['id'],
                $admin['nome'],
                'administrador',
                $admin['mudar'] ? 'não administrador → administrador' : 'administrador (já estava marcado)',
            ];
        }

        if ($usuarios !== []) {
            $this->line('Usuários:');
            $this->table(['Id', 'Nome', 'Papel', 'Situação'], $usuarios);
        }
    }

    /**
     * Nome do edital que corresponde ao nome informado, ou null. A comparação ignora
     * acentos, caixa, espaços e pontuação e aceita uma pequena distância de edição,
     * proporcional ao tamanho do nome esperado (1 letra a cada 8, no máximo 3).
     */
    public static function nomeEsperadoPara(string $nome): ?string
    {
        $alvo = self::normalizar($nome);

        if ($alvo === '' || strlen($alvo) > 255) {
            return null;
        }

        $melhor = null;
        $melhorDistancia = PHP_INT_MAX;

        foreach (self::NOMES_ESPERADOS as $esperado) {
            $base = self::normalizar($esperado);
            $tolerancia = min(3, max(1, intdiv(strlen($base), 8)));
            $distancia = levenshtein($alvo, $base);

            if ($distancia <= $tolerancia && $distancia < $melhorDistancia) {
                $melhor = $esperado;
                $melhorDistancia = $distancia;
            }
        }

        return $melhor;
    }

    private static function normalizar(string $texto): string
    {
        return preg_replace('/[^a-z0-9]+/', '', Str::lower(Str::ascii($texto))) ?? '';
    }
}
