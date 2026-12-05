<?php

namespace App\Services;

class BusinessCompletionService
{
    /**
     * Campos mínimos (caminho pontilhado no JSON do questionário => nome para exibição)
     * para considerar o cadastro completo (is_complete). Lista fixa, espelhando o que o
     * questionário exige; o CNPJ é tratado à parte, por depender da pergunta 1.1.
     */
    private const REQUIRED = [
        // Card 1 - Dados da empresa
        '1.companyNameOrTradeName' => 'Nome fantasia (card 1)',
        '1.companySector' => 'Setor (card 1)',
        '1.companyLocation' => 'Localização (card 1)',

        // Card 2 - Dados do empreendedor (o CPF é opcional: ver pendingItems)
        '2.entrepreneurFullName' => 'Nome do empreendedor (card 2)',
        '2.entrepreneurPhone' => 'Telefone do empreendedor (card 2)',

        // Card 7 - Proposta de valor
        '7.vpProblem' => 'Problema que resolve (card 7)',
        '7.valueDiff1' => 'Diferencial (card 7)',

        // Card 8 - Segmentação de clientes
        '8.segGroup1' => 'Segmento de clientes (card 8)',
        '8.firstClient' => 'Primeiro cliente (card 8)',

        // Card 11 - Fontes de receita
        '11.revSource1' => 'Fonte de receita (card 11)',

        // Card 13 - Atividades-chave
        '13.actKey1' => 'Atividade-chave (card 13)',

        // Card 16 - Estrutura de custos
        '16.costChallenging1' => 'Custo mais desafiador (card 16)',

        // Card 19 - Linha do tempo
        '19.milestones.0.year' => 'Ano do primeiro marco (card 19)',
        '19.milestones.0.description' => 'Descrição do primeiro marco (card 19)',
    ];

    /**
     * Verifica se os campos mínimos necessários para considerar o cadastro
     * completo (is_complete) estão preenchidos.
     */
    public static function isBusinessComplete(?array $data): bool
    {
        return is_array($data) && self::missingRequired($data) === [];
    }

    /**
     * Nomes dos campos obrigatórios que faltam: é o motivo de um cadastro estar incompleto.
     *
     * @return string[]
     */
    public static function missingRequired(?array $data): array
    {
        $data = is_array($data) ? $data : [];
        $missing = [];

        foreach (self::REQUIRED as $field => $label) {
            if (!self::hasFilled($data, $field)) {
                $missing[] = $label;
            }

            // CNPJ: só é obrigatório para empresa formal (pergunta 1.1), como no formulário.
            // Empresa informal não tem CNPJ; sem resposta na 1.1, o CNPJ continua exigido.
            if ($field === '1.companyLocation'
                && !self::isInformalCompany($data)
                && !self::hasFilled($data, '1.cnpj')) {
                $missing[] = 'CNPJ (empresa formal)';
            }
        }

        return $missing;
    }

    /**
     * Pendências cadastrais: dados que o questionário não obriga, mas que a coordenação
     * precisa ter. Não mudam o "completo"; viram aviso na administração e no Excel.
     *
     * @return string[]
     */
    public static function pendingItems(?array $data): array
    {
        $data = is_array($data) ? $data : [];
        $pending = [];

        if (!self::hasFilled($data, '2.entrepreneurCPF')) {
            $pending[] = 'CPF do empreendedor em branco';
        }

        return $pending;
    }

    /**
     * A pergunta 1.1 (formalizedCompany) é gravada como booleano ou como texto "true"/"false".
     */
    private static function isInformalCompany(array $data): bool
    {
        $formalized = is_array($data['1'] ?? null) ? ($data['1']['formalizedCompany'] ?? null) : null;

        return $formalized === false || $formalized === 'false';
    }

    /**
     * Verifica se um campo nested existe e está preenchido.
     * Exemplo: hasFilled($data, '19.milestones.0.year')
     */
    private static function hasFilled(array $data, string $path): bool
    {
        $segments = explode('.', $path);

        foreach ($segments as $segment) {
            if (!is_array($data) || !array_key_exists($segment, $data)) {
                return false;
            }
            $data = $data[$segment];
        }

        if (is_array($data)) {
            return !empty($data);
        }

        return !is_null($data) && trim((string) $data) !== '';
    }
}
