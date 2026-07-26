<?php
/**
 * Unit tests — VivesCfdiInvoiceMapper
 */

use PHPUnit\Framework\TestCase;

class InvoiceMapperTest extends TestCase
{
	/** @var VivesCfdiInvoiceMapper */
	private $mapper;

	/** @var array<string,mixed> */
	private $invoice;

	protected function setUp(): void
	{
		$this->mapper = new VivesCfdiInvoiceMapper();
		$path = dirname(__DIR__).'/fixtures/invoice_array_minimal.json';
		$this->invoice = json_decode(file_get_contents($path), true);
		$this->assertIsArray($this->invoice);
	}

	public function testMapsMinimalInvoiceShape()
	{
		$payload = $this->mapper->mapFromArray($this->invoice);

		$this->assertArrayHasKey('document', $payload);
		$this->assertArrayHasKey('issuer', $payload);
		$this->assertArrayHasKey('receiver', $payload);
		$this->assertArrayHasKey('lines', $payload);
		$this->assertArrayHasKey('totals', $payload);
		$this->assertArrayHasKey('meta', $payload);

		$this->assertSame('I', $payload['document']['type']);
		$this->assertSame('MXN', $payload['document']['currency']);
		$this->assertSame('AAA010101AAA', $payload['issuer']['rfc']);
		$this->assertSame('XAXX010101000', $payload['receiver']['rfc']);
		$this->assertCount(1, $payload['lines']);
		$this->assertSame(100.0, $payload['totals']['subtotal']);
		$this->assertSame(16.0, $payload['totals']['tax']);
		$this->assertSame(116.0, $payload['totals']['total']);
		$this->assertSame(17, $payload['meta']['facture_id']);
		$this->assertSame('FA2607-0017', $payload['meta']['facture_ref']);
		$this->assertSame('vivescfdi', $payload['meta']['module']);
	}

	public function testLineHasAmountAndIvaTax()
	{
		$payload = $this->mapper->mapFromArray($this->invoice);
		$line = $payload['lines'][0];

		$this->assertSame(100.0, $line['amount']);
		$this->assertSame(1.0, $line['qty']);
		$this->assertSame('01010101', $line['product_key']);
		$this->assertSame('H87', $line['unit']);
		$this->assertCount(1, $line['taxes']);
		$this->assertSame('IVA', $line['taxes'][0]['type']);
		$this->assertSame(0.16, $line['taxes'][0]['rate']);
		$this->assertSame(16.0, $line['taxes'][0]['amount']);
	}

	public function testEmptyLinesThrows()
	{
		$this->expectException(InvalidArgumentException::class);
		$inv = $this->invoice;
		$inv['lines'] = array();
		$this->mapper->mapFromArray($inv);
	}

	public function testMissingIssuerRfcThrows()
	{
		$this->expectException(InvalidArgumentException::class);
		$inv = $this->invoice;
		unset($inv['issuer']['rfc']);
		$this->mapper->mapFromArray($inv);
	}

	public function testUsdCurrencyPassthrough()
	{
		$inv = $this->invoice;
		$inv['multicurrency_code'] = 'USD';
		$payload = $this->mapper->mapFromArray($inv);
		$this->assertSame('USD', $payload['document']['currency']);
	}

	public function testCreditNoteTypeMapsToE()
	{
		$inv = $this->invoice;
		$inv['type'] = 2;
		$payload = $this->mapper->mapFromArray($inv);
		$this->assertSame('E', $payload['document']['type']);
	}

	public function testMatchesFixturePayloadShape()
	{
		$payload = $this->mapper->mapFromArray($this->invoice);
		$expected = json_decode(
			file_get_contents(dirname(__DIR__).'/fixtures/payload_minimal.json'),
			true
		);

		// Structural keys required by stub
		foreach (array('document', 'issuer', 'lines') as $k) {
			$this->assertArrayHasKey($k, $payload);
			$this->assertArrayHasKey($k, $expected);
		}
		$this->assertSame($expected['issuer']['rfc'], $payload['issuer']['rfc']);
		$this->assertSame($expected['lines'][0]['amount'], $payload['lines'][0]['amount']);
	}
}
