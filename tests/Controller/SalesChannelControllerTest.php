<?php

namespace App\Tests\Controller;

use App\Entity\Currency;
use App\Entity\SalesChannel;
use App\Entity\Store;
use App\Entity\User\RoleEnum;
use App\Entity\User\User;
use App\Service\Delivery\CredentialCipher;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class SalesChannelControllerTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
		if (!$this->entityManager->getConnection()->createSchemaManager()->tablesExist(['sales_channel'])) {
			self::markTestSkipped('Apply the sales channel migration to the test database first.');
		}
	}

	public function testCreateEncryptsTokenAndDoesNotDisplayItAgain(): void
	{
		$store = $this->store();
		$user = $this->user(RoleEnum::ROLE_SUPER_ADMIN);
		$this->entityManager->flush();
		$storeId = $store->getId();
		$this->client->loginUser($user);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/sales-channel/new', $storeId));
		self::assertResponseIsSuccessful();
		$this->client->submit($crawler->filter('form')->form([
			'sales_channel[name]' => 'Prom test',
			'sales_channel[token]' => 'secret-for-test',
		]));
		self::assertResponseRedirects();

		$manager = static::getContainer()->get(EntityManagerInterface::class);
		$channel = $manager->getRepository(SalesChannel::class)->findOneBy(['store' => $storeId, 'name' => 'Prom test']);
		self::assertInstanceOf(SalesChannel::class, $channel);
		self::assertNotSame('secret-for-test', $channel->getEncryptedToken());
		self::assertSame('secret-for-test', static::getContainer()->get(CredentialCipher::class)->decrypt($channel->getEncryptedToken()));

		$this->client->request('GET', sprintf('/admin/store/%d/sales-channel/%d/edit', $storeId, $channel->getId()));
		self::assertResponseIsSuccessful();
		self::assertStringNotContainsString('secret-for-test', (string) $this->client->getResponse()->getContent());
	}

	public function testStaleEditReturnsConflictAndKeepsCurrentValue(): void
	{
		$store = $this->store();
		$user = $this->user(RoleEnum::ROLE_SUPER_ADMIN);
		$channel = (new SalesChannel())->setStore($store)->setName('Original');
		$this->entityManager->persist($channel);
		$this->entityManager->flush();
		$storeId = $store->getId();
		$channelId = $channel->getId();
		$this->client->loginUser($user);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/sales-channel/%d/edit', $storeId, $channelId));
		$form = $crawler->filter('form')->form(['sales_channel[name]' => 'Stale']);
		$manager = static::getContainer()->get(EntityManagerInterface::class);
		$current = $manager->find(SalesChannel::class, $channelId);
		$current->setName('Current');
		$manager->flush();
		$this->client->submit($form);

		self::assertResponseStatusCodeSame(409);
		$manager = static::getContainer()->get(EntityManagerInterface::class);
		$manager->clear();
		self::assertSame('Current', $manager->find(SalesChannel::class, $channelId)?->getName());
	}

	public function testOtherStoreChannelAndInvalidCsrfAreRejected(): void
	{
		$store = $this->store();
		$other = $this->store();
		$user = $this->user(RoleEnum::ROLE_SUPER_ADMIN);
		$channel = (new SalesChannel())->setStore($other)->setName('Other');
		$this->entityManager->persist($channel);
		$this->entityManager->flush();
		$storeId = $store->getId();
		$otherId = $other->getId();
		$id = $channel->getId();
		$this->client->loginUser($user);

		$this->client->request('GET', sprintf('/admin/store/%d/sales-channel/%d/edit', $storeId, $id));
		self::assertResponseStatusCodeSame(404);
		$this->client->request('POST', sprintf('/admin/store/%d/sales-channel/%d/test', $otherId, $id));
		self::assertResponseStatusCodeSame(403);
	}

	public function testManagerWithoutPermissionIsDenied(): void
	{
		$store = $this->store();
		$user = $this->user(RoleEnum::ROLE_STORE_MANAGER)->addManagerStore($store);
		$this->entityManager->flush();
		$storeId = $store->getId();
		$this->client->loginUser($user);
		$this->client->request('GET', sprintf('/admin/store/%d/sales-channel/', $storeId));
		self::assertResponseStatusCodeSame(403);
	}

	private function store(): Store
	{
		$currency = $this->entityManager->find(Currency::class, 'UAH');
		if (!$currency instanceof Currency) {
			$currency = (new Currency())->setCode('UAH')->setName('Hryvnia')->setSymbol('UAH')->setDecimalPlaces(2);
			$this->entityManager->persist($currency);
		}
		$slug = 'channel-' . uniqid();
		$store = (new Store())->setName($slug)->setSlug($slug)->setPhone('+380000000000')->setEmail($slug . '@example.com')->setBaseCurrency($currency);
		$this->entityManager->persist($store);

		return $store;
	}

	private function user(RoleEnum $role): User
	{
		$email = 'channel-' . uniqid() . '@example.com';
		$user = (new User())->setEmail($email)->setNickname(str_replace(['@', '.'], '-', $email))
			->setFirstName('Test')->setLastName('User')->setDateOfBirth(new DateTime('1990-01-01'))
			->setPassword('password')->setRoles([$role->name]);
		$this->entityManager->persist($user);

		return $user;
	}
}
