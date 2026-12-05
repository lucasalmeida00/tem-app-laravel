<?php

use App\Services\BusinessCompletionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A regra de "cadastro completo" mudou (CPF opcional, CNPJ só para empresa formal),
     * mas `is_complete` só é recalculado quando o questionário é salvo. Recalcula todos
     * os empreendimentos já gravados, inclusive os excluídos, sem mexer em `updated_at`.
     */
    public function up(): void
    {
        DB::table('business')
            ->select(['id', 'is_complete', 'business_data_json'])
            ->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $data = json_decode($row->business_data_json ?: '', true);
                    $isComplete = BusinessCompletionService::isBusinessComplete(is_array($data) ? $data : null);

                    if ((bool) $row->is_complete !== $isComplete) {
                        DB::table('business')->where('id', $row->id)->update(['is_complete' => $isComplete]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Sem volta: o valor anterior vinha de uma regra desatualizada.
    }
};
