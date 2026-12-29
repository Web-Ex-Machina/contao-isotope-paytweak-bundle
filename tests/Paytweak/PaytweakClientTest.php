<?php

declare(strict_types=1);

namespace ContaoIsotopePaytweakBundle\Tests\Paytweak;

use ContaoIsotopePaytweakBundle\Paytweak\Credentials;
use ContaoIsotopePaytweakBundle\Paytweak\PaytweakClient;
use ContaoIsotopePaytweakBundle\Paytweak\PaytweakException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class PaytweakClientTest extends TestCase
{
    private array $requests = [];

    public function testAuthenticatesThenCreatesLink(): void
    {
        $client = $this->createClient([
            ['url' => 'https://ptweak.co/AAAA', 'order_id' => 'uuid-1', 'code' => 'OK'],
        ]);

        $link = $client->createLink(new Credentials('pub', 'priv', true), ['order_id' => 'uuid-1', 'amount' => '12.50']);

        $this->assertSame('https://ptweak.co/AAAA', $link['url']);
        $this->assertCount(3, $this->requests);

        [$hello, $verify, $post] = $this->requests;

        $this->assertSame('https://api.paytweak.dev/v1/hello', $hello['url']);
        $this->assertContains('Paytweak-API-KEY: pub', $hello['headers']);
        $this->assertSame('https://api.paytweak.dev/v1/verify', $verify['url']);
        $this->assertContains('Paytweak-USER-TOKEN: '.base64_encode('SEC'.'priv'), $verify['headers']);
        $this->assertSame('POST', $post['method']);
        $this->assertSame('https://api.paytweak.dev/v1/links', $post['url']);
        $this->assertContains('Paytweak-Token: WORK', $post['headers']);
        $this->assertSame('order_id=uuid-1&amount=12.50', $post['body']);
    }

    public function testProdUsesComApi(): void
    {
        $client = $this->createClient([['url' => 'https://ptweak.co/AAAA', 'code' => 'OK']]);
        $client->createLink(new Credentials('pub', 'priv', false), []);

        $this->assertStringStartsWith('https://api.paytweak.com/v1/', $this->requests[0]['url']);
    }

    public function testAuthFailureThrows(): void
    {
        $client = new PaytweakClient(new MockHttpClient([
            new MockResponse((string) json_encode(['code' => '403', 'message' => 'AUTH FAILURE'])),
        ]));

        try {
            $client->createLink(new Credentials('pub', 'bad', true), []);
            $this->fail('Exception expected');
        } catch (PaytweakException $e) {
            $this->assertSame('403', $e->apiCode);
        }
    }

    public function testMissingKeysThrow(): void
    {
        $this->expectException(PaytweakException::class);

        (new PaytweakClient(new MockHttpClient()))->createLink(new Credentials('', '', true), []);
    }

    #[DataProvider('linkProvider')]
    public function testIsLinkPaid(array $links, float $amount, bool $expected): void
    {
        $client = $this->createClient([$links]);

        $this->assertSame($expected, $client->isLinkPaid(new Credentials('pub', 'priv', true), 'uuid-1', $amount));
        $this->assertStringContainsString('links?order_id=uuid-1', $this->requests[2]['url']);
    }

    public static function linkProvider(): iterable
    {
        $paid = ['id' => 'AAAA', 'order_id' => 'uuid-1', 'paid' => '1', 'payment_info' => ['paid_amount' => '12.50']];

        yield 'paid with right amount' => [['AAAA' => $paid], 12.5, true];
        yield 'paid with wrong amount' => [['AAAA' => $paid], 99.0, false];
        yield 'not paid' => [['AAAA' => ['paid' => '0'] + $paid], 12.5, false];
        yield 'other order_id' => [['AAAA' => ['order_id' => 'uuid-2'] + $paid], 12.5, false];
        yield 'no payment info' => [['AAAA' => ['id' => 'AAAA', 'order_id' => 'uuid-1', 'paid' => '1']], 12.5, false];
        yield 'no link' => [[], 12.5, false];
    }

    /**
     * Mock: hello → verify → given responses.
     */
    private function createClient(array $responses): PaytweakClient
    {
        $bodies = [
            ['Paytweak-Security-Token' => 'SEC'],
            ['Paytweak-Work-Token' => 'WORK'],
            ...$responses,
        ];

        $this->requests = [];

        $factory = function (string $method, string $url, array $options) use (&$bodies): MockResponse {
            $this->requests[] = [
                'method' => $method,
                'url' => $url,
                'headers' => $options['headers'] ?? [],
                'body' => $options['body'] ?? '',
            ];

            return new MockResponse((string) json_encode(array_shift($bodies)));
        };

        return new PaytweakClient(new MockHttpClient($factory));
    }
}
