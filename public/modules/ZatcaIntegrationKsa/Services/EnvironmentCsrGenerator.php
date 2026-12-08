<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use Corecave\Zatca\Certificate\CsrGenerator;
use Corecave\Zatca\Enums\Environment;
use RuntimeException;

class EnvironmentCsrGenerator extends CsrGenerator
{
    public function __construct(private readonly Environment $environment)
    {
        parent::__construct();
    }

    protected function buildOpensslConfig(array $config): string
    {
        $opensslConfig = parent::buildOpensslConfig($config);

        // Corecave 1.2.0 fixes this value to the production template. ZATCA's
        // Simulation portal requires PREZATCA before the CSR is signed.
        if ($this->environment === Environment::SIMULATION) {
            $opensslConfig = str_replace(
                'certificateTemplateName = ASN1:PRINTABLESTRING:ZATCA-Code-Signing',
                'certificateTemplateName = ASN1:PRINTABLESTRING:PREZATCA-Code-Signing',
                $opensslConfig,
                $replacements
            );

            if ($replacements !== 1) {
                throw new RuntimeException('Unable to configure the ZATCA Simulation CSR template.');
            }
        }

        return $opensslConfig;
    }
}
