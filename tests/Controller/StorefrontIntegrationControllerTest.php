<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class StorefrontIntegrationControllerTest extends WebTestCase
{
	public function testIndexRequiresAuthentication(): void
	{
		$client = static::createClient();
		$client->request('GET', '/admin/store/1/storefront-integration/');

		self::assertResponseRedirects('/login');
	}
}
