<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use Illuminate\Support\Facades\Schema;
use Modules\ZatcaIntegrationKsa\Entities\ZatcaDocument;

class ZatcaDocumentLock
{
    public function isLocked(string $sourceType, int $sourceId): bool
    {
        return Schema::hasTable('zatca_ksa_documents')
            && ZatcaDocument::query()
                ->where('source_type', $sourceType)
                ->where('source_id', $sourceId)
                ->exists();
    }
}
