<?php

namespace App\Doctrine;

use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\PathExpression;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final class PhoneDigits extends FunctionNode
{
	private PathExpression $phone;

	public function parse(Parser $parser): void
	{
		$parser->match(TokenType::T_IDENTIFIER);
		$parser->match(TokenType::T_OPEN_PARENTHESIS);
		$this->phone = $parser->StateFieldPathExpression();
		$parser->match(TokenType::T_CLOSE_PARENTHESIS);
	}

	public function getSql(SqlWalker $sqlWalker): string
	{
		return sprintf("REGEXP_REPLACE(%s, '[^0-9]+', '', 'g')", $this->phone->dispatch($sqlWalker));
	}
}
