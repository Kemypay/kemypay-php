<?php

declare(strict_types=1);

namespace KemyPay\Service;

use KemyPay\Resource\CryptoAsset;

/**
 * The cryptos and networks your key can use right now.
 *
 * @see https://docs.kemypay.com/guides/crypto/overview
 */
final class CryptoAssetService extends AbstractService
{
    /**
     * Lists the pairs (`currency` + `network`) open for your key (`GET /crypto/assets`). With a test key, `testnet`
     * gives the test network used; pairs without a test network are not listed.
     *
     * @param array{request_id?: string} $options
     *
     * @return list<CryptoAsset>
     */
    public function list(array $options = []): array
    {
        $response = $this->requestor->request('GET', '/crypto/assets', null, null, $options);

        return array_map(static fn (array $d): CryptoAsset => CryptoAsset::fromArray($d, $response->info), $response->objects());
    }
}
