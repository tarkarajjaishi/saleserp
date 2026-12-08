<?php

namespace Modules\ZatcaIntegrationKsa\Contracts;

use Modules\ZatcaIntegrationKsa\Entities\ZatcaEgsUnit;
use Modules\ZatcaIntegrationKsa\Entities\ZatcaDocument;

interface ZatcaEngine
{
    public function generateCsr(ZatcaEgsUnit $egs): array;

    public function requestComplianceCsid(ZatcaEgsUnit $egs, string $otp): array;

    public function runComplianceChecks(ZatcaEgsUnit $egs): array;

    public function requestProductionCsid(ZatcaEgsUnit $egs): array;

    public function renewProductionCsid(ZatcaEgsUnit $egs, string $otp): array;

    public function signDocument(ZatcaDocument $document, ZatcaEgsUnit $egs): array;

    public function submitDocument(ZatcaDocument $document, ZatcaEgsUnit $egs): array;

    public function packageVersion(): string;
}
