<?php

declare(strict_types=1);

namespace ContaoIsotopePaytweakBundle\Paytweak;

use Isotope\CoreBundle\Util\FloatComparator;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Paytweak API client (replaces the vendor PHP wrapper).
 *
 * @see https://api.paytweak.dev/doc/en/
 */
class PaytweakClient
{
    public function __construct(private readonly HttpClientInterface $httpClient)
    {
    }

    /**
     * Creates a payment link, returns the API response (url, order_id, qrcode).
     */
    public function createLink(Credentials $credentials, array $data): array
    {
        $response = $this->request($credentials, 'POST', 'links', ['body' => $data]);

        if (empty($response['url'])) {
            throw new PaytweakException('Paytweak did not return a link URL', $response['code'] ?? null);
        }

        return $response;
    }

    /**
     * Returns the links matching the order_id, indexed by link ID.
     */
    public function findLinksByOrderId(Credentials $credentials, string $orderId): array
    {
        $response = $this->request($credentials, 'GET', 'links', ['query' => ['order_id' => $orderId]]);

        return array_filter($response, static fn ($link): bool => \is_array($link) && ($link['order_id'] ?? null) === $orderId);
    }

    /**
     * Webhooks are not signed: the only trusted source is the API.
     */
    public function isLinkPaid(Credentials $credentials, string $orderId, float $amount): bool
    {
        foreach ($this->findLinksByOrderId($credentials, $orderId) as $link) {
            $paidAmount = $link['payment_info']['paid_amount'] ?? null;

            if ('1' === (string) ($link['paid'] ?? '') && is_numeric($paidAmount) && FloatComparator::equals((float) $paidAmount, $amount)) {
                return true;
            }
        }

        return false;
    }

    private function request(Credentials $credentials, string $method, string $path, array $options = []): array
    {
        $options['headers'] = ['Paytweak-Token' => $this->authenticate($credentials)];

        return $this->send($method, $credentials->getApiUrl().$path, $options);
    }

    /**
     * hello (public key) → security token, verify (token + private key) → work token.
     */
    private function authenticate(Credentials $credentials): string
    {
        if (!$credentials->isComplete()) {
            throw new PaytweakException('Paytweak keys are missing');
        }

        $hello = $this->send('GET', $credentials->getApiUrl().'hello', [
            'headers' => ['Paytweak-API-KEY' => $credentials->publicKey],
        ]);

        if (empty($hello['Paytweak-Security-Token'])) {
            throw new PaytweakException('Paytweak authentication failed: '.($hello['message'] ?? 'no security token'), $hello['code'] ?? null);
        }

        $verify = $this->send('GET', $credentials->getApiUrl().'verify', [
            'headers' => ['Paytweak-USER-TOKEN' => base64_encode(trim((string) $hello['Paytweak-Security-Token']).$credentials->privateKey)],
        ]);

        if (empty($verify['Paytweak-Work-Token'])) {
            throw new PaytweakException('Paytweak authentication failed: '.($verify['message'] ?? 'no work token'), $verify['code'] ?? null);
        }

        return (string) $verify['Paytweak-Work-Token'];
    }

    private function send(string $method, string $url, array $options): array
    {
        try {
            // TLS peer and host are verified by default
            $content = $this->httpClient->request($method, $url, $options)->getContent(false);
        } catch (ExceptionInterface $e) {
            throw new PaytweakException('Paytweak request failed: '.$e->getMessage(), null, $e);
        }

        $data = json_decode($content, true);

        if (!\is_array($data)) {
            throw new PaytweakException('Paytweak returned an invalid response');
        }

        if (isset($data['code']) && 'OK' !== $data['code'] && !isset($data['Paytweak-Security-Token']) && !isset($data['Paytweak-Work-Token'])) {
            throw new PaytweakException('Paytweak error: '.($data['message'] ?? $data['code']), (string) $data['code']);
        }

        return $data;
    }
}
