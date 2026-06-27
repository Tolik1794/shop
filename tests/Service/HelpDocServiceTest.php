<?php

namespace App\Tests\Service;

use App\Service\HelpDocService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\String\Slugger\AsciiSlugger;

class HelpDocServiceTest extends TestCase
{
	private string $projectDir;
	private string $guidePath;

	protected function setUp(): void
	{
		$this->projectDir = sys_get_temp_dir() . '/help_doc_test_' . uniqid();
		$this->guidePath = $this->projectDir . '/docs/admin-user-guide.md';
		mkdir(dirname($this->guidePath), 0777, true);
	}

	protected function tearDown(): void
	{
		if (is_file($this->guidePath)) {
			unlink($this->guidePath);
		}

		@rmdir(dirname($this->guidePath));
		@rmdir($this->projectDir);
	}

	public function testGetDocumentBuildsTocAndAnchors(): void
	{
		$this->write("# Title\n\n## Orders\n\nText.\n\n### Sub topic\n\nMore.\n");
		$document = $this->service()->getDocument();

		self::assertStringContainsString('<h2 id="orders">Orders</h2>', $document['html']);

		$slugs = array_column($document['toc'], 'slug');
		self::assertContains('orders', $slugs);
		self::assertContains('sub-topic', $slugs);
	}

	public function testGetSectionKeepsNestedContentButStopsAtSameLevel(): void
	{
		$this->write("## Orders\n\nOrder intro.\n\n### Confirm\n\nConfirm details.\n\n## Payments\n\nPayment intro.\n");
		$section = $this->service()->getSection('orders');

		self::assertNotNull($section);
		self::assertSame('Orders', $section['title']);
		self::assertStringContainsString('Order intro.', $section['html']);
		self::assertStringContainsString('Confirm details.', $section['html']);
		self::assertStringNotContainsString('Payment intro.', $section['html']);
	}

	public function testUnknownSectionReturnsNull(): void
	{
		$this->write("## Orders\n\nText.\n");

		self::assertNull($this->service()->getSection('missing'));
	}

	public function testExplicitAnchorOverridesGeneratedSlug(): void
	{
		$this->write("### Tax control (контроль) {#tax-control}\n\nLimits.\n");
		$service = $this->service();

		$section = $service->getSection('tax-control');
		self::assertNotNull($section);
		self::assertStringContainsString('Limits.', $section['html']);
		self::assertStringContainsString('id="tax-control"', $service->getDocument()['html']);
	}

	public function testEditedFileRefreshesOutput(): void
	{
		$service = $this->service();

		$this->write("## Orders\n\nFirst version.\n");
		self::assertStringContainsString('First version.', (string) $service->getSection('orders')['html']);

		$this->write("## Orders\n\nSecond version.\n");
		touch($this->guidePath, time() + 10); // bump mtime so the filemtime-based cache key changes
		clearstatcache(true, $this->guidePath);

		self::assertStringContainsString('Second version.', (string) $service->getSection('orders')['html']);
	}

	private function service(): HelpDocService
	{
		return new HelpDocService($this->projectDir, new ArrayAdapter(), new AsciiSlugger());
	}

	private function write(string $content): void
	{
		file_put_contents($this->guidePath, $content);
	}
}
