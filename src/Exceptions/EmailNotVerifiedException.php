<?php

declare(strict_types=1);

namespace Igniter\User\Exceptions;

use Igniter\Flame\Exception\ApplicationException;

/**
 * Thrown when a customer whose email address is not verified tries to log in.
 */
class EmailNotVerifiedException extends ApplicationException {}
