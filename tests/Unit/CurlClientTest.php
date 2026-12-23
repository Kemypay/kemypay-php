<?php

declare(strict_types=1);

namespace KemyPay\Tests\Unit;

use KemyPay\Exception\ApiConnectionException;
use KemyPay\Exception\AuthenticationException;
use KemyPay\Http\CurlClient;
use KemyPay\Http\NetworkException;
use KemyPay\KemyPayClient;
use Nyholm\Psr7\Request;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

/**
 * The default curl client against a fake API served locally by the PHP built-in server (no Internet, no real key).
 */
#[RequiresPhpExtension('curl')]
final class CurlClientTest extends TestCase
{
    private const KEY = 'sk_test_local_fake_server_only';

    /** @var resource|null */
    private static $process = null;
    private static string $base = '';

    public static function setUpBeforeClass(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            self::markTestSkipped('No free local port.');
        }
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        $port = (int) substr($name, strrpos($name, ':') + 1);

        $router = dirname(__DIR__) . '/Fixtures/fake-api-server.php';
        $process = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, $router],
            [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );
        if (!is_resource($process)) {
            self::markTestSkipped('Could not start the PHP built-in server.');
        }
        self::$process = $process;
        self::$base = 'http://127.0.0.1:' . $port . '/v1';

        for ($i = 0; $i < 100; ++$i) {
            $conn = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if ($conn !== false) {
                fclose($conn);

                return;
            }
            usleep(50_000);
        }
        self::markTestSkipped('The PHP built-in server did not start.');
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$process)) {
            proc_terminate(self::$process);
            proc_close(self::$process);
        }
    }

    public function testARealHttpRoundTrip(): void
    {
        $client = new KemyPayClient(self::KEY, ['api_base' => self::$base, 'timeout' => 5]);
        $session = $client->paymentSessions->create(['amount' => '49.00', 'currency' => 'USD'], ['request_id' => 'curl-test-0001']);

        self::assertSame('49.00', $session->amount);
        self::assertSame(201, $session->lastResponse()?->httpStatus);
        self::assertSame('curl-test-0001', $session->lastResponse()->requestId);
        $echo = $session['echo'];
        self::assertIsArray($echo);
        self::assertSame('POST', $echo['method']);
        self::assertSame('application/json', $echo['content_type']);
        self::assertIsArray($echo['headers']);
        self::assertSame('Bearer ' . self::KEY, $echo['headers']['authorization']);
        self::assertIsString($echo['headers']['user-agent']);
        self::assertStringStartsWith('KemyPay-SDK/php/', $echo['headers']['user-agent']);
        self::assertArrayNotHasKey('expect', $echo['headers']);
    }

    public function testAnErrorAnswerIsTyped(): void
    {
        $client = new KemyPayClient(self::KEY, ['api_base' => self::$base, 'max_retries' => 0]);
        try {
            $client->cryptoAssets->list();
            self::fail('Expected an exception.');
        } catch (AuthenticationException $e) {
            self::assertSame('AUTHENTICATION_FAILED', $e->getErrorCode());
            self::assertSame('srv-req-0001', $e->getRequestId());
        }
    }

    public function testATimeoutIsANetworkErrorMarkedAsTimeout(): void
    {
        $curl = new CurlClient(0.5, 1);
        try {
            $curl->sendRequest(new Request('GET', self::$base . '/slow'));
            self::fail('Expected an exception.');
        } catch (NetworkException $e) {
            self::assertTrue($e->isTimeout());
        }

        $client = new KemyPayClient(self::KEY, ['api_base' => self::$base, 'http_client' => $curl, 'max_retries' => 0]);
        $this->expectException(ApiConnectionException::class);
        $this->expectExceptionMessage('in time');
        $client->paymentSessions->retrieve('../slow');
    }

    public function testRedirectsAreNotFollowed(): void
    {
        $response = (new CurlClient(5, 1))->sendRequest(new Request('GET', self::$base . '/redirect'));
        self::assertSame(302, $response->getStatusCode());
        self::assertSame('https://example.com/elsewhere', $response->getHeaderLine('Location'));
    }

    public function testConnectionRefused(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($socket);
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket); // nobody listens on this port any more

        $this->expectException(NetworkException::class);
        (new CurlClient(2, 1))->sendRequest(new Request('GET', 'http://' . $name . '/v1/x'));
    }
}
