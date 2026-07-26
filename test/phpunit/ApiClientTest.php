<?php
/**
 * Unit tests — VivesCfdiApiClient (mocked transport, no network)
 */

use PHPUnit\Framework\TestCase;

class ApiClientTest extends TestCase
{
	private function fixturesDir()
	{
		return dirname(__DIR__).'/fixtures';
	}

	private function loadJson($name)
	{
		$path = $this->fixturesDir().'/'.$name;
		$data = json_decode(file_get_contents($path), true);
		$this->assertIsArray($data);

		return $data;
	}

	public function testHealthParsesFixture()
	{
		$fixture = $this->loadJson('health_ok.json');
		$transport = function ($method, $url, $headers, $body) use ($fixture) {
			$this->assertSame('GET', $method);
			$this->assertStringContainsString('/cfdi/health', $url);

			return array(
				'status' => 200,
				'body' => json_encode($fixture),
			);
		};

		$client = new VivesCfdiApiClient(
			'https://demo-cfdi.vivescloud.com/api/v1',
			'dev-key',
			30,
			false,
			$transport
		);
		$res = $client->health();

		$this->assertTrue($res['ok']);
		$this->assertSame('cfdi-cloud', $res['service']);
		$this->assertSame('0.1.0-stub', $res['version']);
		$this->assertTrue($res['mock_pac']);
	}

	public function testPreviewSendsBearerAndIdempotency()
	{
		$fixture = $this->loadJson('preview_ok.json');
		$payload = $this->loadJson('payload_minimal.json');
		$seen = array();

		$transport = function ($method, $url, $headers, $body) use ($fixture, &$seen) {
			$seen = compact('method', 'url', 'headers', 'body');
			$this->assertSame('POST', $method);
			$this->assertStringContainsString('/cfdi/preview', $url);

			return array('status' => 200, 'body' => json_encode($fixture));
		};

		$client = new VivesCfdiApiClient(
			'https://demo-cfdi.vivescloud.com/api/v1',
			'secret-key',
			15,
			false,
			$transport
		);
		$res = $client->preview($payload, 'my-idem-key');

		$this->assertTrue($res['ok']);
		$this->assertSame('preview', $res['status']);

		$headerBlob = implode("\n", $seen['headers']);
		$this->assertStringContainsString('Authorization: Bearer secret-key', $headerBlob);
		$this->assertStringContainsString('Idempotency-Key: my-idem-key', $headerBlob);
		$this->assertNotNull($seen['body']);
		$decoded = json_decode($seen['body'], true);
		$this->assertSame('AAA010101AAA', $decoded['issuer']['rfc']);
	}

	public function testStampParsesMockUuid()
	{
		$fixture = $this->loadJson('stamp_mock.json');
		$payload = $this->loadJson('payload_minimal.json');

		$transport = function ($method, $url, $headers, $body) use ($fixture) {
			$this->assertStringContainsString('/cfdi/stamp', $url);

			return array('status' => 200, 'body' => json_encode($fixture));
		};

		$client = new VivesCfdiApiClient(
			'https://demo-cfdi.vivescloud.com/api/v1',
			'k',
			30,
			false,
			$transport
		);
		$res = $client->stamp($payload, 'idem');

		$this->assertTrue($res['ok']);
		$this->assertSame('stamped', $res['status']);
		$this->assertSame('A1B2C3D4-E5F6-4789-8ABC-DEF012345678', $res['uuid']);
		$this->assertTrue($res['mock_pac']);
	}

	public function testUnauthorizedThrows()
	{
		$transport = function () {
			return array(
				'status' => 401,
				'body' => json_encode(array(
					'ok' => false,
					'error' => 'No autorizado',
					'code' => 'UNAUTHORIZED',
				)),
			);
		};

		$client = new VivesCfdiApiClient(
			'https://demo-cfdi.vivescloud.com/api/v1',
			'bad',
			30,
			false,
			$transport
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('unauthorized');
		$client->health();
	}

	public function testHttpBaseRejectedWithoutAllowFlag()
	{
		$this->expectException(InvalidArgumentException::class);
		new VivesCfdiApiClient('http://localhost/api/v1', '', 30, false, null);
	}

	public function testHttpBaseAllowedWithLabFlag()
	{
		$client = new VivesCfdiApiClient(
			'http://localhost/api/v1',
			'',
			30,
			true,
			function () {
				return array(
					'status' => 200,
					'body' => json_encode(array('ok' => true, 'service' => 'cfdi-cloud')),
				);
			}
		);
		$res = $client->health();
		$this->assertTrue($res['ok']);
	}

	public function testNetworkErrorThrows()
	{
		$transport = function () {
			return array('status' => 0, 'body' => '', 'error' => 'Connection timed out');
		};
		$client = new VivesCfdiApiClient(
			'https://demo-cfdi.vivescloud.com/api/v1',
			'k',
			5,
			false,
			$transport
		);
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('network error');
		$client->health();
	}
}
