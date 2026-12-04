<?php

namespace App\Tests\Form\Admin\Type;

use App\Dto\SalesChannelInput;
use App\Form\Admin\Type\SalesChannelType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;

class SalesChannelTypeTest extends KernelTestCase
{
	public function testTokenCannotBeSubmittedWithoutCredentialPermission(): void
	{
		self::bootKernel();
		$input = new SalesChannelInput();
		$form = static::getContainer()->get(FormFactoryInterface::class)->create(SalesChannelType::class, $input, ['csrf_protection' => false]);
		self::assertFalse($form->has('token'));
		$form->submit(['name' => 'Prom', 'status' => 'inactive', 'version' => '1', 'token' => 'unwanted']);
		self::assertFalse($form->isValid());
		self::assertNull($input->token);
	}

	public function testCredentialFieldRejectsWhitespace(): void
	{
		self::bootKernel();
		$input = new SalesChannelInput();
		$form = static::getContainer()->get(FormFactoryInterface::class)->create(SalesChannelType::class, $input, [
			'csrf_protection' => false,
			'can_manage_credentials' => true,
		]);
		$form->submit(['name' => 'Prom', 'status' => 'inactive', 'version' => '1', 'token' => 'bad token']);
		self::assertFalse($form->isValid());
		self::assertCount(1, $form->get('token')->getErrors());
	}

	public function testValidFormAcceptsTokenAndVersionIsUnmapped(): void
	{
		self::bootKernel();
		$input = new SalesChannelInput();
		$form = static::getContainer()->get(FormFactoryInterface::class)->create(SalesChannelType::class, $input, [
			'csrf_protection' => false,
			'can_manage_credentials' => true,
		]);
		$form->submit(['name' => 'Prom', 'status' => 'inactive', 'version' => '3', 'token' => 'safe-token']);
		self::assertTrue($form->isValid(), (string) $form->getErrors(true));
		self::assertSame('safe-token', $input->token);
		self::assertFalse($form->get('version')->getConfig()->getMapped());
	}
}
