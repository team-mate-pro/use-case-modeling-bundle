<?php

declare(strict_types=1);

namespace TeamMatePro\UseCaseModelingBundle\Model;

enum NodeKind: string
{
    case Screen = 'screen';
    case Automation = 'automation';
    case Command = 'command';
    case View = 'view';
    case DomainEvent = 'domain_event';
    case TechnicalEvent = 'technical_event';
    case Rejection = 'rejection';

    public function isEvent(): bool
    {
        return in_array($this, [self::DomainEvent, self::TechnicalEvent, self::Rejection], true);
    }
}
