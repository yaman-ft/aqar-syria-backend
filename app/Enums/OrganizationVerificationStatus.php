<?php

namespace App\Enums;

enum OrganizationVerificationStatus: string
{
    case Unverified = 'unverified';
    case PendingReview = 'pending_review';
    case Verified = 'verified';
    case Rejected = 'rejected';
}
