<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use Composer\InstalledVersions;
use Corecave\Zatca\Certificate\Certificate;
use Corecave\Zatca\Enums\Environment;
use Corecave\Zatca\Client\ZatcaClient;
use Corecave\Zatca\Enums\PaymentMethod;
use Corecave\Zatca\Enums\VatCategory;
use Corecave\Zatca\Exceptions\ApiException;
use Corecave\Zatca\Invoice\InvoiceBuilder;
use Corecave\Zatca\Qr\QrGenerator;
use Modules\ZatcaIntegrationKsa\Services\SaleProUblGenerator as UblGenerator;
use Corecave\Zatca\Xml\XmlSigner;
use Modules\ZatcaIntegrationKsa\Services\SaleProXmlValidator as XmlValidator;
use Modules\ZatcaIntegrationKsa\Contracts\ZatcaEngine;
use Modules\ZatcaIntegrationKsa\Entities\ZatcaDocument;
use Modules\ZatcaIntegrationKsa\Entities\ZatcaEgsUnit;
use RuntimeException;
use Illuminate\Support\Str;

class CorecaveZatcaEngine implements ZatcaEngine
{
    public function generateCsr(ZatcaEgsUnit $egs): array
    {
        return (new EnvironmentCsrGenerator(Environment::from($egs->environment)))->generateWithSerial(
            companyName: $this->serialSafe($egs->organization_name),
            version: $egs->solution_version,
            uuid: $egs->egs_uuid,
            config: $this->csrConfig($egs)
        );
    }

    public function requestComplianceCsid(ZatcaEgsUnit $egs, string $otp): array
    {
        $keyMaterial = filled($egs->csr) && filled($egs->private_key)
            ? [
                'csr' => $egs->csr,
                'private_key' => $egs->private_key,
                'public_key' => $egs->public_key,
            ]
            : $this->generateCsr($egs);

        $response = $this->client($egs)->requestComplianceCsid($keyMaterial['csr'], $otp);

        return [
            'response' => $response,
            'key_material' => $keyMaterial,
        ];
    }

    public function requestProductionCsid(ZatcaEgsUnit $egs): array
    {
        if (! filled($egs->compliance_certificate)
            || ! filled($egs->compliance_secret)
            || ! filled($egs->compliance_request_id)
            || ! filled($egs->private_key)) {
            throw new RuntimeException('A valid compliance certificate is required before requesting a production CSID.');
        }

        $client = $this->client($egs);
        $client->setCertificate(new Certificate(
            type: 'compliance',
            certificate: $this->decodeToken($egs->compliance_certificate),
            privateKey: $egs->private_key,
            secret: $egs->compliance_secret,
            requestId: $egs->compliance_request_id
        ));

        $response = $client->requestProductionCsid($egs->compliance_request_id);
        $certificate = Certificate::fromApiResponse($response, $egs->private_key, 'production');
        $response['_certificate_expires_at'] = $certificate->getExpiresAt()?->toDateTimeString();

        return $response;
    }

    public function renewProductionCsid(ZatcaEgsUnit $egs, string $otp): array
    {
        if (! $egs->isProductionReady()) {
            throw new RuntimeException('An active Production CSID is required before renewal.');
        }

        $newKeys = $this->generateCsr($egs);
        $client = $this->client($egs);
        $client->setCertificate($this->productionCertificate($egs));
        $response = $client->renewProductionCsid($newKeys['csr'], $otp);
        $certificate = Certificate::fromApiResponse($response, $newKeys['private_key'], 'production');
        $response['_certificate_expires_at'] = $certificate->getExpiresAt()?->toDateTimeString();

        return [
            'response' => $response,
            'key_material' => $newKeys,
        ];
    }

    public function runComplianceChecks(ZatcaEgsUnit $egs): array
    {
        $samples = ZatcaComplianceRequirements::samples((string) $egs->invoice_types);
        if (! filled($egs->compliance_certificate) || ! filled($egs->compliance_secret) || ! filled($egs->private_key)) {
            throw new RuntimeException('Request a compliance CSID before running the compliance invoice checks.');
        }

        $certificate = new Certificate(
            type: 'compliance',
            certificate: $this->decodeToken($egs->compliance_certificate),
            privateKey: $egs->private_key,
            secret: $egs->compliance_secret,
            requestId: $egs->compliance_request_id
        );
        $client = $this->client($egs);
        $client->setCertificate($certificate);
        $generator = new UblGenerator;
        $signer = new XmlSigner;
        $pih = 'NWZlY2ViNjZmZmMzNmY3Y2QzOTAzNmQ5MmUyOWZjNjBlOTA4ODNlMTNkNjUwNWQ2Njc0N2ZhZDc2YzM4OWQ1MA==';
        $results = [];

        foreach ($samples as $index => [$name, $type, $simplified]) {
            $builder = match ($type) {
                'credit' => InvoiceBuilder::creditNote($simplified),
                'debit' => InvoiceBuilder::debitNote($simplified),
                default => $simplified ? InvoiceBuilder::simplified() : InvoiceBuilder::standard(),
            };
            $uuid = (string) Str::uuid();
            $issueAt = now(config('zatcaintegrationksa.timezone', 'Asia/Riyadh'));
            $builder->setUuid($uuid)
                ->setInvoiceNumber('SP-COMP-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT))
                ->setIssueDate($issueAt)
                ->setSupplyDate($issueAt)
                ->setCurrency('SAR')
                ->setIcv($index + 1)
                ->setPreviousInvoiceHash($pih)
                ->setSeller($this->seller($egs))
                ->setPaymentMethod(PaymentMethod::CASH)
                ->addLineItem([
                    'name' => 'Compliance test item',
                    'quantity' => 1,
                    'unit_price' => 100,
                    'unit_code' => 'PCE',
                    'vat_category' => VatCategory::STANDARD,
                    'vat_rate' => 15,
                ]);

            if (! $simplified) {
                $builder->setBuyer($this->complianceBuyer());
            }
            if ($type !== 'invoice') {
                $builder->setOriginalInvoice('SP-COMP-ORIGINAL')->setReason('Compliance test adjustment');
            }

            $invoice = $builder->build();
            $xml = $generator->generate($invoice);
            (new XmlValidator)->validate($xml);
            $hash = $signer->generateInvoiceHash($xml);
            $invoice->setHash($hash);
            $signedXml = $signer->sign($xml, $certificate->getPrivateKey(), $certificate->getCertificatePem());
            // ZATCA's compliance endpoint expects the complete signed sample,
            // including the Phase 2 TLV QR payload, for each supported document type.
            $qr = (new QrGenerator)->generate(
                $invoice,
                $signer->getSignatureValue($signedXml),
                $certificate->getPublicKeyRaw(),
                $certificate->getCertificateSignature()
            );
            $signedXml = $generator->addQrCode($signedXml, $qr);

            try {
                $response = $client->submitComplianceInvoice($signedXml, $hash, $uuid);
            } catch (ApiException $exception) {
                $results[$name] = [
                    'passed' => false,
                    'status' => 'HTTP_'.$exception->getCode(),
                    'warnings' => $exception->getZatcaWarnings(),
                    'errors' => $exception->getZatcaErrors() ?: [[
                        'code' => 'HTTP_'.$exception->getCode(),
                        'message' => $exception->getMessage(),
                        'status' => 'ERROR',
                    ]],
                ];
                $pih = $hash;

                continue;
            }

            $errors = data_get($response, 'validationResults.errorMessages', []);
            $validationStatus = strtoupper((string) data_get($response, 'validationResults.status', ''));
            $passed = $errors === [] && in_array($validationStatus, ['PASS', 'WARNING'], true);
            $results[$name] = [
                'passed' => $passed,
                'status' => $validationStatus ?: 'UNKNOWN',
                'warnings' => data_get($response, 'validationResults.warningMessages', []),
                'errors' => $errors,
            ];
            $pih = $hash;
        }

        return [
            'passed' => ZatcaComplianceRequirements::passed((string) $egs->invoice_types, $results),
            'checks' => $results,
        ];
    }

    public function signDocument(ZatcaDocument $document, ZatcaEgsUnit $egs): array
    {
        $this->assertEnvironmentAllowed($egs);
        $certificate = $this->productionCertificate($egs);
        $invoice = $this->buildInvoice(
            $document,
            $egs,
            $this->sellerVatForCertificate($egs, $certificate)
        );
        $snapshot = $document->snapshot;

        $expectedTotal = round((float) data_get($snapshot, 'totals.grand_total'), 2);
        $expectedVat = round((float) data_get($snapshot, 'totals.vat_total'), 2);
        if (number_format($invoice->getTotalWithVat(), 2, '.', '') !== number_format($expectedTotal, 2, '.', '')
            || number_format($invoice->getTotalVat(), 2, '.', '') !== number_format($expectedVat, 2, '.', '')) {
            throw new RuntimeException(sprintf(
                'ZATCA preflight totals do not match the transaction (XML %.2f/%.2f VAT; transaction %.2f/%.2f VAT). Order-level discounts, charges, or tax rules must be mapped before submission.',
                $invoice->getTotalWithVat(),
                $invoice->getTotalVat(),
                $expectedTotal,
                $expectedVat
            ));
        }

        $generator = new UblGenerator;
        $signer = new XmlSigner;
        $unsignedXml = $document->invoice_subtype === 'standard'
            ? $generator->generateForClearance($invoice)
            : $generator->generate($invoice);
        (new XmlValidator)->validate($unsignedXml);
        $hash = $signer->generateInvoiceHash($unsignedXml);
        $invoice->setHash($hash);
        $signedXml = $signer->sign(
            $unsignedXml,
            $certificate->getPrivateKey(),
            $certificate->getCertificatePem()
        );

        $qrCode = null;
        if ($document->invoice_subtype === 'simplified') {
            $qrCode = (new QrGenerator)->generate(
                $invoice,
                $signer->getSignatureValue($signedXml),
                $certificate->getPublicKeyRaw(),
                $certificate->getCertificateSignature()
            );
            $signedXml = $generator->addQrCode($signedXml, $qrCode);
        }

        return compact('unsignedXml', 'signedXml', 'hash', 'qrCode');
    }

    public function submitDocument(ZatcaDocument $document, ZatcaEgsUnit $egs): array
    {
        $this->assertEnvironmentAllowed($egs);
        if (blank($document->signed_xml) || blank($document->invoice_hash)) {
            throw new RuntimeException('The document must be signed before it can be submitted.');
        }

        $client = $this->client($egs);
        $client->setCertificate($this->productionCertificate($egs));

        if ($document->invoice_subtype === 'simplified') {
            $response = $client->reportInvoice($document->signed_xml, $document->invoice_hash, $document->uuid);
            $apiStatus = strtoupper((string) ($response['reportingStatus'] ?? $response['status'] ?? 'UNKNOWN'));
            $accepted = in_array($apiStatus, ['REPORTED', 'SUCCESS', 'PASS'], true);

            return [
                'accepted' => $accepted,
                'status' => $accepted ? 'reported' : 'rejected',
                'response' => $response,
                'signed_xml' => $document->signed_xml,
                'cleared_xml' => null,
                'qr_code' => $document->qr_code,
                'warnings' => data_get($response, 'validationResults.warningMessages', []),
                'errors' => data_get($response, 'validationResults.errorMessages', []),
            ];
        }

        $response = $client->clearInvoice($document->signed_xml, $document->invoice_hash, $document->uuid);

        return $this->clearanceResult($document, $response);
    }

    private function clearanceResult(ZatcaDocument $document, array $response): array
    {
        $apiStatus = strtoupper((string) ($response['clearanceStatus'] ?? $response['status'] ?? 'UNKNOWN'));
        $errors = data_get($response, 'validationResults.errorMessages', []);
        $accepted = in_array($apiStatus, ['CLEARED', 'SUCCESS', 'PASS'], true) && $errors === [];
        $clearedXml = null;
        $qrCode = null;
        if ($accepted) {
            $clearedXml = $this->decodeClearedInvoice($response['clearedInvoice'] ?? null);
            // Never substitute our submitted XML for the authority's cleared copy.
            // A transport/incomplete-response failure remains retryable with the same UUID.
            if ($clearedXml === null || preg_match('/<!DOCTYPE|<!ENTITY/i', $clearedXml)) {
                throw new RuntimeException('ZATCA clearance returned no usable cleared invoice. Retry the existing document; do not create a replacement sale.');
            }
            $dom = new \DOMDocument;
            $previous = libxml_use_internal_errors(true);
            try {
                $loaded = $dom->loadXML($clearedXml, LIBXML_NONET);
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
            $xpath = new \DOMXPath($dom);
            $xpath->registerNamespace('inv', 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2');
            $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
            if (! $loaded
                || $xpath->evaluate('string(/inv:Invoice/cbc:UUID)') !== (string) $document->uuid
                || $xpath->evaluate('string(/inv:Invoice/cbc:ID)') !== (string) $document->invoice_number) {
                throw new RuntimeException('ZATCA clearance returned an invalid or different invoice. Retry the existing document; do not create a replacement sale.');
            }
            $qrCode = (new UblGenerator)->extractQrCode($clearedXml);
            if (! is_string($qrCode) || trim($qrCode) === '') {
                throw new RuntimeException('ZATCA clearance returned no invoice QR. Retry the existing document; do not create a replacement sale.');
            }
        }

        return [
            'accepted' => $accepted,
            'status' => $accepted ? 'cleared' : 'rejected',
            'response' => $response,
            'signed_xml' => $document->signed_xml,
            'cleared_xml' => $clearedXml,
            'qr_code' => $qrCode,
            'warnings' => data_get($response, 'validationResults.warningMessages', []),
            'errors' => $errors,
        ];
    }

    public function packageVersion(): string
    {
        return InstalledVersions::getPrettyVersion('corecave/laravel-zatca') ?? 'unknown';
    }

    private function client(ZatcaEgsUnit $egs): ZatcaClient
    {
        return new ZatcaClient(
            $egs->environment,
            config('zatcaintegrationksa.http', [])
        );
    }

    private function buildInvoice(
        ZatcaDocument $document,
        ZatcaEgsUnit $egs,
        ?string $sellerVatNumber = null
    ): \Corecave\Zatca\Contracts\InvoiceInterface
    {
        $snapshot = $document->snapshot;
        $plan = (new ZatcaSnapshotPricing)->validate($snapshot, (string) $document->document_type);
        $categorized = in_array($snapshot['schema_version'] ?? null, [4, 5, 6, 7, 8, 9], true);
        $simplified = $document->invoice_subtype === 'simplified';

        if ($simplified && ! in_array($egs->invoice_types, ['0100', '1100'], true)) {
            throw new RuntimeException('This EGS certificate is not configured for simplified B2C invoices.');
        }
        if (! $simplified && ! in_array($egs->invoice_types, ['1000', '1100'], true)) {
            throw new RuntimeException('This EGS certificate is not configured for standard B2B invoices.');
        }

        $builder = match ($document->document_type) {
            'credit_note' => InvoiceBuilder::creditNote($simplified),
            'invoice' => $simplified ? InvoiceBuilder::simplified() : InvoiceBuilder::standard(),
            default => throw new RuntimeException('This fiscal document type is not supported by the transaction adapter.'),
        };

        $builder->setUuid($document->uuid)
            ->setInvoiceNumber($document->invoice_number)
            ->setIssueDate((string) data_get($snapshot, 'issue_at'))
            ->setSupplyDate((string) data_get($snapshot, 'supply_at', data_get($snapshot, 'issue_at')))
            ->setCurrency((string) data_get($snapshot, 'currency', 'SAR'))
            ->setIcv((int) $document->icv)
            ->setPreviousInvoiceHash($document->previous_hash)
            ->setSeller($this->seller($egs, $sellerVatNumber))
            ->setPaymentMethod($this->paymentMethod((string) data_get($snapshot, 'payment_method')));

        if (! $simplified) {
            $builder->setBuyer((array) data_get($snapshot, 'buyer'));
        }

        if ($document->document_type === 'credit_note') {
            $builder->setOriginalInvoice((string) data_get($snapshot, 'original_invoice_number'))
                ->setReason((string) data_get($snapshot, 'reason', 'Returned goods'));
        }

        foreach ((array) data_get($snapshot, 'lines', []) as $line) {
            $rate = (float) ($line['vat_rate'] ?? 0);
            if ($rate <= 0 && !$categorized) {
                throw new RuntimeException('Zero-rated, exempt, and out-of-scope items require a ZATCA exemption reason mapping before submission.');
            }
            $builder->addLineItem([
                ...($categorized ? ['id' => (int) $line['source_line_id']] : []),
                'name' => (string) $line['name'],
                'quantity' => (float) $line['quantity'],
                'unit_price' => (float) $line['unit_price'],
                'unit_code' => (string) ($line['unit_code'] ?: 'PCE'),
                'discount' => 0,
                'vat_category' => $categorized ? VatCategory::from($line['tax']['category']) : VatCategory::STANDARD,
                'vat_rate' => $rate,
                'identifiers' => $line['identifiers'] ?? [],
            ]);
        }

        $invoice = $builder->build();
        if ($categorized) { return new ZatcaCategorizedInvoice($invoice, $plan); }
        return $plan === null ? $invoice : new ZatcaAdjustedInvoice($invoice, $plan['document_adjustments']);
    }

    private function seller(ZatcaEgsUnit $egs, ?string $vatNumber = null): array
    {
        return [
            'name' => $egs->seller_name,
            'name_ar' => $egs->seller_name_ar,
            'vat_number' => $vatNumber ?: $egs->vat_number,
            'registration_number' => $egs->crn,
            // Let the pinned generator distinguish a unified 700 number from a CRN.
            'address' => [
                'street' => $egs->street,
                'building' => $egs->building_number,
                'additional_number' => $egs->additional_number,
                'district' => $egs->district,
                'city' => $egs->city,
                'postal_code' => $egs->postal_code,
                'country' => $egs->country_code,
            ],
        ];
    }

    private function sellerVatForCertificate(ZatcaEgsUnit $egs, Certificate $certificate): string
    {
        $parsed = openssl_x509_parse($certificate->getCertificatePem());
        $subjectValues = collect((array) ($parsed['subject'] ?? []))
            ->flatten()
            ->map(fn ($value): string => (string) $value)
            ->implode(' ');
        preg_match('/(?<!\d)(3\d{13}3)(?!\d)/', $subjectValues, $matches);
        $certificateVat = $matches[1] ?? null;

        if (! $certificateVat || hash_equals((string) $egs->vat_number, $certificateVat)) {
            return (string) $egs->vat_number;
        }

        if ($egs->environment === 'sandbox') {
            return $certificateVat;
        }

        throw new RuntimeException(
            'The Production CSID VAT identity does not match the configured EGS VAT number. Renew the credentials before submitting invoices.'
        );
    }

    private function complianceBuyer(): array
    {
        return [
            'name' => 'Compliance Buyer',
            // This must never match the seller VAT in a standard B2B sample.
            'vat_number' => '300000000000003',
            'registration_number' => '1234567890',
            'registration_scheme' => 'CRN',
            'address' => [
                'street' => 'King Fahd Road',
                'building' => '1234',
                'additional_number' => '5678',
                'district' => 'Al Olaya',
                'city' => 'Riyadh',
                'postal_code' => '12214',
                'country' => 'SA',
            ],
        ];
    }

    private function paymentMethod(string $value): PaymentMethod
    {
        $value = strtolower($value);

        return match (true) {
            str_contains($value, 'cash') => PaymentMethod::CASH,
            str_contains($value, 'card') => PaymentMethod::BANK_CARD,
            str_contains($value, 'bank') => PaymentMethod::BANK_TRANSFER,
            default => PaymentMethod::CREDIT,
        };
    }

    private function productionCertificate(ZatcaEgsUnit $egs): Certificate
    {
        if (! $egs->isProductionReady()) {
            throw new RuntimeException('The selected EGS does not have an active production CSID.');
        }

        return new Certificate(
            type: 'production',
            certificate: $this->decodeToken($egs->production_certificate),
            privateKey: $egs->private_key,
            secret: $egs->production_secret,
            requestId: $egs->compliance_request_id,
            issuedAt: $egs->certificate_issued_at,
            expiresAt: $egs->certificate_expires_at
        );
    }

    private function assertEnvironmentAllowed(ZatcaEgsUnit $egs): void
    {
        if ($egs->environment === 'production' && ! config('zatcaintegrationksa.production_enabled', false)) {
            throw new RuntimeException('Production submission is safety-locked. Complete simulation validation and explicitly enable ZATCA production in server configuration.');
        }
    }

    private function decodeClearedInvoice(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        if (str_starts_with(ltrim($value), '<')) {
            return $value;
        }

        $decoded = base64_decode($value, true);

        return $decoded !== false && str_starts_with(ltrim($decoded), '<') ? $decoded : null;
    }

    private function csrConfig(ZatcaEgsUnit $egs): array
    {
        return [
            'organization' => $egs->organization_name,
            'organization_unit' => $egs->organization_unit_name,
            'common_name' => $egs->common_name,
            'vat_number' => $egs->vat_number,
            'invoice_types' => $egs->invoice_types,
            'serial_number' => $egs->egs_serial_number,
            'location' => [
                'building' => $egs->building_number,
                'street' => $egs->street,
                'city' => $egs->city,
                'district' => $egs->district,
                'postal_code' => $egs->postal_code,
                'additional_number' => $egs->additional_number,
            ],
            'business_category' => $egs->business_category,
        ];
    }

    private function serialSafe(string $value): string
    {
        $cleaned = preg_replace('/[^A-Za-z0-9_-]/', '', $value);

        return substr($cleaned ?: 'SalePro', 0, 50);
    }

    private function decodeToken(string $token): string
    {
        $decoded = base64_decode($token, true);

        return $decoded === false ? $token : $decoded;
    }
}
