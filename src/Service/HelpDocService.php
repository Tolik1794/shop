<?php

namespace App\Service;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\Attributes\AttributesExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\HtmlRenderer;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Renders the manager guide (docs/admin-user-guide.md) into HTML for the in-admin
 * documentation page and contextual help modals.
 *
 * The parsed result is cached per file modification time, so editing the markdown
 * file automatically refreshes the rendered page without a manual cache clear.
 */
final class HelpDocService
{
	private const string CACHE_PREFIX = 'help_doc.';

	private readonly string $guidePath;

	public function __construct(
		#[Autowire('%kernel.project_dir%')] string $projectDir,
		private readonly CacheInterface $cache,
		private readonly SluggerInterface $slugger,
	) {
		$this->guidePath = $projectDir . '/docs/admin-user-guide.md';
	}

	/**
	 * Full document for the documentation page.
	 *
	 * @return array{html: string, toc: list<array{level: int, text: string, slug: string}>}
	 */
	public function getDocument(): array
	{
		$parsed = $this->loadParsed();

		return ['html' => $parsed['html'], 'toc' => $parsed['toc']];
	}

	/**
	 * A single heading-delimited section for a contextual help modal.
	 *
	 * @return array{title: string, level: int, html: string}|null
	 */
	public function getSection(string $slug): ?array
	{
		return $this->loadParsed()['sections'][$slug] ?? null;
	}

	/**
	 * @return array{html: string, toc: list<array{level: int, text: string, slug: string}>, sections: array<string, array{title: string, level: int, html: string}>}
	 */
	private function loadParsed(): array
	{
		if (!is_file($this->guidePath)) {
			return ['html' => '', 'toc' => [], 'sections' => []];
		}

		$mtime = filemtime($this->guidePath) ?: 0;

		return $this->cache->get(self::CACHE_PREFIX . $mtime, function (ItemInterface $item): array {
			$item->expiresAfter(86400);

			return $this->parse((string) file_get_contents($this->guidePath));
		});
	}

	/**
	 * @return array{html: string, toc: list<array{level: int, text: string, slug: string}>, sections: array<string, array{title: string, level: int, html: string}>}
	 */
	private function parse(string $raw): array
	{
		$environment = new Environment(['html_input' => 'escape', 'allow_unsafe_links' => false]);
		$environment->addExtension(new CommonMarkCoreExtension());
		$environment->addExtension(new GithubFlavoredMarkdownExtension());
		// Lets the guide pin stable anchors on headings, e.g. `#### Оплата {#order-payment}`.
		$environment->addExtension(new AttributesExtension());

		$parser = new MarkdownParser($environment);
		$renderer = new HtmlRenderer($environment);

		// The guide uses only ATX headings and no fenced code blocks, so the order of
		// heading lines in the raw text matches the order of Heading nodes in the AST.
		$lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
		$headings = $this->collectHeadings($lines);

		$toc = array_map(
			static fn (array $heading): array => [
				'level' => $heading['level'],
				'text' => $heading['text'],
				'slug' => $heading['slug'],
			],
			$headings,
		);

		$html = $this->renderWithAnchors($parser, $renderer, $raw, $headings);
		$sections = $this->buildSections($parser, $renderer, $lines, $headings);

		return ['html' => $html, 'toc' => $toc, 'sections' => $sections];
	}

	/**
	 * @param list<string> $lines
	 * @return list<array{line: int, level: int, text: string, slug: string}>
	 */
	private function collectHeadings(array $lines): array
	{
		$headings = [];
		$seen = [];

		foreach ($lines as $index => $line) {
			// Captures `## Heading`, optional explicit anchor `{#slug}` and optional closing `#`.
			if (preg_match('/^(#{1,6})\s+(.+?)\s*(?:\{#([a-z0-9\-]+)\})?\s*#*\s*$/u', $line, $matches) !== 1) {
				continue;
			}

			$text = trim($matches[2]);
			$explicitSlug = $matches[3] ?? '';
			$slug = $explicitSlug !== ''
				? $this->uniqueSlug($explicitSlug, $seen)
				: $this->uniqueSlug($this->slugify($text), $seen);

			$headings[] = [
				'line' => $index,
				'level' => strlen($matches[1]),
				'text' => $text,
				'slug' => $slug,
			];
		}

		return $headings;
	}

	/**
	 * @param list<array{line: int, level: int, text: string, slug: string}> $headings
	 */
	private function renderWithAnchors(MarkdownParser $parser, HtmlRenderer $renderer, string $raw, array $headings): string
	{
		$document = $parser->parse($raw);
		$index = 0;

		foreach ($document->iterator() as $node) {
			if (!$node instanceof Heading) {
				continue;
			}

			if (isset($headings[$index])) {
				$node->data->set('attributes/id', $headings[$index]['slug']);
			}

			$index++;
		}

		return $renderer->renderDocument($document)->getContent();
	}

	/**
	 * Each section is the heading line plus everything up to the next heading of the
	 * same or higher level (so a `##` section keeps its nested `###` subsections).
	 *
	 * @param list<string> $lines
	 * @param list<array{line: int, level: int, text: string, slug: string}> $headings
	 * @return array<string, array{title: string, level: int, html: string}>
	 */
	private function buildSections(MarkdownParser $parser, HtmlRenderer $renderer, array $lines, array $headings): array
	{
		$sections = [];
		$count = count($headings);

		foreach ($headings as $position => $heading) {
			$start = $heading['line'];
			$end = count($lines);

			for ($next = $position + 1; $next < $count; $next++) {
				if ($headings[$next]['level'] <= $heading['level']) {
					$end = $headings[$next]['line'];
					break;
				}
			}

			$slice = implode("\n", array_slice($lines, $start, $end - $start));

			$sections[$heading['slug']] = [
				'title' => $heading['text'],
				'level' => $heading['level'],
				'html' => $renderer->renderDocument($parser->parse($slice))->getContent(),
			];
		}

		return $sections;
	}

	private function slugify(string $text): string
	{
		// Drop inline markdown markers so the slug matches the heading's plain text.
		$clean = str_replace(['`', '*', '_'], '', $text);
		$slug = $this->slugger->slug($clean)->lower()->toString();

		return $slug !== '' ? $slug : 'section';
	}

	/**
	 * @param array<string, true> $seen
	 */
	private function uniqueSlug(string $base, array &$seen): string
	{
		$slug = $base;
		$suffix = 1;

		while (isset($seen[$slug])) {
			$suffix++;
			$slug = $base . '-' . $suffix;
		}

		$seen[$slug] = true;

		return $slug;
	}
}
