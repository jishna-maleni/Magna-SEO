<?php

declare(strict_types=1);

namespace Magna\Seo\Enums;

use Magna\Seo\Subjects\SeoSubject;

/**
 * The kind of thing an {@see SeoSubject} represents. Drives
 * the default schema.org type and the default meta template chosen for it.
 */
enum SubjectType: string
{
    case Article = 'article';
    case Page = 'page';
    case Doc = 'doc';
    case Term = 'term';
    case Author = 'author';
    case Archive = 'archive';
    case Home = 'home';
}
