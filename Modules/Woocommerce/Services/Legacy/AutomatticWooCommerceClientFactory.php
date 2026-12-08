<?php

namespace Modules\Woocommerce\Services\Legacy;

use Automattic\WooCommerce\Client;
use Modules\Woocommerce\Contracts\WooCommerceClient;
use Modules\Woocommerce\Contracts\WooCommerceClientFactory;
use Modules\Woocommerce\Models\WoocommerceSetting;
use Modules\Woocommerce\Services\WooCommerceEndpointPolicy;

final class AutomatticWooCommerceClientFactory implements WooCommerceClientFactory
{
    public function __construct(private readonly WooCommerceEndpointPolicy $endpoints) {}

    public function make(WoocommerceSetting $setting): WooCommerceClient
    {
        $target = $this->endpoints->connection((string) $setting->woocomerce_app_url);
        $client = new Client($target['url'], $setting->woocomerce_consumer_key, $setting->woocomerce_consumer_secret, [
            'wp_api'=>true, 'version'=>'wc/v3', 'timeout'=>15, 'verify_ssl'=>true,
        ]);
        $addresses=array_map(fn($ip)=>str_contains($ip,':')?'['.$ip.']':$ip,$target['addresses']);
        $client->http->setCustomCurlOptions([
            CURLOPT_RESOLVE=>[$target['host'].':'.$target['port'].':'.implode(',',$addresses)],
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
            CURLOPT_PROXY=>'',CURLOPT_SSL_VERIFYHOST=>2,
        ]);
        return new AutomatticWooCommerceClient($client);
    }
}
