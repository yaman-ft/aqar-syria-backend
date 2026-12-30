<?php

namespace App\Enums;

enum AccountCategory: string
{
    case Seeker = 'seeker';
    case Owner = 'owner';
    case Company = 'company';
    case Employee = 'employee';
    case Developer = 'developer';
    case WebsiteAdmin = 'website_admin';
}
