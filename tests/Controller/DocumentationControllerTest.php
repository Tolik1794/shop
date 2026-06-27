<?php

namespace App\Tests\Controller;

use App\Entity\User\RoleEnum;
use App\Entity\User\User;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class DocumentationControllerTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
	}

	public function testIndexRendersGuideForAuthorizedUser(): void
	{
		$this->client->loginUser($this->createUser([RoleEnum::ROLE_SUPER_ADMIN->name]));

		$this->client->request('GET', '/admin/help');

		self::assertResponseIsSuccessful();
		self::assertSelectorExists('article.help-markdown');
		self::assertSelectorExists('.help-toc');
		self::assertSelectorExists('#orders');
	}

	public function testIndexIsForbiddenWithoutPermission(): void
	{
		$this->client->loginUser($this->createUser([]));

		$this->client->request('GET', '/admin/help');

		self::assertResponseStatusCodeSame(403);
	}

	public function testSectionReturnsRenderedFragment(): void
	{
		$this->client->loginUser($this->createUser([RoleEnum::ROLE_SUPER_ADMIN->name]));

		$this->client->request('GET', '/admin/help/section/orders');

		self::assertResponseIsSuccessful();
		self::assertSelectorExists('.help-markdown');
		self::assertSelectorTextContains('.help-markdown', 'Orders');
	}

	public function testUnknownSectionReturnsNotFound(): void
	{
		$this->client->loginUser($this->createUser([RoleEnum::ROLE_SUPER_ADMIN->name]));

		$this->client->request('GET', '/admin/help/section/this-section-does-not-exist');

		self::assertResponseStatusCodeSame(404);
	}

	public function testSectionIsForbiddenWithoutPermission(): void
	{
		$this->client->loginUser($this->createUser([]));

		$this->client->request('GET', '/admin/help/section/orders');

		self::assertResponseStatusCodeSame(403);
	}

	/**
	 * @param list<string> $roles
	 */
	private function createUser(array $roles): User
	{
		$email = 'documentation-user-' . uniqid() . '@example.com';
		$user = (new User())
			->setEmail($email)
			->setNickname(str_replace(['@', '.'], '-', $email))
			->setFirstName('Doc')
			->setLastName('User')
			->setDateOfBirth(new DateTime('1990-01-01'))
			->setPassword('password')
			->setRoles($roles);

		$this->entityManager->persist($user);
		$this->entityManager->flush();

		return $user;
	}
}
