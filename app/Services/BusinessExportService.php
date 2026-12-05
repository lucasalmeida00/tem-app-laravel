<?php

namespace App\Services;

use App\Exports\BusinessExportColumns;
use App\Models\Business;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Gera a planilha .xlsx dos empreendimentos: uma linha por empreendimento e uma coluna por
 * pergunta do questionário, conforme o mapa BusinessExportColumns.
 */
class BusinessExportService
{
    /** Separador entre itens de uma mesma pergunta. */
    private const ITEM_SEPARATOR = '; ';

    public const FIXED_HEADERS = ['Nome do empreendimento', 'Dono', 'Tipo', 'Completo', 'Última atualização', 'Pendências'];

    /**
     * Escreve a planilha no caminho informado.
     *
     * @param iterable<Business> $businesses empreendimentos já com o dono carregado
     */
    public function writeTo(string $path, iterable $businesses): void
    {
        $writer = new Writer();
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Empreendimentos');

        $writer->addRow($this->textRow($this->headers(), (new Style())->setFontBold()));

        foreach ($businesses as $business) {
            $writer->addRow($this->textRow($this->rowFor($business)));
        }

        $writer->close();
    }

    /** @return string[] */
    public function headers(): array
    {
        $headers = self::FIXED_HEADERS;

        foreach (BusinessExportColumns::all() as $column) {
            $headers[] = $column['card'] . '. ' . $column['question'];
        }

        return $headers;
    }

    /** @return string[] */
    public function rowFor(Business $business): array
    {
        $data = json_decode($business->business_data_json ?? '', true);
        $data = is_array($data) ? $data : [];

        $owner = $business->user;

        $row = [
            (string) $business->business_name,
            $owner ? trim($owner->name . ' <' . $owner->email . '>') : '',
            (string) ($business->type ?? ''),
            $business->is_complete ? 'Sim' : 'Não',
            $business->updated_at ? $business->updated_at->format('d/m/Y H:i') : '',
            // Motivo do "Não" ou pendência cadastral de quem está completo (ex.: CPF em branco)
            $business->completionNote(PHP_INT_MAX),
        ];

        foreach (BusinessExportColumns::all() as $column) {
            $card = $data[(string) $column['card']] ?? [];
            $row[] = $this->answer($column, is_array($card) ? $card : []);
        }

        return $row;
    }

    /**
     * Toda célula é gravada como TEXTO: CPF, CNPJ, CEP e telefone não viram número (nem perdem
     * zeros à esquerda) e um texto iniciado por "=" não vira fórmula.
     *
     * @param string[] $values
     */
    private function textRow(array $values, ?Style $style = null): Row
    {
        $cells = array_map(
            fn (string $value) => $value === '' ? Cell::fromValue('', $style) : new StringCell($value, $style),
            $values
        );

        return new Row($cells);
    }

    private function answer(array $column, array $card): string
    {
        $items = match ($column['type'] ?? 'text') {
            'boolean' => $this->textItems($column, $card, true),
            'multi' => $this->multiItems($column, $card),
            'sequence' => $this->sequenceItems($column, $card),
            'flags' => $this->flagItems($column, $card),
            'pairs' => $this->pairItems($column, $card),
            'list' => $this->listItems($column, $card),
            'relations' => $this->relationItems($column, $card),
            default => $this->textItems($column, $card),
        };

        return implode(self::ITEM_SEPARATOR, $items);
    }

    /** Campo simples (texto, select ou radio), com o texto livre de "outro" quando houver. */
    private function textItems(array $column, array $card, bool $asBoolean = false): array
    {
        $other = $this->text($card[BusinessExportColumns::otherKey($column) ?? ''] ?? null);
        $items = [];

        foreach ((array) $column['field'] as $key) {
            $value = $card[$key] ?? null;

            if ($asBoolean && in_array($value, ['true', 'false'], true)) {
                $value = $value === 'true';
            }

            $value = $this->text($value);
            if ($value !== '') {
                $items[] = $this->withOther($value, $other);
            }
        }

        return $items;
    }

    /** Checkboxes múltiplos gravados como lista em uma única chave. */
    private function multiItems(array $column, array $card): array
    {
        $other = $this->text($card[BusinessExportColumns::otherKey($column) ?? ''] ?? null);
        $items = [];

        foreach ($this->values($card[$column['field']] ?? null) as $value) {
            $items[] = $this->withOther($value, $other);
        }

        return $items;
    }

    /** Selects numerados (campo1, campo2...), na ordem do número, com seus campos dependentes. */
    private function sequenceItems(array $column, array $card): array
    {
        $prefix = $column['field'];
        $items = [];

        foreach ($this->indexes($card, [$prefix]) as $n) {
            $value = $this->text($card[$prefix . $n] ?? null);
            if ($value === '') {
                continue;
            }

            foreach (BusinessExportColumns::sequenceDetails($column) as $suffix => $triggers) {
                // O campo dependente só vale enquanto a resposta que o exibe está selecionada
                if (! in_array($value, $triggers, true)) {
                    continue;
                }

                $detail = implode(', ', $this->values($card[$prefix . $n . $suffix] ?? null));
                if ($detail !== '') {
                    $value .= ': ' . $detail;
                    break;
                }
            }

            $items[] = $value;
        }

        return $items;
    }

    /** Um checkbox por chave (prefixo comum); o "outro" marcado vira o texto digitado. */
    private function flagItems(array $column, array $card): array
    {
        $prefix = $column['field'];
        $items = [];

        foreach ($card as $key => $value) {
            if (! str_starts_with((string) $key, $prefix)) {
                continue;
            }

            $option = substr((string) $key, strlen($prefix));

            if (is_array($value)) {
                // Desmarcado = lista vazia; marcado = lista com o valor da opção
                foreach ($this->values($value) as $checked) {
                    $items[] = $checked;
                }
            } elseif (is_string($value) && in_array($option, BusinessExportColumns::OTHER_VALUES, true)) {
                // "Outro" marcado: o campo de texto de mesmo nome substitui a lista
                $items[] = $this->withOther($option, $this->text($value));
            } elseif ($this->text($value) !== '') {
                $items[] = $this->text($value);
            }
        }

        return $items;
    }

    /** Linhas repetíveis ano/nome (investidores): "ano: nome". */
    private function pairItems(array $column, array $card): array
    {
        [$labelPrefix, $valuePrefix] = $column['field'];
        $items = [];

        foreach ($this->indexes($card, [$labelPrefix, $valuePrefix]) as $n) {
            $item = $this->compose($this->text($card[$labelPrefix . $n] ?? null), $this->text($card[$valuePrefix . $n] ?? null));
            if ($item !== '') {
                $items[] = $item;
            }
        }

        return $items;
    }

    /** Lista de itens {year, description} (marcos e parcerias): "ano: descrição". */
    private function listItems(array $column, array $card): array
    {
        $list = $card[$column['field']] ?? null;
        $items = [];

        foreach (is_array($list) ? $list : [] as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $item = $this->compose($this->text($entry['year'] ?? null), $this->text($entry['description'] ?? null));
            if ($item !== '') {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * Contatos do card 5: "categoria n: Origem: ... | Tipo de Colaboração: ... | Natureza de Recursos: ...".
     * Só entram as categorias selecionadas no momento (blocos de seleções antigas ficam gravados no JSON).
     */
    private function relationItems(array $column, array $card): array
    {
        $prefix = $column['field'];
        $items = [];

        $categories = [];
        foreach ($this->indexes($card, [$column['select']]) as $n) {
            $category = $this->text($card[$column['select'] . $n] ?? null);
            if ($category !== '' && ! in_array($category, $categories, true)) {
                $categories[] = $category;
            }
        }

        foreach ($categories as $category) {
            $base = "{$prefix}_{$category}_";
            $indexes = $this->indexes($card, array_map(
                fn (string $part) => $base . $part . '_',
                BusinessExportColumns::RELATION_PARTS
            ));

            foreach ($indexes as $n) {
                $origin = $this->text($card["{$base}origem_{$n}"] ?? null);

                $type = $this->text($card["{$base}tipo_{$n}"] ?? null);
                $typeOther = $this->text($card["{$base}tipoOutro_{$n}"] ?? null);
                if ($type === 'outro' && $typeOther !== '') {
                    $type .= " ({$typeOther})";
                }

                $natureOther = $this->text($card["{$base}naturezaOutro_{$n}"] ?? null);
                $nature = [];
                foreach ($this->values($card["{$base}natureza_{$n}[]"] ?? null) as $value) {
                    $isOther = $value === 'outro' || $value === 'outro_setor';
                    $nature[] = $isOther && $natureOther !== '' ? "{$value} ({$natureOther})" : $value;
                }

                $parts = array_filter([
                    $origin !== '' ? "Origem: {$origin}" : '',
                    $type !== '' ? "Tipo de Colaboração: {$type}" : '',
                    $nature ? 'Natureza de Recursos: ' . implode(', ', $nature) : '',
                ]);

                if ($parts) {
                    $items[] = "{$category} {$n}: " . implode(' | ', $parts);
                }
            }
        }

        return $items;
    }

    /** Números n das chaves "{prefixo}{n}" (ou "{prefixo}{n}[]") presentes no card, em ordem crescente. */
    private function indexes(array $card, array $prefixes): array
    {
        $alternatives = implode('|', array_map(fn (string $prefix) => preg_quote($prefix, '/'), $prefixes));
        $indexes = [];

        foreach (array_keys($card) as $key) {
            if (preg_match('/^(?:' . $alternatives . ')(\d+)(?:\[\])?$/', (string) $key, $match) === 1) {
                $indexes[(int) $match[1]] = true;
            }
        }

        ksort($indexes);

        return array_keys($indexes);
    }

    /** Resposta "outro" acompanhada do texto livre: "outro: texto". */
    private function withOther(string $value, string $other): string
    {
        return in_array($value, BusinessExportColumns::OTHER_VALUES, true) ? $this->compose($value, $other) : $value;
    }

    /** Item composto "rótulo: valor"; se um dos lados falta, sai só o outro. */
    private function compose(string $label, string $value): string
    {
        if ($label === '' || $value === '') {
            return $label . $value;
        }

        return "{$label}: {$value}";
    }

    /** Valores não vazios de uma resposta que pode ser lista ou valor único. */
    private function values(mixed $value): array
    {
        $values = array_map(fn ($item) => $this->text($item), is_array($value) ? $value : [$value]);

        return array_values(array_filter($values, fn (string $item) => $item !== ''));
    }

    /** Converte um valor gravado em texto de célula. */
    private function text(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'Sim' : 'Não';
        }

        if (is_array($value)) {
            return implode(self::ITEM_SEPARATOR, $this->values($value));
        }

        return $value === null ? '' : trim((string) $value);
    }
}
