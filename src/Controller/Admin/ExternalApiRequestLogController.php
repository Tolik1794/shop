<?php

namespace App\Controller\Admin;

use App\Entity\ExternalApiRequestLog;
use App\Entity\Store;
use App\Form\Admin\FilterType\ExternalApiRequestLogFilterType;
use App\Repository\ExternalApiRequestLogRepository;
use App\Service\ExternalApi\ExternalApiPayloadFormatter;
use App\Service\FilterFormHandler;
use App\Tools\AbstractAdvancedController;
use JsonException;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/store/{store_id}/external-api-request', name: 'app_admin_external_api_request_'), IsGranted('external_api_request.view')]
class ExternalApiRequestLogController extends AbstractAdvancedController
{
	public function __construct(
		private readonly ExternalApiRequestLogRepository $repository,
		private readonly ExternalApiPayloadFormatter $formatter,
	)
	{
	}

	#[Route('/', name: 'index', methods: ['GET'])]
	public function index(
		PaginatorInterface $paginator,
		Request $request,
		FilterFormHandler $filterFormHandler,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
	): Response
	{
		$queryBuilder = $this->repository->findAvailableByStoreQB($store);
		$filterForm = $this->createForm(ExternalApiRequestLogFilterType::class)->handleRequest($request);

		if ($filterForm->isSubmitted() && $filterForm->isValid()) {
			$filterFormHandler->handleFilterForm($filterForm, $queryBuilder);
		}

		$page = $request->query->getInt('page', 1);
		if ($page < 1) return $this->redirectToFirstPage();

		$pagination = $paginator->paginate($queryBuilder, $page, 25, [
			'defaultSortFieldName' => ['externalApiRequest.occurredAt', 'externalApiRequest.id'],
			'defaultSortDirection' => 'desc',
		]);

		if ($pagination->count() === 0 && $pagination->getTotalItemCount() > 0) {
			return $this->redirectToLastPage($pagination);
		}

		$selected = null;
		$id = $request->query->getInt('id');
		if ($id > 0) {
			$selected = $this->repository->findOneAvailableByStore($id, $store);
		}
		if ($selected === null) {
			$selected = $pagination->current();
		}

		return $this->render('admin/external_api_request/index.html.twig', [
			'pagination' => $pagination,
			'first_entity' => $selected,
			'filter_form' => $filterForm->createView(),
		]);
	}

	#[Route('/{id}/show', name: 'show', methods: ['GET'])]
	public function show(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
		ExternalApiRequestLog $externalApiRequest,
	): Response
	{
		if ($externalApiRequest->getStore() !== null && $externalApiRequest->getStore()->getId() !== $store->getId()) {
			throw $this->createNotFoundException();
		}

		return $this->render('admin/external_api_request/show.html.twig', [
			'entity' => $externalApiRequest,
			'formatted' => $this->formatPayloads($externalApiRequest),
			'query_params' => $request->query->all(),
		]);
	}

	/**
	 * @return array<string, string>
	 */
	private function formatPayloads(ExternalApiRequestLog $log): array
	{
		return [
			'requestHeaders' => $this->formatArray($log->getRequestHeaders()),
			'requestQuery' => $this->formatArray($log->getRequestQuery()),
			'requestBody' => $this->formatter->format($log->getRequestBody(), $log->getRequestBodyFormat()),
			'responseHeaders' => $this->formatArray($log->getResponseHeaders()),
			'responseBody' => $this->formatter->format($log->getResponseBody(), $log->getResponseBodyFormat()),
			'metadata' => $this->formatArray($log->getMetadata()),
		];
	}

	/**
	 * @param array<string, mixed>|null $value
	 */
	private function formatArray(?array $value): string
	{
		if ($value === null || $value === []) {
			return '';
		}

		try {
			return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
		} catch (JsonException) {
			return '';
		}
	}
}
