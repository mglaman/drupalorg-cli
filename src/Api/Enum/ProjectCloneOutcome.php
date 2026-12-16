<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Enum;

enum ProjectCloneOutcome: string
{
    case Cloned = 'cloned';
    case Reinstalled = 'reinstalled';
    case AlreadyCloned = 'already_cloned';
}
