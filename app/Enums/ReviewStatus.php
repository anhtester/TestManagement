<?php

namespace App\Enums;

enum ReviewStatus: string
{
    case Draft = 'draft';
    case InReview = 'in_review';
    case Approved = 'approved';
}
