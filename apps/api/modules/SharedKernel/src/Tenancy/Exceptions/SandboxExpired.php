<?php

namespace Modules\SharedKernel\Tenancy\Exceptions;

use RuntimeException;

/**
 * A visitor's sandbox academy whose time ran out (24 hours after the last
 * sign-in, SANDBOX_TTL_HOURS): its pages and its API are closed until the
 * hourly sweep removes it. The API answers 410 sandbox-expired with the
 * landing page to make a new one; the web pages say the same.
 */
final class SandboxExpired extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This sandbox has expired.');
    }
}
