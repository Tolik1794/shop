<?php

namespace App\Controller;

use App\Security\EmailVerifier;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;

class RegistrationController extends AbstractController
{
	private EmailVerifier $emailVerifier;

	public function __construct(EmailVerifier $emailVerifier)
	{
		$this->emailVerifier = $emailVerifier;
	}

	#[Route('/register', name: 'app_register')]
	public function register(): Response
	{
		// Public self-registration is disabled for stage/production. It was unverified
		// scaffolding (email confirmation was never wired and it redirected to a dev-only
		// route). Re-enable behind RBAC (e.g. an admin-only "create user" flow) if needed.
		throw $this->createNotFoundException();
	}

	#[Route('/verify/email', name: 'app_verify_email')]
	public function verifyUserEmail(Request $request): Response
	{
		$this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

		// validate email confirmation link, sets User::isVerified=true and persists
		try {
			$this->emailVerifier->handleEmailConfirmation($request, $this->getUser());
		} catch (VerifyEmailExceptionInterface $exception) {
			$this->addFlash('verify_email_error', $exception->getReason());

			return $this->redirectToRoute('app_register');
		}

		// @TODO Change the redirect on success and handle or remove the flash message in your templates
		$this->addFlash('success', 'Your email address has been verified.');

		return $this->redirectToRoute('app_register');
	}
}
