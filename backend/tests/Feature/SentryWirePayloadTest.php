<?php

namespace Tests\Feature;

use App\Console\Commands\HowlerSentryTest;
use Illuminate\Support\Facades\Route;
use Sentry\Event;
use Sentry\HttpClient\Request;
use Sentry\Options;
use Sentry\SentrySdk;
use Sentry\Serializer\PayloadSerializer;
use Sentry\State\HubInterface;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;
use Tests\TestCase;

/**
 * What would really leave this server in an error report, checked on the wire format and not on a hand-made event.
 *
 * A request that carries everything an error tool likes to collect (a token in the path, a message in the body, a cookie,
 * an authorization header, a client address) fails inside the real application. The real Sentry client, configured by
 * config/sentry.php, builds the report, and the transport that would send it is replaced by one that keeps the exact
 * serialized payload. That is what is searched, so it covers the scrubber, the SDK options and the integration together.
 * (SentryScrubberTest covers the scrubber alone; docs/guides/DEPLOYMENT.md section 7 is the check with the real service.)
 */
class SentryWirePayloadTest extends TestCase
{
    private const TOKEN = 'AbCdEfGhIjKlMnOpQrStUv'; // 22 characters, the shape of a real token

    private const MESSAGE = 'RONALD WEASLEY HOW DARE YOU';

    private const IP = '203.0.113.77';

    private const COOKIE = 'howler_session=cookie-secret-value';

    private const AUTH = 'Bearer authorization-secret-value';

    /** @var list<string> */
    private array $payloads = [];

    protected function setUp(): void
    {
        parent::setUp();

        $payloads = &$this->payloads;
        $transport = new class($payloads) implements TransportInterface
        {
            public function __construct(private array &$payloads) {}

            public function send(Event $event): Result
            {
                $this->payloads[] = (new PayloadSerializer(new Options))->serialize($event);

                return new Result(ResultStatus::success(), $event);
            }

            public function close(?int $timeout = null): Result
            {
                return new Result(ResultStatus::success());
            }
        };

        config([
            'sentry.dsn' => 'https://publickey@o0.ingest.sentry.io/1',
            'sentry.transport' => $transport,
        ]);
        $this->app->forgetInstance(HubInterface::class);
        $this->app->forgetInstance('sentry');
        SentrySdk::setCurrentHub($this->app->make(HubInterface::class));
    }

    public function test_a_failing_request_reports_the_bug_and_nothing_the_product_keeps_secret(): void
    {
        // the token is in the path and in the exception text; the message is in the body and is the argument of a call in the stack
        Route::post('/api/howlers/{token}/boom', fn (string $token) => $this->failWhileHolding(self::MESSAGE, $token));

        $this->withHeaders(['Cookie' => self::COOKIE, 'Authorization' => self::AUTH, 'X-Forwarded-For' => self::IP])
            ->withServerVariables(['REMOTE_ADDR' => self::IP])
            ->postJson('/api/howlers/'.self::TOKEN.'/boom?t='.self::TOKEN, ['message' => self::MESSAGE])
            ->assertStatus(500);

        $this->assertNotEmpty($this->payloads, 'the error never reached the transport: the test would prove nothing');
        $wire = implode("\n", $this->payloads);

        foreach ([self::TOKEN, self::MESSAGE, self::IP, 'cookie-secret-value', 'authorization-secret-value'] as $secret) {
            $this->assertStringNotContainsString($secret, $wire, "leaked into the report: {$secret}");
        }
        $this->assertStringNotContainsString('"ip_address"', $wire);
        $this->assertStringNotContainsString('"breadcrumbs"', $wire);
        // and what finds the bug is still there
        $this->assertStringContainsString('RuntimeException', $wire);
        $this->assertStringContainsString('/api/howlers/[token]/boom', str_replace('\\/', '/', $wire)); // JSON escapes the slashes
    }

    private function failWhileHolding(string $message, string $token): never
    {
        throw new \RuntimeException('could not open '.$token);
    }

    public function test_the_howler_test_command_sends_a_scrubbed_report_through_the_real_setup(): void
    {
        $this->artisan('howler:sentry-test')->assertSuccessful();

        $this->assertCount(1, $this->payloads, 'howler:sentry-test sent nothing');
        $wire = $this->payloads[0];
        $this->assertStringNotContainsString(HowlerSentryTest::FAKE_TOKEN, $wire);
        $this->assertStringContainsString('could not open [token]', $wire);
        $this->assertStringNotContainsString('"vars"', $wire);
        $this->assertStringNotContainsString('"ip_address"', $wire);
        $this->assertStringNotContainsString('"user"', $wire);
    }

    public function test_the_test_command_refuses_to_pretend_when_sentry_is_off(): void
    {
        config(['sentry.dsn' => null]);
        $this->app->forgetInstance(HubInterface::class);
        $this->app->forgetInstance('sentry');
        SentrySdk::setCurrentHub($this->app->make(HubInterface::class));

        $this->artisan('howler:sentry-test')->assertFailed();
        $this->assertSame([], $this->payloads);
    }
}
