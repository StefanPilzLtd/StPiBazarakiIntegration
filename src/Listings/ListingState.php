<?php

declare(strict_types=1);

namespace StPiBazarakiIntegration\Listings;

enum ListingState: string
{
    case Unconfigured = 'unconfigured';
    case Invalid = 'invalid';
    case Ready = 'ready';
    case Included = 'included';
    case RemovalPending = 'removal_pending';
    case Sold = 'sold';
    case Error = 'error';
}
