<?php

namespace App\Dto;

use App\Entity\SalesChannel;
use App\Enum\ActiveStatusEnum;
use Symfony\Component\Validator\Constraints as Assert;

final class SalesChannelInput
{
	#[Assert\NotBlank]
	#[Assert\Length(max: 255)]
	public string $name = '';

	#[Assert\Choice(callback: [ActiveStatusEnum::class, 'userSelectableCases'])]
	public ActiveStatusEnum $status = ActiveStatusEnum::INACTIVE;

	#[Assert\Regex(pattern: '/^[!-~]+$/D', message: 'sales_channel.invalid_token')]
	#[Assert\Length(max: 4096)]
	public ?string $token = null;

	public static function fromChannel(SalesChannel $channel): self
	{
		$input = new self();
		$input->name = $channel->getName();
		$input->status = $channel->getStatus();

		return $input;
	}
}
