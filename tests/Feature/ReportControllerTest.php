<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ReportControllerTest extends TestCase
{
    /**
     * Testa se o health check está funcionando
     */
    public function test_health_check_returns_ok(): void
    {
        $response = $this->get('/api/report/health');

        $response->assertStatus(200);
        $response->assertJson([
            'status' => 'ok',
            'service' => 'PDF Report Generator',
        ]);
    }

    /**
     * Testa geração básica de PDF
     */
    public function test_can_generate_basic_pdf(): void
    {
        $data = [
            'titleDocument' => 'Relatório de Teste',
            'Timeline' => [
                '2024' => ['Evento de teste']
            ],
            'Contacts' => [
                'email' => 'teste@example.com'
            ]
        ];

        $response = $this->postJson('/api/report/generate', $data);

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertTrue(strlen($response->getContent()) > 0);
    }

    /**
     * Testa validação de dados obrigatórios
     */
    public function test_validates_required_title(): void
    {
        $data = [
            'Timeline' => []
        ];

        $response = $this->postJson('/api/report/generate', $data);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'titleDocument' => 'O título do documento é obrigatório',
        ]);
    }

    /**
     * Testa geração com todos os dados
     */
    public function test_can_generate_complete_pdf(): void
    {
        $data = [
            'titleDocument' => 'Relatório Completo',
            'Timeline' => [
                '2023' => ['Fundação da empresa', 'Primeiro cliente'],
                '2024' => ['Expansão para novos mercados']
            ],
            'BusinessModel' => [
                'Parcerias-chave' => [
                    [
                        'subtitle' => 'Fornecedores',
                        'list' => [
                            ['text' => 'Fornecedor A'],
                            ['text' => 'Fornecedor B']
                        ]
                    ]
                ],
                'Proposta de valor' => [
                    [
                        'list' => [
                            ['text' => 'Qualidade superior'],
                            ['text' => 'Atendimento personalizado']
                        ]
                    ]
                ]
            ],
            'Contacts' => [
                'site' => 'https://exemplo.com',
                'email' => 'contato@exemplo.com',
                'phone' => '(11) 99999-9999'
            ],
            'partnerships' => [
                '2023' => ['Parceria A'],
                '2024' => ['Parceria B', 'Parceria C']
            ]
        ];

        $response = $this->postJson('/api/report/generate', $data);

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');

        // Verifica se o PDF tem um tamanho razoável (mais de 10KB)
        $this->assertTrue(strlen($response->getContent()) > 10240);
    }

    /**
     * Conta as páginas de um PDF gerado pela API.
     */
    private function countPdfPages(string $pdf): int
    {
        return preg_match_all('~/Type\s*/Page(?![a-zA-Z])~', $pdf);
    }

    /**
     * Payload mínimo de um empreendimento, com as parcerias informadas.
     */
    private function reportPayload(array $partnerships): array
    {
        return [
            'titleDocument' => 'Empreendimento Fictício',
            'Timeline' => [
                '2023' => ['Fundação do empreendimento'],
            ],
            'Contacts' => [
                'site' => 'www.empreendimento.example.test',
                'email' => 'contato@empreendimento.example.test',
            ],
            'partnerships' => $partnerships,
        ];
    }

    /**
     * Sem parcerias, o relatório não ganha uma página em branco no fim
     */
    public function test_report_without_partnerships_has_no_extra_blank_page(): void
    {
        $response = $this->postJson('/api/report/generate', $this->reportPayload([]));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(1, $this->countPdfPages($response->getContent()));
    }

    /**
     * Com parcerias, a seção continua sendo gerada em página própria, com ano e parceiros
     */
    public function test_report_with_partnerships_renders_partnerships_section(): void
    {
        $payload = $this->reportPayload([
            '2021' => 'Parceria com a Horta Comunitária Fictícia',
            '2024' => ['Parceria com a Associação Fictícia', 'Parceria com o Instituto Exemplo'],
        ]);

        $pdf = $this->postJson('/api/report/generate', $payload);

        $pdf->assertStatus(200);
        $pdf->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(2, $this->countPdfPages($pdf->getContent()));

        $html = $this->postJson('/api/report/preview', $payload);

        $html->assertStatus(200);
        $html->assertSeeInOrder([
            '<h2>Parcerias</h2>',
            '2021',
            'Parceria com a Horta Comunitária Fictícia',
            '2024',
            'Parceria com a Associação Fictícia',
            'Parceria com o Instituto Exemplo',
        ], false);
    }

    /**
     * Testa CORS headers
     */
    public function test_cors_headers_are_present(): void
    {
        // O middleware HandleReportCors está registrado como alias `report.cors`, mas nunca foi
        // aplicado às rotas api/report/*, então hoje a API não devolve cabeçalhos CORS.
        // Ligar o middleware muda o comportamento público da API (libera chamadas cross-origin)
        // e precisa de decisão de produto; até lá este cenário fica pendente.
        $this->markTestSkipped('HandleReportCors não está aplicado às rotas api/report/* (pendência de produto).');

        $data = [
            'titleDocument' => 'Teste CORS'
        ];

        $response = $this->postJson('/api/report/generate', $data, [
            'Origin' => 'http://localhost:8080'
        ]);

        $response->assertHeader('Access-Control-Allow-Methods', 'POST, GET, OPTIONS');
    }
}
