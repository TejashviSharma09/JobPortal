<?php

namespace App\Events;

final class CompanyInvitationCreated
{
    public function __construct(public readonly int $invitationId) {}
}
