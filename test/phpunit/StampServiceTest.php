<?php
/**
 * Unit tests — VivesCfdiStampService
 */

use PHPUnit\Framework\TestCase;

// Classes loaded via test/bootstrap.php (no dol_include_once outside Dolibarr)

class StampServiceTest extends TestCase
{
	/** @var array<string,mixed> */
	private $invoice;

	protected function setUp(): void
	{
		$this->invoice = json_decode(
			file_get_contents(dirname(__DIR__).'/fixtures/invoice_array_minimal.json'),
			true
		);
	}

	private function clientWithResponses(array $map)
	{
		$transport = function ($method, $url, $headers, $body) use ($map) {
			foreach ($map as $needle => $payload) {
				if (strpos($url, $needle) !== false) {
					$status = $payload['_http'] ?? 200;
					unset($payload['_http']);
					return array('status' => $status, 'body' => json_encode($payload));
				}
			}
			return array('status' => 500, 'body' => json_encode(array('ok' => false, 'error' => 'no mock')));
		};

		return new VivesCfdiApiClient(
			'https://demo-cfdi.vivescloud.com/api/v1',
			'k',
			30,
			false,
			$transport
		);
	}

	public function testPreviewOkSetsStatus()
	{
		$preview = json_decode(file_get_contents(dirname(__DIR__).'/fixtures/preview_ok.json'), true);
		$svc = new VivesCfdiStampService($this->clientWithResponses(array('/cfdi/preview' => $preview)));
		$res = $svc->previewFromArray($this->invoice);

		$this->assertTrue($res['ok']);
		$this->assertSame('preview', $res['operation']);
		$this->assertSame('preview_ok', $res['status']);
		$this->assertSame('preview_ok', $res['extrafields']['options_vivescfdi_status']);
		$this->assertEquals(100.0, (float) $res['totals']['subtotal']);
	}

	public function testStampOkPersistsUuid()
	{
		$stamp = json_decode(file_get_contents(dirname(__DIR__).'/fixtures/stamp_mock.json'), true);
		$svc = new VivesCfdiStampService($this->clientWithResponses(array('/cfdi/stamp' => $stamp)));
		$res = $svc->stampFromArray($this->invoice);

		$this->assertTrue($res['ok']);
		$this->assertSame('stamped', $res['status']);
		$this->assertSame('A1B2C3D4-E5F6-4789-8ABC-DEF012345678', $res['uuid']);
		$this->assertSame(
			'A1B2C3D4-E5F6-4789-8ABC-DEF012345678',
			$res['extrafields']['options_vivescfdi_uuid']
		);
		$this->assertSame('stamped', $res['extrafields']['options_vivescfdi_status']);
		$this->assertSame('1', $res['extrafields']['options_vivescfdi_mock']);
	}

	public function testStampBlockedIfUuidPresent()
	{
		$stamp = json_decode(file_get_contents(dirname(__DIR__).'/fixtures/stamp_mock.json'), true);
		$svc = new VivesCfdiStampService($this->clientWithResponses(array('/cfdi/stamp' => $stamp)));
		$res = $svc->stampFromArray($this->invoice, array(
			'block_if_stamped' => true,
			'existing_uuid' => 'ALREADY-THERE',
		));

		$this->assertFalse($res['ok']);
		$this->assertSame('ALREADY_STAMPED', $res['code']);
	}

	public function testApiErrorMapsToErrorStatus()
	{
		$svc = new VivesCfdiStampService($this->clientWithResponses(array(
			'/cfdi/stamp' => array(
				'_http' => 422,
				'ok' => false,
				'error' => 'Falta lines[]',
				'code' => 'MISSING_LINES',
			),
		)));
		$res = $svc->stampFromArray($this->invoice);

		$this->assertFalse($res['ok']);
		$this->assertSame('error', $res['status']);
		$this->assertSame('error', $res['extrafields']['options_vivescfdi_status']);
		$this->assertNotEmpty($res['extrafields']['options_vivescfdi_error']);
	}

	public function testMapErrorNoLines()
	{
		$svc = new VivesCfdiStampService($this->clientWithResponses(array()));
		$inv = $this->invoice;
		$inv['lines'] = array();
		$res = $svc->previewFromArray($inv);
		$this->assertFalse($res['ok']);
		$this->assertSame('MAP_ERROR', $res['code']);
	}
}
