<?php

declare(strict_types=1);

namespace Rumenx\PhpLangid;

/**
 * How an inconclusive distribution is indexed.
 *
 * Language uses the language code as the key. Share is a list of
 * [share, code] pairs, because two languages can have the same share.
 * Order is a list of rows in rank order.
 */
enum IndexMode: string
{
    case Language = 'language';
    case Share = 'share';
    case Order = 'order';
}
