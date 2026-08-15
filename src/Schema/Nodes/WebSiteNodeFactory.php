<?php

declare(strict_types=1);

namespace Magna\Seo\Schema\Nodes;

use Magna\Seo\Contracts\SchemaNodeFactory;
use Magna\Seo\Schema\SchemaContext;

/**
 * The site-level WebSite node. Only emitted when a base URL is configured, since
 * without one it has no stable @id or url to anchor the rest of the graph to.
 */
final class WebSiteNodeFactory implements SchemaNodeFactory
{
    public function make(SchemaContext $context): array
    {
        if ($context->baseUrl === '') {
            return [];
        }

        $node = [
            '@type' => 'WebSite',
            '@id' => $context->websiteId,
            'url' => $context->baseUrl,
            'inLanguage' => $context->subject->locale,
        ];

        if ($context->settings->site_name !== '') {
            $node['name'] = $context->settings->site_name;
        }

        if ($context->hasIdentity) {
            $node['publisher'] = ['@id' => $context->identityId];
        }

        return [$node];
    }
}
