<?php

declare(strict_types=1);

namespace Igniter\User\Exceptions;

use Igniter\Flame\Exception\ApplicationException;

/**
 * Thrown when a customer whose account is awaiting approval tries to log in.
 */
class CustomerNotApprovedException extends ApplicationException {}
