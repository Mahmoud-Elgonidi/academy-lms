<?php

namespace Modules\SharedKernel\Tenancy;

use Illuminate\Mail\Events\MessageSending;

/**
 * Nothing leaves a sandbox academy by mail (anyone may type any address into
 * a try-out academy): every mail sent while a sandbox is the current academy
 * is dropped here (Laravel's MessageSending), on top of Communication's own
 * channels, which never hand a sandbox's message to a provider.
 */
final class SandboxOutbound
{
    public function __construct(private readonly TenantContext $tenants) {}

    public function handle(MessageSending $event): ?bool
    {
        return $this->tenants->inSandbox() ? false : null;
    }
}
