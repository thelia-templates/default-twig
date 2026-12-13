<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace BackOfficeDefaultTwigBundle\Service\Purchasing;

/**
 * What an administrator sent to a supplier order screen cannot be used: a reception that is no
 * longer the one the page showed, a date or a number that is not one. The reason is a stable code
 * the write gate translates; nothing was written.
 */
final class InvalidSupplierOrderInputException extends \DomainException
{
    public const string RECEPTION_NOT_LAST = 'reception_not_last';

    private function __construct(private readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function receptionNotLast(int $shown): self
    {
        return new self(self::RECEPTION_NOT_LAST, \sprintf('Reception %d is not the last standing reception of the order.', $shown));
    }

    public function getReason(): string
    {
        return $this->reason;
    }
}
