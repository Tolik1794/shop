<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;

class HealthController extends AbstractController
{
	#[Route('/health', name: 'app_health', methods: ['GET'])]
	public function health(): JsonResponse
	{
		// Anonymous liveness probe (see the `health` firewall: security: false).
		// Intentionally does NOT touch the database so a transient DB blip does not
		// flap the probe and pull the instance out of rotation.
		return $this->json(['status' => 'ok']);
	}
}
