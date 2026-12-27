<?php

namespace App\Enums;

enum RuleKind: string
{
    case Passive = 'passive';
    case Exposure = 'exposure';
    case Probe = 'probe';
    case Dom = 'dom';
}
