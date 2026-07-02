<?php

declare(strict_types=1);

namespace OrderService\Client;

final class ProductServiceUnavailableException extends \RuntimeException
{
}

final class InsufficientStockException extends \RuntimeException
{
}
