<?php

declare(strict_types=1);

namespace ModularityJsonRender\Api;

use PHPUnit\Framework\TestCase;
use WpService\Implementations\FakeWpService;

class FetchDataTest extends TestCase
{
    public function testFetchReadsConfiguredUrlAndDecodesResponse(): void
    {
        $response = ['body' => '{"items":[{"name":"Ada"}]}'];
        $wpService = new FakeWpService([
            'getPostMeta' => 'https://example.test/data',
            'wpSafeRemoteGet' => $response,
            'wpRemoteRetrieveResponseCode' => 200,
            'wpRemoteRetrieveBody' => $response['body'],
        ]);

        $result = (new FetchData(new Config($wpService, '123'), $wpService))->fetch();

        static::assertSame(['items' => [['name' => 'Ada']]], $result);
        static::assertSame([[123, 'json_url', true]], $wpService->methodCalls['getPostMeta']);
        static::assertSame([['https://example.test/data', ['timeout' => 10, 'limit_response_size' => 2 * 1024 * 1024]]], $wpService->methodCalls['wpSafeRemoteGet']);
        static::assertSame([[$response]], $wpService->methodCalls['wpRemoteRetrieveBody']);
    }

    public function testFetchDoesNotRequestAnEmptyUrl(): void
    {
        $wpService = new FakeWpService(['getPostMeta' => '']);

        static::assertSame([], (new FetchData(new Config($wpService, '123'), $wpService))->fetch());
        static::assertArrayNotHasKey('wpSafeRemoteGet', $wpService->methodCalls);
    }

    public function testRequestRejectsNonSuccessStatus(): void
    {
        $response = ['body' => '{"items":[]}'];
        $wpService = new FakeWpService([
            'wpSafeRemoteGet' => $response,
            'wpRemoteRetrieveResponseCode' => 403,
        ]);

        static::assertNull(FetchData::requestJson($wpService, 'https://example.test/data'));
        static::assertArrayNotHasKey('wpRemoteRetrieveBody', $wpService->methodCalls);
    }

    public function testRequestRejectsInvalidJsonAndScalars(): void
    {
        foreach (['<html>Error</html>', '"text"', 'false', 'null'] as $body) {
            $wpService = new FakeWpService([
                'wpSafeRemoteGet' => ['body' => $body],
                'wpRemoteRetrieveResponseCode' => 200,
                'wpRemoteRetrieveBody' => $body,
            ]);

            static::assertNull(FetchData::requestJson($wpService, 'https://example.test/data'));
        }
    }

}
