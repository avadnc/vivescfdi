<?php
/**
 * Unit tests — VivesCfdiIdempotency
 */

use PHPUnit\Framework\TestCase;

class IdempotencyKeyTest extends TestCase
{
	public function testSameInvoiceProducesSameKey()
	{
		$a = VivesCfdiIdempotency::fromParts(1, 17, 'FA2607-0017', 116.0, 1753444800);
		$b = VivesCfdiIdempotency::fromParts(1, 17, 'FA2607-0017', 116.0, 1753444800);
		$this->assertSame($a, $b);
		$this->assertSame(64, strlen($a));
	}

	public function testTotalChangeChangesKey()
	{
		$a = VivesCfdiIdempotency::fromParts(1, 17, 'FA2607-0017', 116.0, 1753444800);
		$b = VivesCfdiIdempotency::fromParts(1, 17, 'FA2607-0017', 200.0, 1753444800);
		$this->assertNotSame($a, $b);
	}

	public function testRefChangeChangesKey()
	{
		$a = VivesCfdiIdempotency::fromParts(1, 17, 'FA2607-0017', 116.0, 1753444800);
		$b = VivesCfdiIdempotency::fromParts(1, 17, 'FA2607-0018', 116.0, 1753444800);
		$this->assertNotSame($a, $b);
	}

	public function testTotalFormattingIsStable()
	{
		// 116 vs 116.00 vs 116.0 must collide
		$a = VivesCfdiIdempotency::fromParts(1, 17, 'X', 116, 1);
		$b = VivesCfdiIdempotency::fromParts(1, 17, 'X', 116.0, 1);
		$c = VivesCfdiIdempotency::fromParts(1, 17, 'X', '116.00', 1);
		$this->assertSame($a, $b);
		$this->assertSame($a, $c);
	}

	public function testFromInvoiceArray()
	{
		$key = VivesCfdiIdempotency::fromInvoiceArray(array(
			'entity' => 1,
			'id' => 17,
			'ref' => 'FA2607-0017',
			'total_ttc' => 116.0,
			'date' => 1753444800,
		));
		$direct = VivesCfdiIdempotency::fromParts(1, 17, 'FA2607-0017', 116.0, 1753444800);
		$this->assertSame($direct, $key);
	}
}
