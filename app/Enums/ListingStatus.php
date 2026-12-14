<?php

namespace App\Enums;

enum ListingStatus: string
{
    case Draft = 'draft';
    case PendingReview = 'pending_review';
    case Published = 'published';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Suspended = 'suspended';
    case Archived = 'archived';
    case Closed = 'closed';
}
