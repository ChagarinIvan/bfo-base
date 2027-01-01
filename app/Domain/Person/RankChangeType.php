<?php

declare(strict_types=1);

namespace App\Domain\Person;

enum RankChangeType: string
{
    case Completion = 'completion';
    case Extension = 'extension';
    case NewPromotion = 'new_promotion';
    case ReactivatedPromotion = 'reactivated_promotion';
    case Promotion = 'promotion';
    case LowerQualification = 'lower_qualification';
}
