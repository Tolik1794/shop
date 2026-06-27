<?php

namespace App\Controller\Admin;

use App\Service\HelpDocService;
use App\Tools\AbstractAdvancedController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/help', name: 'admin_documentation_'), IsGranted('documentation.view')]
class DocumentationController extends AbstractAdvancedController
{
	public function __construct(private readonly HelpDocService $helpDocService)
	{
	}

	#[Route('', name: 'index', methods: ['GET'])]
	public function index(): Response
	{
		$document = $this->helpDocService->getDocument();

		return $this->render('admin/documentation/index.html.twig', [
			'doc_html' => $document['html'],
			'toc' => $document['toc'],
		]);
	}

	#[Route('/section/{slug}', name: 'section', requirements: ['slug' => '[a-z0-9\-]+'], methods: ['GET'])]
	public function section(string $slug): Response
	{
		$section = $this->helpDocService->getSection($slug);

		if ($section === null) {
			throw $this->createNotFoundException();
		}

		return $this->render('admin/documentation/_section.html.twig', [
			'section' => $section,
			'slug' => $slug,
		]);
	}
}
